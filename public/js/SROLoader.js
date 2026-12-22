import * as THREE from 'https://cdn.jsdelivr.net/npm/three@0.160.0/+esm';
import { DDSLoader } from 'https://cdn.jsdelivr.net/npm/three@0.160.0/examples/jsm/loaders/DDSLoader.js/+esm';

const decoder = new TextDecoder('latin1');

/**
 * JMXVRES 0109 (.bsr) -> plain object describing the model.
 * Layout from the public SilkroadDoc wiki, checked against europewoman_summoner.bsr
 * (animation groups end exactly at the next block) and clothes_09_aa.bsr.
 *
 * Header (little endian):
 *   0x00  char[12]  "JMXVRES 0109"
 *   0x0C  13 x u32  offsets: material, mesh, skeleton, animation, meshGroup, aniGroup,
 *                   modPalette, collision, then flags
 *   0x40  u16 type, u16 category, u32 len + name
 *
 * Blocks are read by jumping to their offset, never sequentially.
 *
 * Result:
 *   materials     [{ id, path }]
 *   meshes        [path]
 *   skeletons     [path], attachmentBones [name]   (attachmentBone is empty on characters)
 *   animations    [path]                           (the .ban files; groups point into this list)
 *   meshGroups    [{ name, meshIndices }]
 *   aniGroups     [{ name, animations: [{ type, fileIndex, events, walkLength }] }]
 *                 group = weapon kind (default, onehand_sword, twohand_sword, bow, ...),
 *                 type = what the motion is (0 stand, 1 walk, 2 attack, 6 battle stance,
 *                 7 run, ...), fileIndex = position in `animations` (0xFFFFFFFF = none)
 *   attach        { kind, method, slots } or null. Sits at the very end of the file.
 *                 kind: 0 head, 1 chest, 2 legs, 3 feet, 4 shoulder, 5 hands, 6 left hand,
 *                 7 right hand, 13 character, 16 attach
 *                 method: 'base' (character), 'replace' (removes the body mesh in the same
 *                 slot), 'add'
 *                 slots: [{ slotId, meshIndex }], slotId: 0 hair, 1 face, 2 torso_upper,
 *                 3 torso_lower, 5 arm_upper, 6 arm_lower, 7 left hand, 9 right hand,
 *                 10 spear, 11 pelvis, 12 thigh, 13 calf, 14 attach/cape
 *   effects       [{ id, set, effect, bone, offset, rotation, key, flags, attached }]
 *                 the Particle modifiers of the palette's always-on program set (flags == 2),
 *                 e.g. an avatar wing or shoulder cape glow; effect is the .efp path and bone
 *                 the attachment socket name (attached == false uses offset instead).
 */
