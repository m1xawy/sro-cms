import * as THREE from 'https://cdn.jsdelivr.net/npm/three@0.160.0/+esm';
import { OrbitControls } from 'https://cdn.jsdelivr.net/npm/three@0.160.0/examples/jsm/controls/OrbitControls.js/+esm';
import {
    parseBsr, parseBms, parseBmt, parseDdj, parseBsk, parseBan,
    createSkeleton, createSkinnedMesh, createAnimationClip,
} from './SROLoader.js';
import { createPaletteEffects, createWeaponEffect, parseResinfoTables } from './SROEffect.js';

/*
 * char-viewer.js = the character assembler (loadCharacter) and the 3D viewer in one file.
 *
 *   1. Asset helpers and loadCharacter(): loads the base .bsr, skeleton, equipment, materials and
 *      the animation, and builds the skinned character.
 *   2. The viewer: fetches the character data from the canvas API URL, picks the animation group,
 *      adds the weapon glow and the +N .efp particles, and renders it on the canvas.
 *
 * Needs SROLoader.js (the file format parsers) and SROEffect.js (weapon effects) next to it.
 */

// ====================================================================================
// 1. Character assembly
// ====================================================================================

// AVATAR: when an avatar is worn, its items are shown instead of the equipment, and without one only the
// equipment is shown.
//   - an avatar that only adds something (wings, flags: attach kind 16, or only slot 14) hides nothing
//   - an avatar accessory (TypeID4 = 3) hides the avatar flag (TypeID4 = 4)
//   - an avatar hat (attach kind 0, or only the hair/face slots) hides the head equipment only
//   - any other avatar (a dress, or one whose attach block says nothing useful) hides ALL armor
//     equipment, the helmet included
//   - held items (weapon, shield) stay, unless an avatar item is held in the same hand
// If every avatar item fails to load, the equipment stays visible.
const HEAD_SLOT_IDS = [0, 1]; // hair, face

// Hand mount bones of the character skeleton, by the .bsr attach kind (first one that exists is used).
// Kind 7 = right hand is confirmed by how the sword sits. For kind 6 (left hand) 'L HandMid2' is at the
// palm; shields declare 'Bip01 L Hand' in their .bsr, so using the forearm bone would flip them.
const HAND_BONES = {
    7: ['Bip01 R HandMid', 'Bip01 R Hand'],
    6: ['Bip01 L HandMid2', 'Bip01 L Hand'],
};
const SHIELD_BONES = ['Bip01 L Hand', 'Bip01 L HandMid'];

// Database columns (AssocFileObj128, the base .bsr) omit the "res/" root folder:
// "char\china\chinaman_warrior.bsr" lives at "<baseUrl>/res/char/china/chinaman_warrior.bsr".
// Paths stored inside .bsr/.bmt files already start with a real root folder
// ("prim\mesh\...", "prim\mtrl\..."), so only add "res/" when the first segment is not a root.
const ASSET_ROOT_FOLDERS = new Set(['prim', 'res', 'shader', 'shader_maptool', 'water', 'dungeon', 'navmesh', 'compound']);

function assetPath(path) {
    const normalized = String(path).replaceAll('\\', '/').replace(/^\/+/, '');
    const slash = normalized.indexOf('/');
    const first = (slash === -1 ? normalized : normalized.slice(0, slash)).toLowerCase();
    return ASSET_ROOT_FOLDERS.has(first) ? normalized : `res/${normalized}`;
}

/**
 * Fetch an asset, resolving the "res/" prefix. Some stores also omit the
 * "prim\mesh\" folder for item models, so that is tried as a fallback.
 * Returns the response (which may be a non-ok 404) so callers can report status.
 */
async function fetchAsset(baseUrl, path) {
    const resolved = assetPath(path);
    let response = await fetch(`${baseUrl}/${resolved}`);
    if (response.ok) return response;

    const normalized = String(path).replaceAll('\\', '/').replace(/^\/+/, '');
    const fallbackUrl = `${baseUrl}/prim/mesh/${normalized}`;
    if (fallbackUrl !== `${baseUrl}/${resolved}`) {
        const fallback = await fetch(fallbackUrl);
        if (fallback.ok) return fallback;
    }
    return response;
}

/**
 * Fetch the first usable asset from a comma-separated list of paths.
 * Equipment columns store alternatives as "primary.bsr,fullset.bsr"; the
 * first one that exists on disk wins.
 */
async function fetchFirstAsset(baseUrl, rawPath) {
    const paths = String(rawPath)
        .split(',')
        .map((path) => path.trim())
        .filter(Boolean);

    if (paths.length === 0) {
        return { response: null, path: rawPath };
    }

    let response = null;
    for (const path of paths) {
        response = await fetchAsset(baseUrl, path);
        if (response.ok) {
            return { response, path };
        }
    }

    return { response, path: paths[0] };
}

/**
 * Parse a .bms, turning an unsupported layout into a warning instead of a crash.
 * One odd mesh should not stop the whole character from rendering.
 */
function safeParseBms(buffer, options, path, warnings) {
    try {
        return parseBms(buffer, options);
    } catch (e) {
        warnings.push(`Failed to parse mesh ${path}: ${e.message}`);
        return null;
    }
}


/**
 * Assemble an animated character from a base .bsr plus equipment .bsr files.
 *
 *   baseUrl        Where the extracted client files are served from, e.g. '/sro-assets'.
 *                  Paths from the files ('prim\mesh\char\...') are appended with
 *                  backslashes turned into slashes; the route must match names
 *                  case-insensitively, the way PK2 does.
 *   bsrPath        Base character .bsr
 *   equipment      [{ bsrPath, layer?: 'equipment' | 'avatar', type?: 1..4, replaces?: ['woman_arm_fore'] }]
 *                  A path is tried as given, then under 'prim\\mesh\\' (the database may store it
 *                  without that folder). A worn avatar hides the equipment, see AVATAR below.
 *                  Avatar `type` is TypeID4: 3 = accessory, 4 = flag; an accessory hides the flag.
 *   extraMaterialPaths  Optional extra .bmt files to search for materials by name.
 *   textureUrl     (textureName, bmtPath) => url. Default: same folder as the .bmt (a guess).
 *   aniGroup       Which animation group of the base .bsr to use. Pass a name, or an ordered list
 *                  of candidate names (the first one present wins). Chinese .bsr files name their
 *                  groups "spear"/"sword"/"bow", European ones "onehand_sword"/"twohand_sword"/
 *                  "onehand_staff"/"twohand_staff"/"dagger"/"dual_axe"/"harf". Falls back to
 *                  'default' when none match.
 *   stance         'auto' | 'idle' | 'battle'. idle = animation type 0 (stand),
 *                  battle = type 6 (battle stance), auto = the weapon group's own stand if it
 *                  has one, else battle. A type missing in the weapon group is taken from
 *                  'default'.
 *   animate        false = bind pose only
 *
 * How items go on, straight from the item's .bsr (attach block):
 *   method 'replace'  removes the base mesh in the same slot (slot 2 = torso_upper, 6 = arm_lower,
 *                     12 = thigh, ...), 'add' layers the mesh over the body.
 *   kind 6 / 7        left / right hand items (weapons). Their meshes are modelled around the grip,
 *                     so the mesh is attached, unskinned, to the hand mount bone of the character
 *                     skeleton ('Bip01 R HandMid' for kind 7, 'Bip01 L HandMid2' for kind 6) and
 *                     follows the hand through any animation. The mesh's own bone name ('Bone01')
 *                     is NOT the character's Bone01: that one is a body bone the torso is skinned to.
 * If an item has no attach block, the base mesh with the fewest bones that contains all of the
 * item's bones is replaced (older heuristic). `replaces` overrides everything.
 *
 * Material flag bit 0 is treated as "alpha cut-out" (hair has it, body does not).
 *
 * Returns { group, skeleton, parts, replacements, warnings, animation, update(deltaSeconds), setOutfit(outfit) }.
 * Call update() every frame.
 */
