import * as THREE from 'three';
import { DDSLoader } from 'three/addons/loaders/DDSLoader.js';

const decoder = new TextDecoder('latin1');

/**
 * JMXVRES 0109 (.bsr) -> plain object describing the model.
 * Layout verified against europewoman_summoner.bsr.
 *
 * Header (little endian):
 *   0x00  char[12]  "JMXVRES 0109"
 *   0x0C  u32       material block offset
 *   0x10  u32       mesh block offset
 *   0x14  u32       skeleton block offset
 *   0x18  u32       animation block offset
 *   0x1C  u32       mesh group block offset
 *   0x20  u32       animation group block offset
 *   0x24  u32       sound effect block offset
 *   0x44  u32 len + string  object name
 *
 * Blocks are read by jumping to their offset, never sequentially.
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
  };

  const result = {
    name: '',
    flags: 0,
    materials: [],
    meshes: [],
    skeletons: [],
    animations: [],
    meshGroups: [],
  };

  result.flags = view.getUint32(0x40, true); // 0x20000 on the base character, 0x20005 on a clothes item; meaning unknown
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

  // Skeleton: u32 count, then [u32 len][path] per entry (a trailing u32 follows, ignored)
  if (offsets.skeleton) {
    let pos = offsets.skeleton;
    const count = view.getUint32(pos, true);
    pos += 4;
    for (let i = 0; i < count; i++) {
      const length = view.getUint32(pos, true);
      pos += 4;
      result.skeletons.push(decoder.decode(bytes.subarray(pos, pos + length)));
      pos += length;
    }
  }

  // Animations: two u32 I could not identify (0x1000, 0), u32 count, then [u32 len][path]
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
  // meshIndex refers to the position in result.meshes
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

  return result;
}

/**
 * JMXVBMS 0110 (.bms) -> THREE.BufferGeometry.
 * Layout verified against tsword_09.bms (static weapon, 1 bone).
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
  if (signature !== 'JMXVBMS 0110') {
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

  const vertexStride = (boneOffset - (vertexOffset + 4)) / vertexCount;
  if (!Number.isInteger(vertexStride) || vertexStride < 32) {
    throw new Error(`Unexpected vertex stride ${vertexStride}; this BMS flavour is not supported yet`);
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
 * Layout verified on tsword_07_09.bmt (1 material), chinawoman_adventurer.bmt
 * and europewoman_summoner.bmt (2 materials each), all parsed to the last byte.
 *
 *   0x00  char[12]  "JMXVBMT 0102"
 *   0x0C  u32       material count
 *   per material:
 *     u32 len + name
 *     4 x RGBA float   (diffuse, ambient, specular, emissive: D3DMATERIAL9 order, a guess)
 *     f32             power
 *     u32             flags
 *     u32 len + texture file name (.ddj, no folder)
 *     7 bytes         f32 1.0, then 20 08 00 (identical in all 5 materials seen; meaning unknown)
 *
 * flags: 0x340 on body and sword materials, 0x341 on hair. Bit 0 looks like
 * "use the texture's alpha" (the hair texture has a real alpha cut-out, the
 * body and sword textures don't use theirs). That is a hypothesis from these
 * few samples.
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

  for (let i = 0; i < count; i++) {
    const nameLength = view.getUint32(pos, true);
    pos += 4;
    const name = decoder.decode(bytes.subarray(pos, pos + nameLength));
    pos += nameLength;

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

    const textureLength = view.getUint32(pos, true);
    pos += 4;
    const texture = decoder.decode(bytes.subarray(pos, pos + textureLength));
    pos += textureLength;

    const tail = Array.from(bytes.subarray(pos, pos + 7), (byte) => byte.toString(16).padStart(2, '0')).join(' ');
    pos += 7;

    if (i < count - 1) {
      const nextLength = view.getUint32(pos, true);
      const nextName = decoder.decode(bytes.subarray(pos + 4, pos + 4 + nextLength));
      if (nextLength < 1 || nextLength > 64 || !/^[A-Za-z0-9_]+$/.test(nextName)) {
        throw new Error(`BMT material "${name}": next material not found after the 7-byte tail; this file has a layout I haven't seen`);
      }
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
 * JMXVBAN 0102 (.ban) -> animation clips.
 * Layout based on spear_stand_city.ban and chinaman_fighter_standcity.ban.
 *
 * Header (little endian):
 *   0x00  char[12]  "JMXVBAN 0102"
 *   0x0C  u32       unknown (0)
 *   0x10  u32       unknown2 (always 0)
 *   0x14  u32       animation name length
 *   0x18  char[nameLen]  animation name (not null-terminated)
 *   After name:
 *     u32 baseOffset          (typically 0x91D)
 *     u32 numBones
 *     u32 unk1 (always 1?)
 *     u32 numFrames
 *     u32[numFrames] frameOffsets  (root bone frame offsets for compression?)
 *
 * Bone Entries (scattered throughout file, Format A):
 *   u32 nameLength, char[nameLength], u32 numFrames
 *   Followed by keyframe data: numFrames * 28 bytes (contiguous)
 *   Each bone appears to have two entry formats (Format A and Format B at different offsets)
 *   We scan for Format A entries (nameLength + "Bip..." + numFrames)
 *
 * Keyframe Data (per bone, immediately after Format A entry, contiguous):
 *   For each frame (numFrames times):
 *     float[4] quaternion (x, y, z, w)
 *     float[3] position (x, y, z)
 *   Total: 7 floats = 28 bytes per frame per bone
 *   Frame i data at: keyframeStart + i * 28
 *
 * Note: The coordinate system is DirectX (left-handed, Z forward).
 * The same flipHandedness used for BSK/BMS should be applied.
 */