export function parseBsr(buffer) {
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVRES 0109') {
        throw new Error(`Unsupported BSR signature: "${signature}"`);
    }

    const offsets = {
        material: view.getUint32(0x0c, true),
        mesh: view.getUint32(0x10, true),
        skeleton: view.getUint32(0x14, true),
        animation: view.getUint32(0x18, true),
        meshGroup: view.getUint32(0x1c, true),
        aniGroup: view.getUint32(0x20, true),
        modPalette: view.getUint32(0x24, true),
    };

    const result = {
        name: '',
        type: view.getUint16(0x40, true),
        category: view.getUint16(0x42, true),
        materials: [],
        meshes: [],
        skeletons: [],
        attachmentBones: [],
        animations: [],
        meshGroups: [],
        aniGroups: [],
        attach: null,
        effects: [],
    };

    const nameLength = view.getUint32(0x44, true);
    result.name = decoder.decode(bytes.subarray(0x48, 0x48 + nameLength));

    // Materials: u32 count, then per entry [u32 id][u32 len][path]
    if (offsets.material) {
        let pos = offsets.material;
        const count = view.getUint32(pos, true);
        pos += 4;
        for (let i = 0; i < count; i++) {
            const id = view.getUint32(pos, true);
            const length = view.getUint32(pos + 4, true);
            pos += 8;
            result.materials.push({ id, path: decoder.decode(bytes.subarray(pos, pos + length)) });
            pos += length;
        }
    }

    // Meshes: u32 count, then per entry [u32 len][path]
    if (offsets.mesh) {
        let pos = offsets.mesh;
        const count = view.getUint32(pos, true);
        pos += 4;
        for (let i = 0; i < count; i++) {
            const length = view.getUint32(pos, true);
            pos += 4;
            result.meshes.push(decoder.decode(bytes.subarray(pos, pos + length)));
            pos += length;
        }
    }

    // Skeleton: u32 hasSkeleton, then [u32 len][path][u32 len][attachmentBone]
    if (offsets.skeleton) {
        let pos = offsets.skeleton;
        const hasSkeleton = view.getUint32(pos, true);
        pos += 4;
        if (hasSkeleton === 1) {
            const pathLength = view.getUint32(pos, true);
            pos += 4;
            result.skeletons.push(decoder.decode(bytes.subarray(pos, pos + pathLength)));
            pos += pathLength;
            const boneLength = view.getUint32(pos, true);
            pos += 4;
            result.attachmentBones.push(decoder.decode(bytes.subarray(pos, pos + boneLength)));
        }
    }

    // Animations: u32 version (0x1000), u32 user type, u32 count, then [u32 len][path]
    if (offsets.animation) {
        let pos = offsets.animation + 8;
        const count = view.getUint32(pos, true);
        pos += 4;
        for (let i = 0; i < count; i++) {
            const length = view.getUint32(pos, true);
            pos += 4;
            result.animations.push(decoder.decode(bytes.subarray(pos, pos + length)));
            pos += length;
        }
    }

    // Mesh groups: u32 count, then [u32 len][name][u32 meshCount][u32 meshIndex...]
    if (offsets.meshGroup) {
        let pos = offsets.meshGroup;
        const count = view.getUint32(pos, true);
        pos += 4;
        for (let i = 0; i < count; i++) {
            const length = view.getUint32(pos, true);
            pos += 4;
            const name = decoder.decode(bytes.subarray(pos, pos + length));
            pos += length;
            const meshCount = view.getUint32(pos, true);
            pos += 4;
            const meshIndices = [];
            for (let j = 0; j < meshCount; j++) {
                meshIndices.push(view.getUint32(pos, true));
                pos += 4;
            }
            result.meshGroups.push({ name, meshIndices });
        }
    }

    // Animation groups: u32 count, per group [u32 len][name][u32 count], per animation
    // [u32 type][u32 fileIndex][u32 eventCount][4 x u32 per event][u32 walkPointCount][f32 walkLength][2 x f32 per point]
    if (offsets.aniGroup) {
        let pos = offsets.aniGroup;
        const groupCount = view.getUint32(pos, true);
        pos += 4;
        for (let i = 0; i < groupCount; i++) {
            const length = view.getUint32(pos, true);
            pos += 4;
            const name = decoder.decode(bytes.subarray(pos, pos + length));
            pos += length;
            const animationCount = view.getUint32(pos, true);
            pos += 4;

            const animations = [];
            for (let j = 0; j < animationCount; j++) {
                const type = view.getUint32(pos, true);
                const fileIndex = view.getUint32(pos + 4, true);
                const eventCount = view.getUint32(pos + 8, true);
                pos += 12;
                const events = [];
                for (let k = 0; k < eventCount; k++) {
                    events.push({
                        keyTime: view.getUint32(pos, true),
                        type: view.getUint32(pos + 4, true),
                        index: view.getUint32(pos + 8, true),
                        value: view.getUint32(pos + 12, true),
                    });
                    pos += 16;
                }
                const walkPointCount = view.getUint32(pos, true);
                const walkLength = view.getFloat32(pos + 4, true);
                pos += 8 + walkPointCount * 8;
                animations.push({ type, fileIndex, events, walkLength });
            }
            result.aniGroups.push({ name, animations });
        }
    }

    // Mod palette: named data sets; flags == 2 is the always-active program set (the game's
    // ambient set). Its Particle modifier is class 0x00030000: a list of keyframes whose nameA
    // is the .efp and nameB the attachment bone (id != 0 = free/direct at the offset instead).
    // Other modifier classes are skipped by their serialized payload size.
    if (offsets.modPalette) {
        let pos = offsets.modPalette;
        const readPaletteName = () => {
            const length = view.getUint32(pos, true);
            pos += 4;
            if (length > bytes.length - pos) throw new Error('Palette string past end of file');
            const value = decoder.decode(bytes.subarray(pos, pos + length));
            pos += length;
            return value;
        };
        const skipPaletteName = () => {
            const length = view.getUint32(pos, true);
            pos += 4 + length;
        };
        const readParticleKeyframes = () => {
            const count = view.getUint32(pos, true);
            pos += 4;
            const keyframes = [];
            for (let k = 0; k < count; k++) {
                const id = view.getUint32(pos, true);
                pos += 4;
                const effect = readPaletteName();
                const bone = readPaletteName();
                const offset = [
                    view.getFloat32(pos, true),
                    view.getFloat32(pos + 4, true),
                    view.getFloat32(pos + 8, true),
                ];
                pos += 12;
                const key = view.getUint32(pos, true);
                pos += 4;
                const flags = [bytes[pos], bytes[pos + 1], bytes[pos + 2], bytes[pos + 3]];
                pos += 4;
                let rotation = null;
                if (flags[3]) {
                    rotation = [
                        view.getFloat32(pos, true),
                        view.getFloat32(pos + 4, true),
                        view.getFloat32(pos + 8, true),
                    ];
                    pos += 12;
                }
                keyframes.push({ id, effect, bone, offset, rotation, key, flags, attached: id === 0 });
            }
            return keyframes;
        };
        const skipPaletteModifier = (classId) => {
            const category = classId >>> 16;
            const variant = classId & 0xffff;
            pos += 28; // IModData base payload (float, five words, four bytes)
            if (category === 0 && variant === 0) {
                // ModDataMtrl: +0x24, flags, type tag, layers, optional texture frames, tail
                pos += 4;
                const flags = view.getUint32(pos, true);
                pos += 12;
                const layers = view.getUint32(pos, true);
                pos += 4 + layers * 20;
                if (flags & 4) {
                    const frames = view.getUint32(pos, true);
                    pos += 4 + frames * 8;
                }
                pos += 36;
            } else if (category === 1 && variant === 0) {
                pos += 84; // ModDataTexAni
            } else if (category === 1 && (variant === 1 || variant === 2)) {
                // ModDataMultiTex / ModDataMultiTexRev: index, name, option
                pos += 4;
                skipPaletteName();
                pos += 4;
            } else if (category === 4 && variant === 0) {
                pos += 16; // ModDataEnvMap
            } else if (category === 4 && variant === 1) {
                // ModDataBumpEnv: env map, six floats, present bitmap + optional names
                pos += 16 + 24;
                const count = view.getUint32(pos, true);
                pos += 4;
                for (let i = 0; i < count; i++) {
                    if (bytes[pos++] === 1) skipPaletteName();
                }
            } else if (category === 5 && variant === 0) {
                // ModDataSound: optional description + named sets of tracks
                const sets = view.getInt32(pos, true);
                pos += 4;
                if (sets > 0) {
                    pos += 32; // SPrimSoundDesc
                    for (let s = 0; s < sets; s++) {
                        skipPaletteName();
                        const tracks = view.getUint32(pos, true);
                        pos += 4;
                        for (let t = 0; t < tracks; t++) {
                            const hasSound = view.getInt32(pos, true);
                            pos += 4;
                            if (hasSound === 1) {
                                skipPaletteName();
                                pos += 4;
                                skipPaletteName();
                            }
                        }
                    }
                }
            } else if ((category === 6 && variant <= 2) || (category === 7 && variant === 0)) {
                // ModDataDyVertex / DyJoint / DyLattice / ProgEquipPow: base payload only
            } else {
                throw new Error(`Unsupported palette modifier 0x${classId.toString(16)}`);
            }
        };

        try {
            const namedCount = view.getUint32(pos, true);
            pos += 4;
            let programEffects = [];
            for (let i = 0; i < namedCount; i++) {
                const flags = view.getUint32(pos, true);
                pos += 4;
                pos += 4; // data set key (0xFFFFFFFF for named sets)
                const setName = readPaletteName();
                const modifierCount = view.getUint32(pos, true);
                pos += 4;
                const setEffects = [];
                for (let m = 0; m < modifierCount; m++) {
                    const classId = view.getUint32(pos, true);
                    pos += 4;
                    if ((classId >>> 16) === 3 && (classId & 0xffff) === 0) {
                        pos += 28;
                        for (const keyframe of readParticleKeyframes()) {
                            setEffects.push({ ...keyframe, set: setName });
                        }
                    } else {
                        skipPaletteModifier(classId);
                    }
                }
                if (flags === 2) programEffects = setEffects;
            }
            result.effects = programEffects;
        } catch (e) {
            // An unsupported modifier or truncated palette must not stop the model from loading.
        }
    }

    // CResAttachable, at the very end: u32 0 = character / 1 = item, i32 kind, u32 method,
    // u32 slotCount, [u32 slotId, u32 meshIndex] * slotCount, and for characters a final u32 0.
    // The mod palette before it has no fixed size, so find the tail by checking each candidate.
    const methods = ['base', 'replace', 'add'];
    // Longest layout first: a tail that ends in zeros (a hat in slot 0 -> mesh 0) also reads as a shorter,
    // wrong layout, so the shortest candidate must not win.
    for (let slotCount = 24; slotCount >= 0 && result.attach === null; slotCount--) {
        for (const hasComboNumber of [false, true]) {
            const end = bytes.length - (hasComboNumber ? 4 : 0);
            const start = end - (16 + slotCount * 8);
            if (start < 0x48) continue;
            if (view.getUint32(start, true) !== (hasComboNumber ? 0 : 1)) continue;
            if (hasComboNumber && view.getUint32(end, true) !== 0) continue;
            if (view.getUint32(start + 8, true) > 2) continue;
            if (view.getUint32(start + 12, true) !== slotCount) continue;

            const slots = [];
            let valid = true;
            for (let i = 0; i < slotCount; i++) {
                const slotId = view.getUint32(start + 16 + i * 8, true);
                const meshIndex = view.getUint32(start + 20 + i * 8, true);
                if (slotId > 20 || meshIndex >= result.meshes.length) {
                    valid = false;
                    break;
                }
                slots.push({ slotId, meshIndex });
            }
            if (!valid) continue;

            result.attach = { kind: view.getInt32(start + 4, true), method: methods[view.getUint32(start + 8, true)], slots };
            break;
        }
    }

    return result;
}