export async function loadCharacter({
                                        baseUrl,
                                        bsrPath,
                                        equipment = [],
                                        extraMaterialPaths = [],
                                        flipHandedness = true,
                                        textureUrl = null,
                                        aniGroup = 'default',
                                        stance = 'auto',
                                        animate = true,
                                    }) {
    const warnings = [];
    const group = new THREE.Group();

    // Wearing an avatar accessory (TypeID4 = 3) hides the avatar flag (TypeID4 = 4).
    const hasAvatarAccessory = equipment.some((entry) => entry.layer === 'avatar' && Number(entry.type ?? entry.typeId4 ?? 0) === 3);
    const wornEquipment = hasAvatarAccessory
        ? equipment.filter((entry) => !(entry.layer === 'avatar' && Number(entry.type ?? entry.typeId4 ?? 0) === 4))
        : equipment;

    const baseAsset = await fetchFirstAsset(baseUrl, bsrPath);
    const baseResponse = baseAsset.response;
    if (!baseResponse || !baseResponse.ok) {
        throw new Error(`Cannot load ${bsrPath}: HTTP ${baseResponse?.status ?? 404}`);
    }
    const baseBsr = parseBsr(await baseResponse.arrayBuffer());
    if (baseBsr.skeletons.length === 0) {
        throw new Error(`${bsrPath} lists no skeleton`);
    }

    const skeletonResponse = await fetchAsset(baseUrl, baseBsr.skeletons[0]);
    if (!skeletonResponse.ok) {
        throw new Error(`Cannot load ${baseBsr.skeletons[0]}: HTTP ${skeletonResponse.status}`);
    }
    const skeletonData = createSkeleton(parseBsk(await skeletonResponse.arrayBuffer(), { flipHandedness }));
    group.add(skeletonData.rootBones[0]);

    // Update world matrices after adding the root bone to the group.
    group.updateMatrixWorld(true);

    // World-space bind rotations of the body bones, captured before any animation runs.
    // Rigid items (weapons, shields, shoulder pieces, wings) are authored in their own model
    // space. The game client attaches them through the attach bone's bind-relative delta, which
    // cancels the attach bone's bind rotation:
    //   world = attachDelta * (vertex + attachBindWorld.position)
    // At bind that is just `vertex + attachBindWorld.position` (no rotation). A holder parented to
    // the attach bone with the inverse of the bone's bind world rotation reproduces exactly that.
    const bindRotations = new Map();
    for (const bone of skeletonData.skeleton.bones) {
        bindRotations.set(bone.name, bone.getWorldQuaternion(new THREE.Quaternion()));
    }

    // Item .bsr files
    const items = [];
    for (const entry of wornEquipment) {
        const rawBsrPath = entry.bsr ?? entry.bsrPath;
        if (!rawBsrPath) {
            warnings.push(`Equipment missing BSR path, skipped`);
            continue;
        }
        const { response, path: bsrPath } = await fetchFirstAsset(baseUrl, rawBsrPath);
        if (!response || !response.ok) {
            warnings.push(`Equipment ${rawBsrPath} not found (HTTP ${response?.status ?? 404}), skipped`);
            continue;
        }
        entry.bsrPath = bsrPath;
        try {
            const bsr = parseBsr(await response.arrayBuffer());
            const attachKind = bsr.attach?.kind ?? null;
            const heldInHand = !!HAND_BONES[attachKind];
            let itemSkeleton = null;
            // The item's own skeleton is needed in two cases: a worn item (shoulder capes, avatar
            // wings, ...) is modelled in that skeleton's space and skins to it, and a hand-held
            // weapon exposes the effect sockets (ai_start, ai_end, Bone01/Bone03) the client hangs
            // its +N particles on. A held item's skeleton is kept detached: only its bind
            // transforms are used.
            if (bsr.skeletons.length > 0) {
                const skelResponse = await fetchAsset(baseUrl, bsr.skeletons[0]);
                if (!skelResponse.ok) {
                    warnings.push(`Item skeleton ${bsr.skeletons[0]} not found (HTTP ${skelResponse.status}), ${bsrPath} will be mounted instead`);
                } else {
                    try {
                        itemSkeleton = createSkeleton(parseBsk(await skelResponse.arrayBuffer(), { flipHandedness }));
                    } catch (e) {
                        warnings.push(`Failed to parse item skeleton ${bsr.skeletons[0]} for ${bsrPath}: ${e.message}`);
                    }
                }
            }
            // Items that are not held in a hand but have their own skeleton (shoulder capes, avatar
            // wings, ...) are modelled in that skeleton's space and skin to it. Hang the item skeleton
            // on its attach bone through a holder that cancels the bone's bind rotation (see above).
            let itemSkeletonHolder = null;
            let itemSkeletonAttachBone = null;
            if (itemSkeleton && !heldInHand) {
                const wantedBone = bsr.attachmentBones?.[0] ?? null;
                const attachBone = wantedBone ? skeletonData.boneByName.get(wantedBone) : null;
                itemSkeletonHolder = new THREE.Group();
                itemSkeletonHolder.name = `${entry.bsrPath}:holder`;
                const bindRotation = wantedBone ? bindRotations.get(wantedBone) : null;
                if (bindRotation) {
                    itemSkeletonHolder.quaternion.copy(bindRotation).invert();
                }
                (attachBone ?? group).add(itemSkeletonHolder);
                itemSkeletonHolder.add(itemSkeleton.rootBones[0]);
                if (attachBone) {
                    itemSkeletonAttachBone = wantedBone;
                }
            }
            items.push({
                ...entry,
                layer: entry.layer ?? 'equipment',
                bsrPath,  // the path string that was actually requested (entry.bsr or entry.bsrPath)
                bsr,  // Parsed BSR object
                itemSkeleton,
                itemSkeletonHolder,
                itemSkeletonAttachBone,
                attachmentBone: bsr.attachmentBones?.[0] ?? null,
            });
        } catch (e) {
            warnings.push(`Failed to parse equipment ${bsrPath}: ${e.message}`);
        }
    }

    // Materials by name, from every .bmt we know about (missing files are not fatal)
    const materialsByName = new Map();
    const bmtPaths = [
        ...baseBsr.materials.map((material) => material.path),
        ...items.flatMap((item) => item.bsr.materials.map((material) => material.path)),
        ...extraMaterialPaths,
    ];
    for (const bmtPath of new Set(bmtPaths)) {
        const response = await fetchAsset(baseUrl, bmtPath);
        if (!response.ok) {
            warnings.push(`Material file ${bmtPath} not found (HTTP ${response.status})`);
            continue;
        }
        try {
            for (const material of parseBmt(await response.arrayBuffer()).materials) {
                materialsByName.set(material.name.toLowerCase(), { ...material, bmtPath });
            }
        } catch (e) {
            warnings.push(`Failed to parse material file ${bmtPath}: ${e.message}`);
        }
    }

    // Base meshes, with the body slot each one fills
    const baseParts = [];
    for (const [meshIndex, meshPath] of baseBsr.meshes.entries()) {
        const response = await fetchAsset(baseUrl, meshPath);
        if (!response.ok) {
            warnings.push(`Mesh ${meshPath} not found (HTTP ${response.status}), skipped`);
            continue;
        }
        const geometry = safeParseBms(await response.arrayBuffer(), { flipHandedness }, meshPath, warnings);
        if (!geometry) continue;
        baseParts.push({
            name: meshPath.split('\\').pop().replace(/\.bms$/i, ''),
            geometry,
            origin: 'base',
            slotIds: (baseBsr.attach?.slots ?? []).filter((slot) => slot.meshIndex === meshIndex).map((slot) => slot.slotId),
            fallbackDirectory: null,
            attachKind: null,
            attachBone: null,
            boneSpace: false,
        });
    }

    // Item meshes
    let itemParts = [];
    for (const item of items) {
        const fallbackDirectory = item.bsr.materials.length > 0
            ? item.bsr.materials[0].path.split('\\').slice(0, -1).join('\\')
            : null;
        const attach = item.bsr.attach;

        for (const [meshIndex, meshPath] of item.bsr.meshes.entries()) {
            const response = await fetchAsset(baseUrl, meshPath);
            if (!response.ok) {
                warnings.push(`Mesh ${meshPath} not found (HTTP ${response.status}), skipped`);
                continue;
            }
            const slotIds = (attach?.slots ?? []).filter((slot) => slot.meshIndex === meshIndex).map((slot) => slot.slotId);
            const geometry = safeParseBms(await response.arrayBuffer(), { flipHandedness }, meshPath, warnings);
            if (!geometry) continue;
            itemParts.push({
                name: meshPath.split('\\').pop().replace(/\.bms$/i, ''),
                geometry,
                origin: item.bsrPath,
                layer: item.layer,
                replaces: item.replaces,
                slotIds,
                slot: item.slot,  // Store the equipment slot for effect attachment identification
                method: attach?.method ?? null,
                fallbackDirectory,
                attachKind: attach?.kind ?? null,
                mountBone: item.attachmentBone ?? null,
                itemSkeleton: item.itemSkeleton,
                itemSkeletonHolder: item.itemSkeletonHolder,
                itemAttachmentBone: item.itemSkeletonAttachBone,
                effects: item.bsr.effects ?? [],
                attachBone: null,
                boneSpace: false,
            });
        }
    }

    // A worn avatar hides the equipment (see AVATAR above); without an avatar only the equipment shows
    const avatarParts = itemParts.filter((part) => part.layer === 'avatar');
    const avatarHeldKinds = new Set(avatarParts.filter((part) => HAND_BONES[part.attachKind]).map((part) => part.attachKind));
    const bodyAvatarParts = avatarParts.filter((part) => {
        if (HAND_BONES[part.attachKind]) return false;
        const addsOnly = part.attachKind === 16 || (part.slotIds.length > 0 && part.slotIds.every((slotId) => slotId === 14));
        return !addsOnly;
    });
    const avatarHatsOnly = bodyAvatarParts.length > 0 && bodyAvatarParts.every((part) => part.attachKind === 0 || (part.slotIds.length > 0 && part.slotIds.every((slotId) => HEAD_SLOT_IDS.includes(slotId))));
    const hiddenByAvatar = itemParts.filter((part) => {
        if (part.layer !== 'equipment') return false;
        if (HAND_BONES[part.attachKind]) return avatarHeldKinds.has(part.attachKind);
        if (bodyAvatarParts.length === 0) return false;
        if (avatarHatsOnly) return part.attachKind === 0;
        return true;
    });

    // Keep both layers in the scene so the viewer can switch between equipment and avatar outfits.
    for (const part of itemParts) {
        part.outfits = part.layer === 'avatar'
            ? ['avatar']
            : hiddenByAvatar.includes(part) ? ['set'] : ['set', 'avatar'];
    }

    // Which base meshes does each item part cover, separately for each outfit?
    const replacedByOutfit = { set: new Set(), avatar: new Set() };
    const replacements = hiddenByAvatar.map((part) => ({ item: part.name, rule: 'hidden: an avatar is worn', replaces: [] }));
    for (const mode of ['set', 'avatar']) {
        for (const itemPart of itemParts) {
            if (!itemPart.outfits.includes(mode)) continue;
            let targets = [];
            let rule = 'none';

            if (itemPart.replaces) {
                targets = baseParts.filter((part) => itemPart.replaces.includes(part.name));
                rule = 'replaces option';
            }
            if (!itemPart.replaces && itemPart.method === 'replace' && !HAND_BONES[itemPart.attachKind]) {
                targets = baseParts.filter((part) => part.slotIds.some((slotId) => itemPart.slotIds.includes(slotId)));
                rule = 'attach slots';
            }
            if (!itemPart.replaces && itemPart.method === 'add' && !HAND_BONES[itemPart.attachKind]) {
                rule = 'add (layered over the body)';
            }
            if (HAND_BONES[itemPart.attachKind]) {
                rule = `held in the hand (attach kind ${itemPart.attachKind})`;
            }
            if (!itemPart.replaces && itemPart.method === null && !HAND_BONES[itemPart.attachKind]) {
                const itemBones = itemPart.geometry.userData.boneNames;
                const candidates = baseParts.filter((part) => itemBones.every((bone) => part.geometry.userData.boneNames.includes(bone)));
                candidates.sort((a, b) => a.geometry.userData.boneNames.length - b.geometry.userData.boneNames.length);
                targets = candidates.slice(0, 1);
                rule = 'fewest-bones guess (no attach block)';
            }

            for (const target of targets) {
                replacedByOutfit[mode].add(target.name);
            }
            if (mode === 'set') {
                replacements.push({ item: itemPart.name, rule, replaces: targets.map((target) => target.name) });
            }
        }
    }

    // Animation: pick the .ban for the weapon group and stance.
    // aniGroup may be one name or a list of candidate names: the same weapon is called
    // "spear"/"sword"/"bow" in Chinese character .bsr files but "onehand_sword"/"twohand_sword"/
    // "onehand_staff"/... in European ones, so the first candidate the loaded .bsr has wins.
    let mixer = null;
    let animation = null;
    if (animate) {
        const groups = new Map(baseBsr.aniGroups.map((entry) => [entry.name, entry]));
        const requestedGroups = (Array.isArray(aniGroup) ? aniGroup : [aniGroup]).filter(Boolean);
        const matchedName = requestedGroups.find((name) => groups.has(name));
        if (requestedGroups.length > 0 && !matchedName) {
            warnings.push(`None of the animation groups [${requestedGroups.join(', ')}] are in ${bsrPath}, using "default"`);
        }
        const resolvedName = matchedName ?? 'default';
        const weaponGroup = groups.get(resolvedName);
        const defaultGroup = groups.get('default');

        const hasOwnStand = weaponGroup?.animations.some((entry) => entry.type === 0 && entry.fileIndex < baseBsr.animations.length) ?? false;
        let wantedTypes = [6, 0];
        if (stance === 'idle') wantedTypes = [0];
        if (stance === 'auto' && hasOwnStand) wantedTypes = [0];

        let choice = null;
        for (const type of wantedTypes) {
            for (const source of [weaponGroup, defaultGroup]) {
                const entry = source?.animations.find((candidate) => candidate.type === type && candidate.fileIndex < baseBsr.animations.length);
                if (entry) {
                    choice = { group: source.name, type, file: baseBsr.animations[entry.fileIndex] };
                    break;
                }
            }
            if (choice) break;
        }

        if (!choice) {
            warnings.push('No animation found for this weapon group and stance');
        }
        if (choice) {
            const response = await fetchAsset(baseUrl, choice.file);
            if (!response.ok) {
                warnings.push(`Animation ${choice.file} not found (HTTP ${response.status}), character stays in its bind pose`);
            }
            if (response.ok) {
                const ban = parseBan(await response.arrayBuffer(), { flipHandedness });
                const clip = createAnimationClip(ban, skeletonData.skeleton.bones.map((bone) => bone.name));
                // Weapon/mount bones (Bone001, Bone002, ...) are not part of the body skeleton. Their
                // tracks are intentionally ignored, so only warn about missing body bones.
                const missingBodyBones = clip.userData.missing.filter((name) => !/^Bone\d+$/i.test(name));
                if (missingBodyBones.length > 0) {
                    warnings.push(`Animation ${ban.name} has tracks for bones the skeleton does not have: ${missingBodyBones.join(', ')}`);
                }

                mixer = new THREE.AnimationMixer(skeletonData.rootBones[0]);
                const action = mixer.clipAction(clip);
                action.setLoop(ban.cyclic ? THREE.LoopRepeat : THREE.LoopOnce, Infinity);
                action.clampWhenFinished = true;
                action.play();
                animation = { group: choice.group, type: choice.type, file: choice.file, name: ban.name, duration: ban.duration / 1000, cyclic: ban.cyclic, animatedBones: ban.bones.map((bone) => bone.name) };
            }
        }
    }

    // Materials and skinned meshes
    const textureCache = new Map();
    const parts = [];
    for (const part of [...baseParts, ...itemParts]) {
        if (!part.outfits) {
            part.outfits = ['set', 'avatar'].filter((mode) => !replacedByOutfit[mode].has(part.name));
            if (part.outfits.length === 0) continue;
        }
        const materialName = part.geometry.userData.materialName;
        const known = materialsByName.get(materialName.toLowerCase());

        let textureName = null;
        let textureDirectory = null;
        let flags = 0;
        if (known) {
            textureName = known.texture;
            flags = known.flags;
            textureDirectory = known.bmtPath.split('\\').slice(0, -1).join('\\');
        }
        if (!known && part.fallbackDirectory !== null) {
            textureName = `${materialName}.ddj`; // guess: texture named after the material
            textureDirectory = part.fallbackDirectory;
            warnings.push(`Material "${materialName}" not found in any .bmt, guessing texture ${textureName}`);
        }
        if (!known && part.fallbackDirectory === null) {
            warnings.push(`Material "${materialName}" (${part.name}) not found in any .bmt, left untextured`);
        }

        const materialOptions = { side: THREE.DoubleSide, roughness: 0.7, metalness: 0 };
        if (textureName) {
            // The .bmt may store a bare file name ("shield_05.ddj") or a full path
            // ("prim\mtrl\item\...\sword.ddj"). Only prepend the material folder when it is bare.
            const texturePath = /[\\/]/.test(textureName) ? textureName : `${textureDirectory}/${textureName}`;
            const url = textureUrl
                ? textureUrl(textureName, known?.bmtPath)
                : `${baseUrl}/${assetPath(texturePath)}`;
            if (!textureCache.has(url)) {
                const response = await fetch(url);
                if (!response.ok) {
                    warnings.push(`Texture ${textureName} not found at ${url} (HTTP ${response.status})`);
                    textureCache.set(url, null);
                }
                if (response.ok) {
                    textureCache.set(url, parseDdj(await response.arrayBuffer()));
                }
            }
            const texture = textureCache.get(url);
            if (texture) {
                materialOptions.map = texture;
                // The client draws characters in two passes and the alpha-test pass uses
                // ALPHAREF 0 with D3DCMP_GREATER, so only fully transparent texels are
                // dropped (ActorInstanceRender.cpp: BeginOpacityRender). A 0.5 threshold
                // erases most avatar cloth: those atlases store a low alpha (17/255) over
                // the whole garment and use 0 only for the actual cut-outs.
                materialOptions.alphaTest = (flags & 1) !== 0 ? 1 / 255 : 0;
            }
        }

        const material = new THREE.MeshStandardMaterial(materialOptions);

        // Items held in a hand: a plain mesh on the hand mount bone. The mesh is authored in its
        // own model orientation, so it sits in a holder that cancels the hand bone's bind rotation
        // (native: attachDelta * vertex, no bind rotation).
        if (HAND_BONES[part.attachKind]) {
            const candidates = part.attachKind === 6 && /shield/i.test(part.origin + part.name) ? SHIELD_BONES : HAND_BONES[part.attachKind];
            const boneName = candidates.find((name) => skeletonData.boneByName.has(name));
            if (!boneName) {
                warnings.push(`${part.name}: no hand bone found for attach kind ${part.attachKind}, skipped`);
                continue;
            }
            const heldMesh = new THREE.Mesh(part.geometry, material);
            heldMesh.name = part.name;
            const holder = new THREE.Group();
            holder.name = `${part.name}:holder`;
            const bindRotation = bindRotations.get(boneName);
            if (bindRotation) {
                holder.quaternion.copy(bindRotation).invert();
            }
            holder.add(heldMesh);
            skeletonData.boneByName.get(boneName).add(holder);
            parts.push({ name: part.name, origin: part.origin, material: materialName, attachedTo: boneName, mesh: heldMesh, holder, layer: 'equipment', attachKind: part.attachKind, slot: part.slot, itemSkeleton: part.itemSkeleton, itemSkeletonMounted: false, effects: part.effects, outfits: part.outfits });
            continue;
        }

        const mesh = (() => {
            const boneNames = part.geometry.userData.boneNames;
            const fitsBody = boneNames.every((name) => skeletonData.boneByName.has(name));
            const fitsItem = !!part.itemSkeleton && boneNames.every((name) => part.itemSkeleton.boneByName.has(name));

            // Items such as shoulder capes and avatar wings are modelled in the space of their own small
            // skeleton, not the body skeleton. Skin them to that skeleton; its root is already hung on
            // the body attach bone through a holder (see item loading) so the item stays in its authored
            // model orientation while following the bone.
            const skinToItemSkeleton = () => {
                if (!fitsItem) {
                    return null;
                }
                try {
                    const skinned = createSkinnedMesh(part.geometry, material, part.itemSkeleton);
                    part.attachedTo = part.itemAttachmentBone ?? null;
                    return skinned;
                } catch (itemError) {
                    warnings.push(`Failed to skin ${part.name} to its own skeleton: ${itemError.message}`);
                    return null;
                }
            };

            if (fitsBody) {
                try {
                    return createSkinnedMesh(part.geometry, material, skeletonData);
                } catch (e) {
                    if (part.mountBone && skeletonData.boneByName.has(part.mountBone)) {
                        const mounted = new THREE.Mesh(part.geometry, material);
                        mounted.name = part.name;
                        const holder = new THREE.Group();
                        const bindRotation = bindRotations.get(part.mountBone);
                        if (bindRotation) {
                            holder.quaternion.copy(bindRotation).invert();
                        }
                        holder.add(mounted);
                        skeletonData.boneByName.get(part.mountBone).add(holder);
                        part.attachedTo = part.mountBone;
                        warnings.push(`Mounted body mesh ${part.name} on ${part.mountBone}`);
                        return mounted;
                    }
                    warnings.push(`Failed to skin body mesh ${part.name}: ${e.message}`);
                    return null;
                }
            }

            const skinned = skinToItemSkeleton();
            if (skinned) {
                return skinned;
            }

            // Last resort: mount the unskinned mesh on the body bone the .bsr names, again without
            // letting the bone's bind rotation twist the model. This handles meshes that don't fit
            // either the body skeleton (different bone naming conventions) or an item skeleton.
            if (part.mountBone && skeletonData.boneByName.has(part.mountBone)) {
                const mounted = new THREE.Mesh(part.geometry, material);
                mounted.name = part.name;
                const holder = new THREE.Group();
                const bindRotation = bindRotations.get(part.mountBone);
                if (bindRotation) {
                    holder.quaternion.copy(bindRotation).invert();
                }
                holder.add(mounted);
                skeletonData.boneByName.get(part.mountBone).add(holder);
                parts.push({ name: part.name, origin: part.origin, material: materialName, attachedTo: part.mountBone, mesh: mounted, holder, layer: part.layer, attachKind: part.attachKind, slot: part.slot, itemSkeleton: part.itemSkeleton, itemSkeletonMounted: !!part.itemSkeletonHolder, effects: part.effects, outfits: part.outfits });
                warnings.push(`Mounted ${part.name} on ${part.mountBone} (its own skeleton is not the body skeleton)`);
                return mounted;
            }

            // For base body meshes that don't fit the skeleton (bone name mismatch, e.g., Chinese
            // character bone names differ from European/Bip01 naming), mount directly to the group
            // as an unskinned mesh as a last resort.
            const mounted = new THREE.Mesh(part.geometry, material);
            mounted.name = part.name;
            group.add(mounted);
            warnings.push(`Mounted body mesh ${part.name} directly to root (skeleton bone mismatch)`);
            return mounted;
        })();
        if (!mesh) continue;
        mesh.name = part.name;

        // Store holder reference for avatar items with their own skeleton or mounted meshes
        const holder = part.itemSkeletonHolder ?? null;

        // For hand-held items, add mesh to holder (which is on the hand bone)
        // For avatar items with own skeleton, add SkinnedMesh to the holder (itemSkeletonHolder)
        // For body armor meshes, add directly to group
        if (holder) {
            holder.add(mesh);
        } else {
            group.add(mesh);
        }

        parts.push({ name: part.name, origin: part.origin, material: materialName, attachedTo: part.attachedTo ?? null, mesh, holder, layer: part.layer, slot: part.slot, itemSkeleton: part.itemSkeleton, itemSkeletonMounted: !!part.itemSkeletonHolder, effects: part.effects, outfits: part.outfits });
    }

    return {
        group,
        skeleton: skeletonData,
        parts,
        replacements,
        warnings,
        animation,
        update(deltaSeconds) {
            mixer?.update(deltaSeconds);
        },
        setOutfit(mode) {
            const selected = mode === 'avatar' ? 'avatar' : 'set';
            for (const part of parts) {
                part.mesh.visible = part.outfits.includes(selected);
            }
            return selected;
        },
    };
}


