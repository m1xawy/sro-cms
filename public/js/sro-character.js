import * as THREE from 'three';
import { parseBsr, parseBms, parseBmt, parseDdj, parseBsk, createSkeleton, createSkinnedMesh, parseBanToTracks } from './sro-loaders.js';

// The extracted client tree keeps every "resource" file under "res/", but the
// database columns omit that prefix (e.g. "char\china\chinawoman_warrior.bsr"
// or "item\europe\man_item\clothes_10_aa.bsr"). Files referenced from inside a
// .bsr (meshes, materials, skeletons, textures) already begin with a real root
// folder, so only paths whose first segment is not a root get "res/" added.
const ASSET_ROOT_FOLDERS = new Set([
  'compound',
  'dungeon',
  'navmesh',
  'prim',
  'res',
  'shader',
  'shader_maptool',
  'water',
]);

function assetPath(path) {
  const normalized = String(path).replaceAll('\\', '/').replace(/^\/+/, '');
  const slash = normalized.indexOf('/');
  const first = (slash === -1 ? normalized : normalized.slice(0, slash)).toLowerCase();

  return ASSET_ROOT_FOLDERS.has(first) ? normalized : `res/${normalized}`;
}

/**
 * Known hand bone names for weapon attachment (SRO uses these conventions).
 * Weapons are typically attached to the right hand, sometimes left for shields.
 */
const HAND_BONES = {
  right: ['woman_hand_r', 'man_hand_r', 'human_hand_r', 'chr_hand_r', 'hand_r'],
  left: ['woman_hand_l', 'man_hand_l', 'human_hand_l', 'chr_hand_l', 'hand_l'],
};

/**
 * Find the best matching hand bone in the skeleton.
 */
function findHandBone(boneByName, hand = 'right') {
  for (const name of HAND_BONES[hand]) {
    if (boneByName.has(name)) {
      return boneByName.get(name);
    }
  }
  return null;
}

/**
 * Assemble a character from a base .bsr plus equipment .bsr files.
 *
 *   baseUrl        Where the extracted client files are served from, e.g. '/sro/Data'.
 *                  Paths from the files ('prim\mesh\char\...') are appended with
 *                  backslashes turned into slashes. Resource paths stored without a
 *                  root folder ('char\...', 'item\...') get a "res/" prefix. The server
 *                  route must match names case-insensitively, the way PK2 does.
 *   bsrPath        Base character, e.g. 'char\\europe\\europeman_noble.bsr'
 *   equipment      [{ bsrPath, slot?, replaces?: ['woman_arm_fore'], attachToHand?: 'right'|'left' }]
 *   extraMaterialPaths
 *                  Optional extra .bmt files to search for materials by name.
 *                  Not needed for europewoman_summoner: its own .bmt defines
 *                  'chinawoman_body' and 'chinawoman_hair' (the meshes borrow the
 *                  china names, the textures are the europewoman ones).
 *   textureUrl     (textureName, bmtPath) => url. Default: same folder as the .bmt.
 *                  I don't know yet where the client keeps textures, so this is a guess.
 *
 * What an equipment mesh replaces: if `replaces` is given, those base meshes
 * (by file name without extension). Otherwise the base mesh with the fewest
 * bones that still contains every bone the item mesh uses. That rule gives the
 * right answer for clothes_09_aa (forearm + hand bones -> woman_arm_fore), but
 * I have only one sample, so treat it as a default and override it when
 * you know better (the item type in the database should decide this).
 *
 * Weapons (slot 6, 7): if `attachToHand` is set, the weapon mesh is parented to
 * the specified hand bone instead of replacing a body mesh. The weapon mesh
 * should be modeled around the origin (local space) so it sits correctly in hand.
 *
 * Material flag bit 0 is treated as "alpha cut-out" (hair has it, body does
 * not; the clothes texture is almost fully transparent and must stay opaque).
 * Also a hypothesis from a few samples.
 */