/**
 * JMXVBMS 0110 / 0109 (.bms) -> THREE.BufferGeometry.
 * Layout verified against tsword_09.bms (static weapon, 1 bone) and the avatar
 * meshes under prim/mesh/item/etc (68-byte stride with 4 alignment bytes).
 * Both signatures use the same field offsets below.
 *
 * Header (little endian):
 *   0x00  char[12]  "JMXVBMS 0110"
 *   0x0C  u32       vertex block offset
 *   0x10  u32       bone block offset
 *   0x14  u32       face block offset
 *   0x48  u32 len + string  mesh name, then u32 len + string  material name
 *
 * Vertex block: u32 count, then count * stride bytes.
 *   Each vertex starts with pos(3f) normal(3f) uv(2f) = 32 bytes.
 *   The remaining bytes are NOT decoded yet. The stride is derived from the
 *   distance to the bone block, so it adapts to other vertex flavours.
 * Bone block:   u32 count, then [u32 len][name] per bone (this mesh's own bone
 *               list), then 6 bytes per vertex of skin binding:
 *                 u8 boneA, u16 weightA, u8 boneB, u16 weightB
 *               bone = index into this mesh's bone list, 0xFF = unused,
 *               weights are 0..65535 and sum to ~1 (checked on all 99
 *               vertices of woman_torso_upper.bms). Max two bones per vertex.
 *               Rigid meshes (the sword) are bound 100% to their one bone.
 * Face block:   u32 triangle count, then 3 * u16 per triangle.
 *
 * Options:
 *   flipHandedness  SRO is DirectX (left handed), three.js is right handed.
 *                   Negates Z and reverses the triangle winding, which leaves
 *                   the character facing +Z (toward three's default camera).
 *                   Use the same value for parseBsk or the pieces won't fit.
 *   flipV           Use 1 - v. Keep it off: the sword UVs line up with its
 *                   texture as stored when the DDS is loaded compressed.
 */