// ====================================================================================
// 2. Viewer
// ====================================================================================

/**
 * Mounts a 3D viewer on every <canvas id="char-viewer-canvas">.
 *
 * Character data is fetched from the URL in the canvas's data-api-url attribute:
 *   data      character row, with CharModel (base .bsr), RefObjID and inventory fields
 *   inventory equipment and avatar item rows (Slot, AssocFileObj128, CodeName128, OptLevel, TypeID4)
 * The client folder defaults to /SRO (falling back to /sro) and covers every asset folder:
 * <clientUrl>/Data (meshes, textures), <clientUrl>/Particles (system/*.efp, textures/*.ddj)
 * and <clientUrl>/Media/resinfo (the item effect tables).
 * Paths are the database values (AssocFileObj128). They are tried as given, then under
 * res\ and prim\mesh\, and may use backslashes. Slots 0-7 of `equipment` are used (head, chest,
 * shoulder, hands, legs, foot, weapon, shield); anything else is ignored. Avatar items take the
 * place of equipment items of the same kind.
 *
 * Attributes on the canvas:
 *   data-api-url       API endpoint returning the character viewer data (required)
 *   data-client-url    root of the extracted client folders (default: detected "/SRO" or "/sro")
 *   data-stance        "auto" (default), "idle" or "battle": which animation of the weapon group to play
 *   data-animate       "false" to skip animation and show the bind pose
 *   data-effects       "false" to turn all weapon effects off
 *   data-glow          "false" to turn off only the table glow
 *   data-particles     "false" to turn off only the .efp particle effects
 *   data-glow-type     item type row of the glow table, overriding the item's itemoption.txt row
 *   data-pose          only without an animation: "relaxed" (default, arms lowered) or "t"
 *   data-outfit        "set" (default) or "avatar": initial outfit when avatarView is false
 *   data-avatar-view   "false" (default) switches outfits with tabs; "true" always shows avatar
 *   data-zoom          zoom factor (default 1): > 1 zooms in, < 1 zooms out
 *
 * The canvas gets data-state = loading | ready | error (style it from CSS) and fires
 * 'charviewer:ready' / 'charviewer:error' events (they bubble, so listen on document).
 * canvas.charViewer.dispose() frees the GPU memory.
 *
 * Animation: the weapon (slot 6) and the character's race pick an animation group of the base
 * .bsr (see CHINESE_WEAPON_GROUPS / EUROPEAN_WEAPON_GROUPS below) and that group's stand / battle
 * .ban is played. The weapon is attached to the hand mount bone, so it stays in the hand whatever
 * plays (or nothing).
 * Not shown yet: accessories and job items.
 */