export async function loadCharacter({
  baseUrl,
  bsrPath,
  equipment = [],
  extraMaterialPaths = [],
  flipHandedness = true,
  textureUrl = null,
  loadAnimation = true, // whether to load the first animation (idle/stand)
}) {
  const warnings = [];
  const group = new THREE.Group();

  const baseResponse = await fetch(`${baseUrl}/${assetPath(bsrPath)}`);
  if (!baseResponse.ok) {
    throw new Error(`Cannot load ${bsrPath}: HTTP ${baseResponse.status}`);
  }
  const baseBsr = parseBsr(await baseResponse.arrayBuffer());
  if (baseBsr.skeletons.length === 0) {
    throw new Error(`${bsrPath} lists no skeleton`);
  }

  const skeletonResponse = await fetch(`${baseUrl}/${assetPath(baseBsr.skeletons[0])}`);
  if (!skeletonResponse.ok) {
    throw new Error(`Cannot load ${baseBsr.skeletons[0]}: HTTP ${skeletonResponse.status}`);
  }
  const skeletonData = createSkeleton(parseBsk(await skeletonResponse.arrayBuffer(), { flipHandedness }));
  group.add(skeletonData.rootBones[0]);

  // Load animation if requested and available
  let animationMixer = null;
  let animationClips = [];
  let animationAction = null;

  if (loadAnimation && baseBsr.animations.length > 0) {
    // The first animation is typically the idle/stand pose
    // Try to find a suitable idle animation (standcity, stand, pose)
    const idleAnimIndex = baseBsr.animations.findIndex((anim) =>
      /stand|idle|pose/i.test(anim)
    );
    const animToLoad = idleAnimIndex >= 0 ? idleAnimIndex : 0;
    const animPath = baseBsr.animations[animToLoad];

    try {
      const animResponse = await fetch(`${baseUrl}/${assetPath(animPath)}`);
      if (animResponse.ok) {
        const animBuffer = await animResponse.arrayBuffer();
        const { tracks, duration, name: animName } = parseBanToTracks(animBuffer);

        if (tracks.size > 0 && duration > 0) {
          // Create AnimationClips from tracks - one clip per bone with position + rotation tracks
          for (const [boneName, trackData] of tracks) {
            const bone = skeletonData.boneByName.get(boneName);
            if (bone) {
              const boneTracks = [];

              // Position track
              if (trackData.positions && trackData.times.length === trackData.positions.length / 3) {
                boneTracks.push(new THREE.VectorKeyframeTrack(
                  `.bones[${boneName}].position`,
                  trackData.times,
                  trackData.positions
                ));
              }
              // Rotation track
              if (trackData.rotations && trackData.times.length === trackData.rotations.length / 4) {
                boneTracks.push(new THREE.QuaternionKeyframeTrack(
                  `.bones[${boneName}].quaternion`,
                  trackData.times,
                  trackData.rotations
                ));
              }
              // Scale track (if present)
              if (trackData.scales && trackData.times.length === trackData.scales.length / 3) {
                boneTracks.push(new THREE.VectorKeyframeTrack(
                  `.bones[${boneName}].scale`,
                  trackData.times,
                  trackData.scales
                ));
              }

              if (boneTracks.length > 0) {
                const clip = new THREE.AnimationClip(
                  `${animName}_${boneName}`,
                  duration,
                  boneTracks
                );
                animationClips.push(clip);
              }
            }
          }

          if (animationClips.length > 0) {
            animationMixer = new THREE.AnimationMixer(group);
            // Play all clips together as a single animation
            // The mixer can handle multiple clips; we'll play them all
            for (const clip of animationClips) {
              const action = animationMixer.clipAction(clip);
              action.play();
              if (!animationAction) {
                animationAction = action; // Keep reference to first action for control
              }
            }
            // Make the first action loop
            if (animationAction) {
              animationAction.setLoop(THREE.LoopRepeat, Infinity);
              animationAction.clampWhenFinished = true;
            }
          }
        } else {
          warnings.push(`Animation ${animPath} parsed but no valid tracks found`);
        }
      } else {
        warnings.push(`Animation ${animPath} not found (HTTP ${animResponse.status})`);
      }
    } catch (error) {
      warnings.push(`Failed to load animation ${animPath}: ${error.message}`);
    }
  }

  // Item .bsr files
  const items = [];
  for (const entry of equipment) {
    const response = await fetch(`${baseUrl}/${assetPath(entry.bsrPath)}`);
    if (!response.ok) {
      warnings.push(`Equipment ${entry.bsrPath} not found (HTTP ${response.status}), skipped`);
      continue;
    }
    items.push({ ...entry, bsr: parseBsr(await response.arrayBuffer()) });
  }

  // Materials by name, from every .bmt we know about (missing files are not fatal)
  const materialsByName = new Map();
  const bmtPaths = [
    ...baseBsr.materials.map((material) => material.path),
    ...items.flatMap((item) => item.bsr.materials.map((material) => material.path)),
    ...extraMaterialPaths,
  ];
  for (const bmtPath of new Set(bmtPaths)) {
    const response = await fetch(`${baseUrl}/${assetPath(bmtPath)}`);
    if (!response.ok) {
      warnings.push(`Material file ${bmtPath} not found (HTTP ${response.status})`);
      continue;
    }
    for (const material of parseBmt(await response.arrayBuffer()).materials) {
      materialsByName.set(material.name.toLowerCase(), { ...material, bmtPath });
    }
  }

  // Meshes
  const baseParts = [];
  for (const meshPath of baseBsr.meshes) {
    const response = await fetch(`${baseUrl}/${assetPath(meshPath)}`);
    if (!response.ok) {
      warnings.push(`Mesh ${meshPath} not found (HTTP ${response.status}), skipped`);
      continue;
    }
    const geometry = parseBms(await response.arrayBuffer(), { flipHandedness });
    baseParts.push({ name: meshPath.split('\\').pop().replace(/\.bms$/i, ''), geometry, origin: 'base', fallbackDirectory: null });
  }

  const itemParts = [];
  const weaponParts = []; // weapons that attach to hand bones
  for (const item of items) {
    const fallbackDirectory = item.bsr.materials.length > 0
      ? item.bsr.materials[0].path.split('\\').slice(0, -1).join('\\')
      : null;
    for (const meshPath of item.bsr.meshes) {
      const response = await fetch(`${baseUrl}/${assetPath(meshPath)}`);
      if (!response.ok) {
        warnings.push(`Mesh ${meshPath} not found (HTTP ${response.status}), skipped`);
        continue;
      }
      const geometry = parseBms(await response.arrayBuffer(), { flipHandedness });
      const part = {
        name: meshPath.split('\\').pop().replace(/\.bms$/i, ''),
        geometry,
        origin: item.bsrPath,
        replaces: item.replaces,
        attachToHand: item.attachToHand,
        slot: item.slot,
        fallbackDirectory,
      };
      if (item.attachToHand) {
        weaponParts.push(part);
      } else {
        itemParts.push(part);
      }
    }
  }

  // Which base meshes does each item cover?
  const replacedNames = new Set();
  const replacements = [];
  for (const itemPart of itemParts) {
    let targets = [];
    if (itemPart.replaces) {
      targets = baseParts.filter((part) => itemPart.replaces.includes(part.name));
    }
    if (!itemPart.replaces) {
      const itemBones = itemPart.geometry.userData.boneNames;
      const candidates = baseParts.filter((part) => itemBones.every((bone) => part.geometry.userData.boneNames.includes(bone)));
      candidates.sort((a, b) => a.geometry.userData.boneNames.length - b.geometry.userData.boneNames.length);
      targets = candidates.slice(0, 1);
    }
    for (const target of targets) {
      replacedNames.add(target.name);
    }
    replacements.push({ item: itemPart.name, replaces: targets.map((target) => target.name) });
  }

  // Materials and skinned meshes
  const textureCache = new Map();
  const parts = [];

  // Regular equipment (replaces body meshes)
  for (const part of [...baseParts.filter((p) => !replacedNames.has(p.name)), ...itemParts]) {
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
      const url = textureUrl
        ? textureUrl(textureName, known?.bmtPath)
        : `${baseUrl}/${assetPath(`${textureDirectory}/${textureName}`)}`;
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
        materialOptions.alphaTest = (flags & 1) !== 0 ? 0.5 : 0;
      }
    }

    const mesh = createSkinnedMesh(part.geometry, new THREE.MeshStandardMaterial(materialOptions), skeletonData);
    mesh.name = part.name;
    group.add(mesh);
    parts.push({ name: part.name, origin: part.origin, material: materialName, mesh, slot: part.slot });
  }

  // Weapons (attach to hand bones)
  for (const part of weaponParts) {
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
      textureName = `${materialName}.ddj`;
      textureDirectory = part.fallbackDirectory;
      warnings.push(`Material "${materialName}" not found in any .bmt, guessing texture ${textureName}`);
    }
    if (!known && part.fallbackDirectory === null) {
      warnings.push(`Material "${materialName}" (${part.name}) not found in any .bmt, left untextured`);
    }

    const materialOptions = { side: THREE.DoubleSide, roughness: 0.7, metalness: 0 };
    if (textureName) {
      const url = textureUrl
        ? textureUrl(textureName, known?.bmtPath)
        : `${baseUrl}/${assetPath(`${textureDirectory}/${textureName}`)}`;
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
        materialOptions.alphaTest = (flags & 1) !== 0 ? 0.5 : 0;
      }
    }

    // Create skinned mesh for weapon (typically 1 bone, bound to origin)
    const weaponMesh = createSkinnedMesh(part.geometry, new THREE.MeshStandardMaterial(materialOptions), skeletonData);
    weaponMesh.name = part.name;

    // Attach to hand bone
    const handBone = findHandBone(skeletonData.boneByName, part.attachToHand);
    if (handBone) {
      handBone.add(weaponMesh);
      // Weapon meshes are modeled around origin, so reset local transform
      weaponMesh.position.set(0, 0, 0);
      weaponMesh.rotation.set(0, 0, 0);
      weaponMesh.scale.set(1, 1, 1);
    } else {
      warnings.push(`Hand bone for "${part.attachToHand}" not found, weapon ${part.name} attached to root`);
      group.add(weaponMesh);
    }

    parts.push({ name: part.name, origin: part.origin, material: materialName, mesh: weaponMesh, slot: part.slot, attachToHand: part.attachToHand });
  }

  return {
    group,
    skeleton: skeletonData,
    parts,
    replacements,
    warnings,
    animationMixer,
    animationClips,
    animationAction,
  };
}