export function parseBms(buffer, { flipHandedness = false, flipV = false } = {}) {
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVBMS 0110' && signature !== 'JMXVBMS 0109') {
        throw new Error(`Unsupported BMS signature: "${signature}"`);
    }

    const vertexOffset = view.getUint32(0x0c, true);
    const boneOffset = view.getUint32(0x10, true);
    const faceOffset = view.getUint32(0x14, true);

    let pos = 0x48;
    const nameLength = view.getUint32(pos, true);
    pos += 4;
    const meshName = decoder.decode(bytes.subarray(pos, pos + nameLength));
    pos += nameLength;
    const materialNameLength = view.getUint32(pos, true);
    pos += 4;
    const materialName = decoder.decode(bytes.subarray(pos, pos + materialNameLength));

    const vertexCount = view.getUint32(vertexOffset, true);
    if (vertexCount === 0) {
        throw new Error('BMS has no vertices');
    }

    // A vertex record is 44 bytes: position (12), normal (12), UV (8) and 12 bytes the game
    // keeps to itself. Some meshes (all the newer avatar parts) store an extra per-vertex
    // block (u32 count + 24 bytes per vertex) between the vertices and the bone names, so
    // measuring the distance to the bone block alone would suggest a 68 byte stride and make
    // every vertex read misaligned (NaN positions). Detect and skip that block instead.
    const VERTEX_STRIDE = 44;
    const rawStride = (boneOffset - (vertexOffset + 4)) / vertexCount;
    let vertexStride = VERTEX_STRIDE;
    let vertexBlockEnd = vertexOffset + 4 + vertexCount * vertexStride;
    let padding = boneOffset - vertexBlockEnd;

    if (padding < 0 || padding > 16) {
        const extraCount = vertexBlockEnd + 4 <= boneOffset ? view.getUint32(vertexBlockEnd, true) : -1;
        const extraEnd = vertexBlockEnd + 4 + extraCount * 24;
        if (extraCount === vertexCount && extraEnd <= boneOffset && boneOffset - extraEnd <= 16) {
            padding = boneOffset - extraEnd;
        } else {
            // Unknown layout: fall back to the rounded distance to the bone block.
            vertexStride = Math.round(rawStride);
            vertexBlockEnd = vertexOffset + 4 + vertexCount * vertexStride;
            padding = boneOffset - vertexBlockEnd;
            if (vertexStride < 32 || padding < 0 || padding > 16) {
                throw new Error(`Unexpected vertex stride ${rawStride}; this BMS flavour is not supported yet`);
            }
        }
    }

    const positions = new Float32Array(vertexCount * 3);
    const normals = new Float32Array(vertexCount * 3);
    const uvs = new Float32Array(vertexCount * 2);
    const zSign = flipHandedness ? -1 : 1;

    for (let i = 0; i < vertexCount; i++) {
        const base = vertexOffset + 4 + i * vertexStride;
        positions[i * 3] = view.getFloat32(base, true);
        positions[i * 3 + 1] = view.getFloat32(base + 4, true);
        positions[i * 3 + 2] = view.getFloat32(base + 8, true) * zSign;
        normals[i * 3] = view.getFloat32(base + 12, true);
        normals[i * 3 + 1] = view.getFloat32(base + 16, true);
        normals[i * 3 + 2] = view.getFloat32(base + 20, true) * zSign;
        uvs[i * 2] = view.getFloat32(base + 24, true);
        const v = view.getFloat32(base + 28, true);
        uvs[i * 2 + 1] = flipV ? 1 - v : v;
    }

    // Bone names
    const boneNames = [];
    let bonePos = boneOffset;
    const boneCount = view.getUint32(bonePos, true);
    bonePos += 4;
    for (let i = 0; i < boneCount; i++) {
        const length = view.getUint32(bonePos, true);
        bonePos += 4;
        boneNames.push(decoder.decode(bytes.subarray(bonePos, bonePos + length)));
        bonePos += length;
    }

    // Skin binding (indices are local to boneNames; see createSkinnedMesh)
    let skinIndices = null;
    let skinWeights = null;
    if (faceOffset - bonePos === vertexCount * 6) {
        skinIndices = new Uint16Array(vertexCount * 4);
        skinWeights = new Float32Array(vertexCount * 4);
        for (let i = 0; i < vertexCount; i++) {
            const base = bonePos + i * 6;
            const boneA = view.getUint8(base);
            const weightA = view.getUint16(base + 1, true);
            const boneB = view.getUint8(base + 3);
            const weightB = view.getUint16(base + 4, true);

            const total = (boneA === 0xff ? 0 : weightA) + (boneB === 0xff ? 0 : weightB);
            if (total === 0) {
                skinWeights[i * 4] = 1; // no influence data: pin to the first bone
                continue;
            }
            if (boneA !== 0xff) {
                skinIndices[i * 4] = boneA;
                skinWeights[i * 4] = weightA / total;
            }
            if (boneB !== 0xff) {
                skinIndices[i * 4 + 1] = boneB;
                skinWeights[i * 4 + 1] = weightB / total;
            }
        }
    }

    // Faces
    const faceCount = view.getUint32(faceOffset, true);
    const indices = new Uint16Array(faceCount * 3);
    for (let i = 0; i < faceCount; i++) {
        const base = faceOffset + 4 + i * 6;
        const a = view.getUint16(base, true);
        const b = view.getUint16(base + 2, true);
        const c = view.getUint16(base + 4, true);
        if (a >= vertexCount || b >= vertexCount || c >= vertexCount) {
            throw new Error(`Face ${i} references a vertex out of range`);
        }
        indices[i * 3] = a;
        indices[i * 3 + 1] = flipHandedness ? c : b;
        indices[i * 3 + 2] = flipHandedness ? b : c;
    }

    const geometry = new THREE.BufferGeometry();
    geometry.setAttribute('position', new THREE.BufferAttribute(positions, 3));
    geometry.setAttribute('normal', new THREE.BufferAttribute(normals, 3));
    geometry.setAttribute('uv', new THREE.BufferAttribute(uvs, 2));
    geometry.setIndex(new THREE.BufferAttribute(indices, 1));
    if (skinIndices) {
        geometry.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(skinIndices, 4));
        geometry.setAttribute('skinWeight', new THREE.Float32BufferAttribute(skinWeights, 4));
    }
    geometry.userData = { meshName, materialName, boneNames, vertexStride, skinned: skinIndices !== null };

    return geometry;
}