const VISIBLE_SLOTS = [0, 1, 2, 3, 4, 5, 6, 7]; // head, chest, shoulder, hands, legs, foot, weapon, shield
const WEAPON_SLOT = 6;
const SHIELD_SLOT = 7;

// The client's item resinfo tables (glow table, glow type, +N effect, rare layers), fetched once
// per URL and shared by every canvas. A failure is not fatal: the items simply get no glow or
// particle effect, and the +N layer falls back to SROEffect's kind/degree table.
async function resolveClientUrl(canvas) {
    const configured = canvas.dataset.clientUrl;

    if (configured) {
        return String(configured).replace(/\/+$/, '');
    }

    for (const candidate of ['/SRO', '/sro']) {
        try {
            const response = await fetch(`${candidate}/Media/resinfo/itemtypenumber.txt`, { method: 'HEAD' });
            if (response.ok) {
                return candidate;
            }
        } catch (error) {
            // Try the other folder casing.
        }
    }

    return '/SRO';
}

const RESINFO_CACHE = new Map();
function loadResinfoTables(url) {
    if (!RESINFO_CACHE.has(url)) {
        const request = (async () => {
            const read = async (name) => {
                const response = await fetch(`${url}/${name}`);
                return response.ok ? response.text() : '';
            };
            const [itemtypenumber, itemoption, itemoptionefp, itemrare] = await Promise.all([
                read('itemtypenumber.txt'),
                read('itemoption.txt'),
                read('itemoptionefp.txt'),
                read('itemrare.txt'),
            ]);
            const tables = parseResinfoTables({ itemtypenumber, itemoption, itemoptionefp, itemrare });
            return tables.glowRows.length > 0 || tables.optionEfp.size > 0 || tables.rareEfp.size > 0
                ? tables
                : null;
        })().catch((error) => {
            console.warn(`[char-viewer] item effect tables are not available: ${error.message}`);
            return null;
        });
        RESINFO_CACHE.set(url, request);
    }
    return RESINFO_CACHE.get(url);
}