export function parseBan(buffer, { flipHandedness = false } = {}) {
  // Handle both ArrayBuffer and Node.js Buffer
  const arrayBuffer = buffer instanceof ArrayBuffer
    ? buffer
    : buffer.buffer.slice(buffer.byteOffset, buffer.byteOffset + buffer.byteLength);
  const view = new DataView(arrayBuffer);
  const bytes = new Uint8Array(arrayBuffer);

  const signature = decoder.decode(bytes.subarray(0, 12));
  if (signature !== 'JMXVBAN 0102') {
    throw new Error(`Unsupported BAN signature: "${signature}"`);
  }

  // Read animation name (nameLength at 0x14, name at 0x18)
  const nameLength = view.getUint32(0x14, true);
  const name = decoder.decode(bytes.subarray(0x18, 0x18 + nameLength));

  const afterName = 0x18 + nameLength;
  const baseOffset = view.getUint32(afterName, true);
  const numBones = view.getUint32(afterName + 4, true);
  const unk1 = view.getUint32(afterName + 8, true); // always 1?
  const numFrames = view.getUint32(afterName + 12, true);

  // Scan for ALL bone entries (Format A: nameLength, "Bip...", numFrames)
  // This finds both root and all other bones in a single pass
  const boneEntries = [];

  for (let i = 0; i < bytes.length - 12; i++) {
    const nameLen = view.getUint32(i, true);
    if (nameLen < 5 || nameLen > 40) continue; // reasonable bone name length
    if (i + 4 + nameLen + 4 > bytes.length) continue;

    // Check for "Bip" prefix (all bone names start with "Bip")
    if (bytes[i + 4] !== 0x42 || bytes[i + 5] !== 0x69 || bytes[i + 6] !== 0x70) continue; // "Bip"

    // Check for numFrames after name (must match header numFrames or be 14/23)
    const nameEnd = i + 4 + nameLen;
    const numFramesCheck = view.getUint32(nameEnd, true);
    if (numFramesCheck !== numFrames && numFramesCheck !== 14 && numFramesCheck !== 23) continue;

    const boneName = decoder.decode(bytes.subarray(i + 4, nameEnd));
    const entryEnd = nameEnd + 4;
    const keyframeStart = entryEnd;

    // Avoid duplicates (same name at nearby offsets - Format A and Format B both exist)
    const isDuplicate = boneEntries.some(e => e.name === boneName && Math.abs(e.keyframeStart - keyframeStart) < 100);
    if (!isDuplicate) {
      boneEntries.push({ name: boneName, keyframeStart, index: boneEntries.length });
    }
  }

  // Sort by keyframeStart to maintain consistent order
  boneEntries.sort((a, b) => a.keyframeStart - b.keyframeStart);

  // Verify we found the expected number of bones
  if (boneEntries.length !== numBones) {
    console.warn(`BAN parse: expected ${numBones} bones, found ${boneEntries.length}`);
  }

  // Parse keyframe data for each bone (contiguous layout: frame i at keyframeStart + i * 28)
  const tracks = new Map();
  const zSign = flipHandedness ? -1 : 1;
  const times = new Float32Array(numFrames);

  // Assume 30 FPS (common for game animations), each frame = 1/30 second
  for (let f = 0; f < numFrames; f++) {
    times[f] = f / 30;
  }

  for (const bone of boneEntries) {
    const positions = new Float32Array(numFrames * 3);
    const rotations = new Float32Array(numFrames * 4);

    for (let f = 0; f < numFrames; f++) {
      // Contiguous layout: each frame is 28 bytes
      const framePos = bone.keyframeStart + f * 28;

      if (framePos + 28 > arrayBuffer.byteLength) {
        // Out of bounds, fill with identity
        rotations[f * 4] = 0;
        rotations[f * 4 + 1] = 0;
        rotations[f * 4 + 2] = 0;
        rotations[f * 4 + 3] = 1;
        positions[f * 3] = 0;
        positions[f * 3 + 1] = 0;
        positions[f * 3 + 2] = 0;
        continue;
      }

      // Quaternion (x, y, z, w) - DirectX coordinate system
      const qx = view.getFloat32(framePos, true);
      const qy = view.getFloat32(framePos + 4, true);
      const qz = view.getFloat32(framePos + 8, true);
      const qw = view.getFloat32(framePos + 12, true);

      // Position (x, y, z)
      const px = view.getFloat32(framePos + 16, true);
      const py = view.getFloat32(framePos + 20, true);
      const pz = view.getFloat32(framePos + 24, true);

      // Convert to right-handed (three.js): negate Z for position, negate X,Y for quaternion
      rotations[f * 4] = qx * zSign;
      rotations[f * 4 + 1] = qy * zSign;
      rotations[f * 4 + 2] = qz;
      rotations[f * 4 + 3] = qw;

      positions[f * 3] = px;
      positions[f * 3 + 1] = py;
      positions[f * 3 + 2] = pz * zSign;
    }

    tracks.set(bone.name, { times, positions, rotations });
  }

  const duration = numFrames / 30; // seconds at 30 FPS

  return { tracks, duration, name, numFrames, numBones: boneEntries.length };
}