/**
 * JMXVBMT 0102 (.bmt) -> material descriptions.
 * Layout verified against every .bmt under prim/mtrl/{char,avatar,item}
 * (1011 files), each parsed exactly to its last byte.
 *
 *   0x00  char[12]  "JMXVBMT 0102"
 *   0x0C  u32       material count
 *   per material:
 *     u32 len + name (may be empty / contain spaces, e.g. "08 - Default")
 *     4 x RGBA float   (diffuse, ambient, specular, emissive: D3DMATERIAL9 order)
 *     f32             power
 *     u32             flags
 *     u32 len + texture file name (may be empty; .ddj, bare name or full path)
 *     f32             texture opacity (usually 1.0)
 *     3 bytes         unknown (varies per file)
 *     -- only when (flags & 0x2000): a second (normal map) texture --
 *     u32 len + texture file name
 *     u32             unknown (0)
 *
 * flags: bit 0 selects the client's alpha-test pass, which drops only fully transparent
 * texels (ALPHAREF 0, D3DCMP_GREATER; hair cut-outs and avatar cloth rely on it);
 * bit 0x100 marks a diffuse map, bit 0x200 an alpha channel, 0x2000 a normal-map layer.
 */
export function parseBmt(buffer) {
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVBMT 0102') {
        throw new Error(`Unsupported BMT signature: "${signature}"`);
    }

    const count = view.getUint32(0x0c, true);
    const materials = [];
    let pos = 0x10;

    const readString = () => {
        const length = view.getUint32(pos, true);
        pos += 4;
        const value = decoder.decode(bytes.subarray(pos, pos + length));
        pos += length;
        return value;
    };

    for (let i = 0; i < count; i++) {
        const name = readString();

        const colors = [];
        for (let j = 0; j < 4; j++) {
            colors.push([
                view.getFloat32(pos, true),
                view.getFloat32(pos + 4, true),
                view.getFloat32(pos + 8, true),
                view.getFloat32(pos + 12, true),
            ]);
            pos += 16;
        }

        const power = view.getFloat32(pos, true);
        const flags = view.getUint32(pos + 4, true);
        pos += 8;

        const texture = readString();

        // Texture opacity and a 3-byte tail, always present even when the texture name is empty.
        const opacity = view.getFloat32(pos, true);
        pos += 4;
        const tail = Array.from(bytes.subarray(pos, pos + 3), (byte) => byte.toString(16).padStart(2, '0')).join(' ');
        pos += 3;

        // Flag 0x2000: a second texture layer (normal map) follows.
        let normal = null;
        if ((flags & 0x2000) !== 0) {
            normal = readString();
            pos += 4; // unknown trailer
        }

        materials.push({
            name,
            diffuse: colors[0],
            ambient: colors[1],
            specular: colors[2],
            emissive: colors[3],
            power,
            flags,
            texture,
            normal,
            opacity,
            tail,
        });
    }

    if (pos !== bytes.length) {
        materials.warning = `${bytes.length - pos} unread bytes at the end of the file`;
    }

    return { materials };
}