// The character race decides which animation groups exist in the base .bsr: Chinese files
// only have "spear"/"sword"/"bow" (plus "default"), while European files have
// "onehand_sword"/"twohand_sword"/"onehand_staff"/"twohand_staff"/"dagger"/"dual_axe"/
// "harf"/"bow". RefObjID tells us the race (same ranges as config/ranking.php).
const CHINESE_REF_RANGES = [[1907, 1919], [1920, 1932]]; // Chinese man, Chinese woman
const EUROPEAN_REF_RANGES = [[14717, 14729], [14730, 14742]]; // European man, European woman

function inRanges(id, ranges) {
    return ranges.some(([min, max]) => id >= min && id <= max);
}

function raceFromRefObjID(refObjID) {
    const id = Number(refObjID);
    if (!Number.isFinite(id)) return null;
    if (inRanges(id, CHINESE_REF_RANGES)) return 'chinese';
    if (inRanges(id, EUROPEAN_REF_RANGES)) return 'european';
    return null;
}

// Weapon kind from "<code> <bsr path>" in lower case. Longer/specific tokens are checked first
// so "tblade" is not mistaken for "blade", "tsword" for "sword", etc.
function weaponKind(hint) {
    const h = ` ${String(hint ?? '').toLowerCase()} `;
    if (/tblade|glaive|daedo/.test(h)) return 'glaive'; // Chinese 2-handed glaive
    if (/tsword/.test(h)) return 'tsword'; // European 2-handed sword
    if (/tstaff/.test(h)) return 'tstaff'; // European 2-handed staff
    if (/crossbow/.test(h)) return 'crossbow';
    if (/darkstaff/.test(h)) return 'darkstaff';
    if (/spear|halberd|polearm|lance/.test(h)) return 'spear';
    if (/(^|[^a-z])bow([^a-z]|$)/.test(h)) return 'bow';
    if (/(^|[^a-z])dagger([^a-z]|$)/.test(h)) return 'dagger';
    if (/(^|[^a-z])axe([^a-z]|$)/.test(h)) return 'axe';
    if (/(^|[^a-z])blade([^a-z]|$)/.test(h)) return 'blade';
    if (/(^|[^a-z])sword([^a-z]|$)/.test(h)) return 'sword';
    if (/(^|[^a-z])(staff|wand|rod)([^a-z]|$)/.test(h)) return 'staff';
    if (/(^|[^a-z])(harp|harf)([^a-z]|$)/.test(h)) return 'harf';
    return null;
}