/**
 * Parse a .ban file into THREE.AnimationClip compatible tracks.
 * Wrapper that returns tracks Map and duration.
 */
export function parseBanToTracks(buffer, options = {}) {
  const { tracks, duration, name } = parseBan(buffer, options);
  return { tracks, duration, name };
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
 * Not verified: item meshes such as the sword are modelled around the origin,
 * so they are probably attached to a bone rather than bound in world space.
 */
export function createSkinnedMesh(geometry, material, { skeleton, boneByName }) {
  if (!geometry.userData.skinned) {
    throw new Error('Geometry has no skin data');
  }

  const remap = geometry.userData.boneNames.map((name) => {
    const bone = boneByName.get(name);
    if (!bone) {
      throw new Error(`Bone "${name}" is not in the skeleton`);
    }
    return skeleton.bones.indexOf(bone);
  });

  const skinned = geometry.clone();
  const local = geometry.getAttribute('skinIndex').array;
  const remapped = new Uint16Array(local.length);
  for (let i = 0; i < local.length; i++) {
    remapped[i] = remap[local[i]];
  }
  skinned.setAttribute('skinIndex', new THREE.Uint16BufferAttribute(remapped, 4));

  const mesh = new THREE.SkinnedMesh(skinned, material);
  mesh.frustumCulled = false;
  mesh.bind(skeleton, new THREE.Matrix4());
  return mesh;
}