/**
 * JMXVDDJ 1000 (.ddj) -> THREE.CompressedTexture.
 * Layout verified against tsword_07_09.ddj: a 20-byte header (signature,
 * u32 payload size, u32 type = 3) followed by an ordinary DDS file
 * (512x256, DXT3, 10 mip levels).
 *
 * Compressed S3TC textures need the WEBGL_compressed_texture_s3tc extension.
 * Desktop browsers have it, many phones don't.
 */
export function parseDdj(buffer) {
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVDDJ 1000') {
        throw new Error(`Unsupported DDJ signature: "${signature}"`);
    }
    if (decoder.decode(bytes.subarray(20, 24)) !== 'DDS ') {
        throw new Error('DDJ payload is not a DDS file');
    }

    const dds = new DDSLoader().parse(buffer.slice(20), true);
    const texture = new THREE.CompressedTexture(dds.mipmaps, dds.width, dds.height, dds.format);
    texture.minFilter = dds.mipmapCount > 1 ? THREE.LinearMipmapLinearFilter : THREE.LinearFilter;
    texture.magFilter = THREE.LinearFilter;
    texture.wrapS = THREE.RepeatWrapping;
    texture.wrapT = THREE.RepeatWrapping;
    texture.colorSpace = THREE.SRGBColorSpace;
    texture.generateMipmaps = false;
    texture.needsUpdate = true;

    return texture;
}

/**
 * JMXVBSK 0101 (.bsk) -> bone list.
 * Layout verified against europewoman_skel.bsk (45 bones, parsed to the byte).
 *
 *   0x00  char[12]  "JMXVBSK 0101"
 *   0x0C  u32       bone count
 *   per bone:
 *     u8   flag (always 0 here)
 *     u32 len + name
 *     u32 len + parent name (empty for the root)
 *     3 x [quaternion xyzw, position xyz] = 21 floats:
 *         local (relative to parent), world, inverse world
 *     u32 child count, then [u32 len + name] per child
 *   8 zero bytes at the end of the file.
 *
 * Checked: world = parentWorld * local for every bone (and the inverse is the
 * inverse of that), except 'Spine_Base' whose stored world is identity (a
 * helper). Its children are still consistent with the local chain, so
 * createSkeleton only uses the local transforms.
 *
 * Bind pose is a T-pose, Y up, facing -Z, about 16 units tall.
 * Pass the same flipHandedness you gave parseBms.
 */
export function parseBsk(buffer, { flipHandedness = false } = {}) {
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVBSK 0101') {
        throw new Error(`Unsupported BSK signature: "${signature}"`);
    }

    const count = view.getUint32(0x0c, true);
    const zSign = flipHandedness ? -1 : 1;
    const bones = [];
    let pos = 0x10;

    for (let i = 0; i < count; i++) {
        pos += 1; // flag

        const nameLength = view.getUint32(pos, true);
        pos += 4;
        const name = decoder.decode(bytes.subarray(pos, pos + nameLength));
        pos += nameLength;

        const parentLength = view.getUint32(pos, true);
        pos += 4;
        const parent = decoder.decode(bytes.subarray(pos, pos + parentLength));
        pos += parentLength;

        const floats = new Float32Array(21);
        for (let j = 0; j < 21; j++) {
            floats[j] = view.getFloat32(pos + j * 4, true);
        }
        pos += 84;

        // Mirroring across Z: position.z = -z, quaternion (x, y, z, w) -> (-x, -y, z, w)
        const local = {
            quaternion: [floats[0] * zSign, floats[1] * zSign, floats[2], floats[3]],
            position: [floats[4], floats[5], floats[6] * zSign],
        };

        const childCount = view.getUint32(pos, true);
        pos += 4;
        const children = [];
        for (let j = 0; j < childCount; j++) {
            const childLength = view.getUint32(pos, true);
            pos += 4;
            children.push(decoder.decode(bytes.subarray(pos, pos + childLength)));
            pos += childLength;
        }

        bones.push({ name, parent, local, children });
    }

    return { bones };
}