// Weapon kind -> animation group, per race. Chinese blade reuses the sword animations and the
// Chinese glaive (TBLADE) reuses the spear animations: neither has its own group (and their
// skills are cast with the sword/spear weapon type). European kinds each map to their own group.
const CHINESE_WEAPON_GROUPS = {
    sword: 'sword',
    blade: 'sword',
    spear: 'spear',
    glaive: 'spear',
    bow: 'bow',
};
const EUROPEAN_WEAPON_GROUPS = {
    sword: 'onehand_sword',
    tsword: 'twohand_sword',
    dagger: 'dagger',
    axe: 'dual_axe',
    bow: 'bow',
    crossbow: 'bow',
    darkstaff: 'onehand_staff',
    staff: 'onehand_staff',
    tstaff: 'twohand_staff',
    harf: 'harf',
};

function raceFromBasePath(base) {
    const map = /char[\\/](china|europe)[\\/]/i.exec(String(base ?? ''));
    if (!map) return null;
    return map[1].toLowerCase() === 'europe' ? 'european' : 'chinese';
}

// Ordered animation-group candidates for the slot-6 weapon and the character's race. The first
// candidate the base .bsr actually has wins; "default" is always the last fallback.
function animationGroupsFor(source, weapon) {
    const kind = weaponKind(`${weapon?.code ?? ''} ${weapon?.bsr ?? ''}`);
    if (!kind) return ['default'];

    const race = raceFromRefObjID(source?.refObjID) ?? raceFromBasePath(source?.base);
    const candidates = [];
    if (race !== 'european' && CHINESE_WEAPON_GROUPS[kind]) candidates.push(CHINESE_WEAPON_GROUPS[kind]);
    if (race !== 'chinese' && EUROPEAN_WEAPON_GROUPS[kind]) candidates.push(EUROPEAN_WEAPON_GROUPS[kind]);
    candidates.push('default');
    return [...new Set(candidates)];
}