/**
 * parseBsk result -> THREE.Skeleton in bind pose.
 * Returns { skeleton, rootBones, boneByName }. Add rootBones to the scene
 * (or to a Group) so the bones get a world matrix.
 */
export function createSkeleton(bsk) {
    const bones = [];
    const boneByName = new Map();
    const rootBones = [];

    for (const data of bsk.bones) {
        const bone = new THREE.Bone();
        bone.name = data.name;
        bone.position.fromArray(data.local.position);
        bone.quaternion.fromArray(data.local.quaternion);

        if (!data.parent) {
            rootBones.push(bone);
        } else {
            const parentBone = boneByName.get(data.parent);
            if (!parentBone) {
                throw new Error(`Bone "${data.name}" appears before its parent "${data.parent}"`);
            }
            parentBone.add(bone);
        }

        boneByName.set(data.name, bone);
        bones.push(bone);
    }

    for (const root of rootBones) {
        root.updateMatrixWorld(true);
    }

    return { skeleton: new THREE.Skeleton(bones), rootBones, boneByName };
}

/**
 * Geometry from parseBms + skeleton from createSkeleton -> THREE.SkinnedMesh.
 *
 * Remaps the mesh's local bone indices to the skeleton's bone order by name.
 * Body meshes are stored in bind-pose world space (the torso sits at y 12..14
 * on a skeleton whose neck is at y 14), so the bind matrix is identity. Verified
 * in node: at rest the skinned vertices equal the file's positions, and moving
 * a bone moves only the vertices weighted to it.
 *
 * Item meshes such as the sword are modelled around the origin: pass { boneSpace: true }
 * for those (see below).
 */
export function createSkinnedMesh(geometry, material, { skeleton, boneByName }, { boneSpace = false } = {}) {
    if (!geometry.userData.skinned) {
        throw new Error('Geometry has no skin data');
    }

    // Some replacing items (leg clothes, ...) reference helper bones ("Bone02", "Bone03") that only
    // exist in a variant skeleton. They usually carry a small influence, so drop those influences and
    // renormalize the vertex weights instead of failing to draw the whole item.
    const remap = geometry.userData.boneNames.map((name) => {
        const bone = boneByName.get(name);
        if (bone) {
            return skeleton.bones.indexOf(bone);
        }
        if (/^Bone\d+$/i.test(name)) {
            return -1;
        }
        throw new Error(`Bone "${name}" is not in the skeleton`);
    });

    const skinned = geometry.clone();
    const local = geometry.getAttribute('skinIndex').array;
    const remapped = new Uint16Array(local.length);
    for (let i = 0; i < local.length; i++) {
        const mapped = remap[local[i]];
        remapped[i] = mapped < 0 ? 0 : mapped;
    }
    skinned.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(remapped, 4));

    if (remap.some((index) => index < 0)) {
        const weights = geometry.getAttribute('skinWeight').array;
        const adjusted = new Float32Array(weights.length);
        for (let base = 0; base < local.length; base += 4) {
            let sum = 0;
            for (let k = 0; k < 4; k++) {
                const weight = remap[local[base + k]] < 0 ? 0 : weights[base + k];
                adjusted[base + k] = weight;
                sum += weight;
            }
            if (sum > 0) {
                for (let k = 0; k < 4; k++) {
                    adjusted[base + k] /= sum;
                }
            } else {
                adjusted[base] = 1; // every influence was a helper bone: pin to the first skeleton bone
            }
        }
        skinned.setAttribute('skinWeight', new THREE.Float32BufferAttribute(adjusted, 4));
    }

    const mesh = new THREE.SkinnedMesh(skinned, material);
    mesh.frustumCulled = false;

    // Item meshes (weapons) are modelled around their own origin, in the space of the bone they
    // are bound to, so a vertex goes to boneWorld * vertex. That is a skeleton whose bind
    // inverses are identity. Body meshes are in bind-pose world space and use the real inverses.
    if (boneSpace) {
        const identities = skeleton.bones.map(() => new THREE.Matrix4());
        mesh.bind(new THREE.Skeleton(skeleton.bones, identities), new THREE.Matrix4());
        return mesh;
    }

    mesh.bind(skeleton, new THREE.Matrix4());
    return mesh;
}

/**
 * JMXVBAN 0102 (.ban) -> animation data.
 * Layout from the public SilkroadDoc wiki. NOT yet checked against a real .ban file
 * (none uploaded so far): only against a file I wrote to the same layout.
 *
 *   char[12] "JMXVBAN 0102", u32 0, u32 0
 *   u32 len + name, u32 duration (ms), u32 framesPerSecond, u32 type (0 one-shot, 1 cyclic)
 *   u32 keyframeTimeCount, then u32 time (ms) each
 *   u32 animatedBoneCount, per bone:
 *     u32 len + bone name, u32 keyframeCount,
 *     per keyframe: quaternion x y z w (4 f32) + translation x y z (3 f32), relative to the parent bone
 *
 * Bones that are not listed keep their bind pose.
 * Pass the same flipHandedness as parseBms and parseBsk.
 */
export function parseBan(buffer, { flipHandedness = false } = {}) {
    const view = new DataView(buffer);
    const bytes = new Uint8Array(buffer);

    const signature = decoder.decode(bytes.subarray(0, 12));
    if (signature !== 'JMXVBAN 0102') {
        throw new Error(`Unsupported BAN signature: "${signature}"`);
    }

    let pos = 20;
    const nameLength = view.getUint32(pos, true);
    pos += 4;
    const name = decoder.decode(bytes.subarray(pos, pos + nameLength));
    pos += nameLength;

    const duration = view.getUint32(pos, true);
    const framesPerSecond = view.getUint32(pos + 4, true);
    const cyclic = view.getUint32(pos + 8, true) === 1;
    pos += 12;

    const timeCount = view.getUint32(pos, true);
    pos += 4;
    const times = new Float32Array(timeCount);
    for (let i = 0; i < timeCount; i++) {
        times[i] = view.getUint32(pos, true);
        pos += 4;
    }

    const zSign = flipHandedness ? -1 : 1;
    const boneCount = view.getUint32(pos, true);
    pos += 4;
    const bones = [];
    for (let i = 0; i < boneCount; i++) {
        const boneNameLength = view.getUint32(pos, true);
        pos += 4;
        const boneName = decoder.decode(bytes.subarray(pos, pos + boneNameLength));
        pos += boneNameLength;

        const keyframeCount = view.getUint32(pos, true);
        pos += 4;
        const rotations = new Float32Array(keyframeCount * 4);
        const translations = new Float32Array(keyframeCount * 3);
        for (let j = 0; j < keyframeCount; j++) {
            // Mirroring across Z: quaternion (x, y, z, w) -> (-x, -y, z, w), translation z -> -z
            rotations[j * 4] = view.getFloat32(pos, true) * zSign;
            rotations[j * 4 + 1] = view.getFloat32(pos + 4, true) * zSign;
            rotations[j * 4 + 2] = view.getFloat32(pos + 8, true);
            rotations[j * 4 + 3] = view.getFloat32(pos + 12, true);
            translations[j * 3] = view.getFloat32(pos + 16, true);
            translations[j * 3 + 1] = view.getFloat32(pos + 20, true);
            translations[j * 3 + 2] = view.getFloat32(pos + 24, true) * zSign;
            pos += 28;
        }
        bones.push({ name: boneName, keyframeCount, rotations, translations });
    }

    return { name, duration, framesPerSecond, cyclic, times, bones, unreadBytes: bytes.length - pos };
}

/**
 * parseBan result -> THREE.AnimationClip (times in seconds). One quaternion and one position
 * track per animated bone, looked up by bone name, so run it with an AnimationMixer whose
 * root contains the skeleton's root bone (loadCharacter does that).
 * Bones named in the file but missing from `boneNames` are skipped and returned in `missing`.
 */
export function createAnimationClip(ban, boneNames) {
    const tracks = [];
    const missing = [];
    const known = new Set(boneNames);

    // HandMid / HandMid2 are mount ("dummy") bones used to place weapons. The animation stores
    // their translations in a different space (e.g. y = -8.7 instead of the bind -0.01), and
    // applying them stretches the forearm. Rotations are fine; keep the bind local position.
    const skipPosition = /HandMid/i;

    for (const bone of ban.bones) {
        if (!known.has(bone.name)) {
            missing.push(bone.name);
            continue;
        }

        // Per-bone times: the shared list when the counts match, otherwise spread over the duration
        let times = ban.times;
        if (bone.keyframeCount !== ban.times.length) {
            times = new Float32Array(bone.keyframeCount);
            for (let i = 0; i < bone.keyframeCount; i++) {
                times[i] = bone.keyframeCount > 1 ? (i / (bone.keyframeCount - 1)) * ban.duration : 0;
            }
        }
        const seconds = Float32Array.from(times, (milliseconds) => milliseconds / 1000);

        tracks.push(new THREE.QuaternionKeyframeTrack(`${bone.name}.quaternion`, seconds, bone.rotations));
        if (!skipPosition.test(bone.name)) {
            tracks.push(new THREE.VectorKeyframeTrack(`${bone.name}.position`, seconds, bone.translations));
        }
    }

    const clip = new THREE.AnimationClip(ban.name, ban.duration / 1000, tracks);
    clip.userData = { cyclic: ban.cyclic, missing };
    return clip;
}