async function mountViewer(canvas) {
    canvas.dataset.state = 'loading';
    canvas.setAttribute('aria-busy', 'true');

    const loading = document.createElement('div');
    loading.id = 'char-viewer-loading';
    loading.className = 'position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center z-3 pe-none';
    loading.setAttribute('role', 'status');
    loading.setAttribute('aria-label', 'Loading 3D character view');
    loading.innerHTML = '<div class="spinner-border" aria-hidden="true"></div>';
    canvas.parentElement?.appendChild(loading);

    let renderer = null;
    let frameId = 0;
    const cleanups = [];
    const itemEffects = [];

    try {
        renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
    } catch (error) {
        loading.remove();
        canvas.dataset.state = 'error';
        canvas.dataset.error = 'WebGL is not available in this browser';
        canvas.setAttribute('aria-busy', 'false');
        canvas.dispatchEvent(new CustomEvent('charviewer:error', { bubbles: true, detail: { message: canvas.dataset.error } }));
        return;
    }

    try {
        if (!renderer.extensions.has('WEBGL_compressed_texture_s3tc')) {
            throw new Error('This GPU/browser cannot show the game textures (S3TC compression is missing)');
        }

        const apiUrl = canvas.dataset.apiUrl;
        if (!apiUrl) {
            throw new Error('No character data: the canvas has no data-api-url attribute');
        }
        const response = await fetch(apiUrl, { headers: { Accept: 'application/json' } });
        if (!response.ok) {
            throw new Error(`Character data request failed (HTTP ${response.status})`);
        }
        const payload = await response.json();
        const char = payload?.data;
        const inventory = payload?.inventory;
        if (!char || !inventory) {
            throw new Error('Character data response is missing data or inventory');
        }

        const viewerItems = (items, withType = false) => Object.values(items ?? {}).map((item) => ({
            slot: Number(item.Slot ?? 0),
            bsr: item.AssocFileObj128,
            code: item.CodeName128,
            level: Number(item.OptLevel ?? 0),
            ...(withType ? { type: Number(item.TypeID4 ?? 0) } : {}),
        })).filter((item) => item.bsr && String(item.bsr).toLowerCase() !== 'xxx');

        const source = {
            base: char.CharModel,
            refObjID: char.RefObjID,
            equipment: viewerItems(inventory.equipment),
            avatar: viewerItems(inventory.avatar, true),
        };

        const baseBsr = source.base;
        if (!baseBsr) {
            throw new Error('No base model: the character data has no "CharModel" path');
        }

        // One client root for every folder: Data, Particles and Media/resinfo.
        const clientUrl = await resolveClientUrl(canvas);
        const assetsUrl = `${clientUrl}/Data`;
        const particlesUrl = `${clientUrl}/Particles`;
        const resinfoUrl = `${clientUrl}/Media/resinfo`;

        // Prepare equipment items (slots 0-7) - do not pass job items to 3D viewer
        const equipmentItems = source.equipment.filter((entry) => VISIBLE_SLOTS.includes(Number(entry.slot)));
        const avatarItems = source.avatar;
        const equipment = [
            ...equipmentItems.map((entry) => ({ bsrPath: entry.bsr, layer: 'equipment', slot: Number(entry.slot), code: entry.code, level: entry.level ?? 0 })),
            ...avatarItems.map((entry) => ({ bsrPath: entry.bsr, layer: 'avatar', slot: Number(entry.slot), code: entry.code, level: entry.level ?? 0, type: Number(entry.type ?? 0) })),
        ];

        // Pick the animation group from the weapon in slot 6 (WEAPON_SLOT) and the character's
        // race (RefObjID), if any. Check both equipment and avatar items (avatar items can replace weapons).
        let aniGroup = source.aniGroup ?? null;
        if (!aniGroup) {
            const weapon = (equipmentItems.find((entry) => Number(entry.slot) === WEAPON_SLOT)
                ?? avatarItems.find((entry) => Number(entry.slot) === WEAPON_SLOT));
            aniGroup = animationGroupsFor(source, weapon);
        }

        const avatarView = String(canvas.dataset.avatarView ?? false) === 'true';
        const initialOutfit = avatarView
            ? 'avatar'
            : (canvas.dataset.outfit === 'avatar' ? 'avatar' : 'set');
        canvas.dataset.outfit = initialOutfit;
        const rawZoom = Number.parseFloat(canvas.dataset.zoom ?? 1);
        const zoom = Number.isFinite(rawZoom) && rawZoom > 0 ? Math.min(rawZoom, 4) : 1;

        const character = await loadCharacter({
            baseUrl: assetsUrl,
            bsrPath: baseBsr,
            equipment,
            flipHandedness: true,
            aniGroup,
            stance: canvas.dataset.stance ?? 'auto',
            animate: canvas.dataset.animate !== 'false',
        });
        const applyDesiredOutfit = () => character.setOutfit(
            avatarView ? 'avatar' : (canvas.dataset.outfit === 'avatar' ? 'avatar' : 'set')
        );
        applyDesiredOutfit();

        // Keep the 3D outfit in sync with inventory tabs without coupling the tab script to the viewer.
        const onInventoryClick = (event) => {
            const tab = event.target.closest?.('[data-inventory-tab], #btn-inventory-avatar, #btn-inventory-job, #btn-inventory-inventory');
            if (!tab) return;
            if (avatarView) return;
            const mode = tab.dataset.inventoryTab
                ? (tab.dataset.inventoryTab === 'avatar' ? 'avatar' : 'set')
                : (tab.id === 'btn-inventory-avatar' ? 'avatar' : 'set');
            canvas.dataset.outfit = mode;
            canvas.charViewer?.setOutfit(mode);
        };
        document.addEventListener('click', onInventoryClick);
        cleanups.push(() => document.removeEventListener('click', onInventoryClick));

        for (const warning of character.warnings) {
            console.warn(`[char-viewer] ${warning}`);
        }

        // Item effects from the game's own data (see SROEffect.js): the glow from itemtypenumber,
        // the +N layer from itemoptionefp and every rarity layer from itemrare. Weapons (slot 6)
        // and shields (slot 7) both carry effects, and a rare item can stack several layers.
        if (canvas.dataset.effects !== 'false') {
            const tables = await loadResinfoTables(resinfoUrl);
            const loadParticleFile = async (file) => {
                const normalized = String(file).replaceAll('\\', '/');
                const path = normalized.includes('/') ? normalized : `system/${normalized}`;
                const response = await fetch(`${particlesUrl}/${path}`);
                return response.ok ? response.arrayBuffer() : null;
            };
            const loadParticleTexture = async (path) => {
                const response = await fetch(`${particlesUrl}/${path.replaceAll('\\', '/')}`);
                return response.ok ? parseDdj(await response.arrayBuffer()) : null;
            };
            const onEffectWarning = (message) => console.warn(`[char-viewer] ${message}`);
            for (const slot of [WEAPON_SLOT, SHIELD_SLOT]) {
                const item = equipmentItems.find((entry) => Number(entry.slot) === slot)
                    ?? avatarItems.find((entry) => Number(entry.slot) === slot);
                const level = Number(item?.level) || 0;
                const part = character.parts.find((entry) => entry.slot === slot && entry.attachedTo);
                if (!part || (!item?.code && level <= 0)) continue;
                const effect = await createWeaponEffect(part.mesh, level, {
                    itemType: canvas.dataset.glowType ? Number(canvas.dataset.glowType) : null,
                    itemCode: item?.code ?? null,
                    weaponSkeleton: part.itemSkeleton ?? null,
                    tables,
                    glow: canvas.dataset.glow !== 'false',
                    particles: canvas.dataset.particles !== 'false',
                    particleFile: slot === WEAPON_SLOT ? (source.weaponEffect ?? null) : null,
                    loadTexture: async (path) => {
                        const response = await fetchAsset(assetsUrl, path);
                        return response.ok ? parseDdj(await response.arrayBuffer()) : null;
                    },
                    loadParticleFile,
                    loadParticleTexture,
                    onWarning: onEffectWarning,
                });
                if (effect) itemEffects.push(effect);
            }

            // Ambient .efp layers carried by the item/avatar BSR palette (wings, shoulder capes,
            // hats, legend weapons, ...). One set per item; outfit switching pauses/hides it.
            const seenPaletteItems = new Set();
            for (const part of character.parts) {
                if (!part.effects?.length || seenPaletteItems.has(part.origin)) continue;
                seenPaletteItems.add(part.origin);
                const effect = await createPaletteEffects(part.effects, {
                    mesh: part.mesh,
                    itemSkeleton: part.itemSkeleton ?? null,
                    itemSkeletonMounted: part.itemSkeletonMounted === true,
                    contextObject: part.holder ?? part.mesh,
                    visible: () => part.mesh.visible,
                    particles: canvas.dataset.particles !== 'false',
                    loadParticleFile,
                    loadParticleTexture,
                    onWarning: onEffectWarning,
                });
                if (effect) itemEffects.push(effect);
            }
        }

        // Scene
        const scene = new THREE.Scene();
        scene.add(character.group);
        scene.add(new THREE.HemisphereLight(0xffffff, 0x554433, 1.6));
        const key = new THREE.DirectionalLight(0xffffff, 2.2);
        key.position.set(10, 20, 25);
        scene.add(key);

        // Lower the arms: swing both upper arms about the world Z axis. Every mesh is skinned to the
        // same skeleton, so body, armor and gloves follow. 60 degrees is by eye; the angle is only checked visually.
        if (!character.animation && (canvas.dataset.pose ?? 'relaxed') === 'relaxed') {
            const swingAxis = new THREE.Vector3(0, 0, 1);
            const parentWorld = new THREE.Quaternion();
            const swing = new THREE.Quaternion();
            character.group.updateMatrixWorld(true);
            for (const [boneName, degrees] of [['Bip01 L UpperArm', -60], ['Bip01 R UpperArm', 60]]) {
                const bone = character.skeleton.boneByName.get(boneName);
                if (!bone) continue;
                bone.parent.getWorldQuaternion(parentWorld);
                swing.setFromAxisAngle(swingAxis, THREE.MathUtils.degToRad(degrees));
                // new local = inverse(parentWorld) * swing * parentWorld * old local
                bone.quaternion.premultiply(parentWorld).premultiply(swing).premultiply(parentWorld.clone().invert());
            }
        }

        applyDesiredOutfit();

        // Frame 0 of the animation is applied first so the pose is where it will be.
        character.update(0);
        character.group.updateMatrixWorld(true);
        // Frame the character itself, leaving held items (weapon and shield slots) out so a
        // large weapon can extend past the frame instead of zooming the character out.
        const frameBox = new THREE.Box3();
        const allBox = new THREE.Box3();
        for (const part of character.parts) {
            if (!part.mesh.visible) continue;
            allBox.expandByObject(part.mesh);
            if (part.slot !== WEAPON_SLOT && part.slot !== SHIELD_SLOT) {
                frameBox.expandByObject(part.mesh);
            }
        }
        if (frameBox.isEmpty()) frameBox.copy(allBox);
        const center = frameBox.getCenter(new THREE.Vector3());
        const size = frameBox.getSize(new THREE.Vector3());

        const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 500);
        const controls = new OrbitControls(camera, canvas);
        controls.enablePan = false;
        controls.autoRotate = canvas.dataset.autoRotate !== 'false';
        controls.autoRotateSpeed = 1.5;
        controls.minPolarAngle = Math.PI * 0.2;
        controls.maxPolarAngle = Math.PI * 0.65;
        controls.target.copy(center);

        // The canvas is focusable (tabindex="0") so keyboard users can turn the model: OrbitControls
        // only handles pointer input, so arrow keys rotate the camera around the character here.
        const KEY_STEP = THREE.MathUtils.degToRad(15);
        const UP = new THREE.Vector3(0, 1, 0);
        const onKeyDown = (event) => {
            const direction = event.key === 'ArrowLeft' ? -1 : event.key === 'ArrowRight' ? 1 : 0;
            if (!direction) return;

            const offset = camera.position.clone().sub(controls.target).applyAxisAngle(UP, direction * KEY_STEP);
            camera.position.copy(controls.target).add(offset);
            controls.update();
            event.preventDefault();
        };
        canvas.addEventListener('keydown', onKeyDown);
        cleanups.push(() => canvas.removeEventListener('keydown', onKeyDown));

        const resize = () => {
            const width = canvas.clientWidth || canvas.width;
            const height = canvas.clientHeight || canvas.height;
            renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
            renderer.setSize(width, height, false);
            camera.aspect = width / height;

            const halfFov = THREE.MathUtils.degToRad(camera.fov / 2);
            const distanceForHeight = (size.y / 2) / Math.tan(halfFov);
            // max(x, z) keeps the body inside the frame at any rotation angle.
            const distanceForWidth = (Math.max(size.x, size.z) / 2) / (Math.tan(halfFov) * camera.aspect);
            const fitDistance = Math.max(distanceForHeight, distanceForWidth) * 1.3;
            const distance = fitDistance / zoom;
            camera.position.set(center.x, center.y, center.z + distance);
            camera.near = distance / 50;
            camera.far = distance * 10;
            camera.updateProjectionMatrix();
            controls.minDistance = distance * 0.5;
            controls.maxDistance = distance * 1.6;
            controls.update();
        };
        resize();
        const resizeObserver = new ResizeObserver(resize);
        resizeObserver.observe(canvas);
        cleanups.push(() => resizeObserver.disconnect());

        // Only draw while the canvas is on screen. The observer fires once as soon as it starts
        // observing, which also starts the first loop.
        let seconds = 0;
        const clock = new THREE.Clock();
        const draw = () => {
            const delta = clock.getDelta();
            seconds += delta;
            character.update(delta);
            controls.update();
            for (const effect of itemEffects) effect.update(seconds, camera);
            renderer.render(scene, camera);
            frameId = requestAnimationFrame(draw);
        };
        const visibility = new IntersectionObserver((entries) => {
            cancelAnimationFrame(frameId);
            if (entries[0].isIntersecting) {
                clock.getDelta(); // do not jump ahead by the time spent off screen
                frameId = requestAnimationFrame(draw);
            }
        });
        visibility.observe(canvas);
        cleanups.push(() => visibility.disconnect());
        renderer.render(scene, camera); // first frame straight away

        canvas.charViewer = {
            character,
            camera,
            controls,
            effects: itemEffects,
            setOutfit(mode) {
                const selected = avatarView ? 'avatar' : (mode === 'avatar' ? 'avatar' : 'set');
                canvas.dataset.outfit = selected;
                return character.setOutfit(selected);
            },
            dispose() {
                cancelAnimationFrame(frameId);
                for (const effect of itemEffects) effect.dispose();
                cleanups.forEach((cleanup) => cleanup());
                controls.dispose();

                scene.traverse((object) => {
                    if (!object.isMesh) return;
                    object.geometry.dispose();
                    if (object.material.map) object.material.map.dispose();
                    object.material.dispose();
                });
                renderer.dispose();
                delete canvas.charViewer;
            },
        };

        loading.remove();
        canvas.dataset.state = 'ready';
        canvas.setAttribute('aria-busy', 'false');
        canvas.dispatchEvent(new CustomEvent('charviewer:ready', { bubbles: true, detail: {
                parts: character.parts.map((part) => part.name),
                animation: character.animation,
                aniGroup,
                glow: itemEffects.find((effect) => effect.row)?.row ?? null,
                effects: itemEffects.map((effect) => ({ row: effect.row, files: effect.particleFiles })),
                warnings: character.warnings,
            } }));

    } catch (error) {
        console.error('[char-viewer]', error);
        loading.remove();
        cancelAnimationFrame(frameId);
        for (const effect of itemEffects) effect.dispose();
        cleanups.forEach((cleanup) => cleanup());
        if (renderer) {
            renderer.dispose();
        }
        canvas.dataset.state = 'error';
        canvas.dataset.error = error.message;
        canvas.setAttribute('aria-busy', 'false');
        canvas.dispatchEvent(new CustomEvent('charviewer:error', { bubbles: true, detail: { message: error.message } }));
    }
}

for (const canvas of document.querySelectorAll('canvas#char-viewer-canvas')) {
    mountViewer(canvas);
}
