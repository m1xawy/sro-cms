/**
 * SROEffect.js - everything about weapon effects.
 *
 *   1. The .efp reader ("JMXVEFF 0010".."0013"), the game's particle effect files.
 *   2. The resinfo tables (itemtypenumber, itemoption, itemoptionefp, itemrare) under
 *      /SRO/Media/resinfo that map an item code to its glow row, its +N effect and every
 *      rarity layer, plus the additive weapon glow overlay.
 *   3. The .efp particle runtime (the client's CEFEffect simulation, 20 Hz).
 *   4. The .efp renderer (billboards, plates and linked ribbons, D3D9 blend state).
 *   5. createPaletteEffects(), the ambient .efp layers the item/avatar BSR palette carries.
 *   6. createWeaponEffect(), which combines the above for weapons and shields.
 *
 * The file only reads game data; nothing here is baked art. It is loaded next to
 * SROLoader.js (file format parsers) and char-viewer.js (canvas + init).
 */

import * as THREE from 'https://cdn.jsdelivr.net/npm/three@0.160.0/+esm';

// =====================================================================================
// 1. .efp reader
// =====================================================================================

const decoder = new TextDecoder('latin1');

class Cursor {
  constructor(buffer) {
    this.view = new DataView(buffer);
    this.bytes = new Uint8Array(buffer);
    this.pos = 0;
  }

  need(size) {
    if (this.pos + size > this.bytes.length) {
      throw new Error(`EFP: read past the end at 0x${this.pos.toString(16)}`);
    }
  }

  u8() { this.need(1); return this.view.getUint8(this.pos++); }
  i32() { this.need(4); const v = this.view.getInt32(this.pos, true); this.pos += 4; return v; }
  u32() { this.need(4); const v = this.view.getUint32(this.pos, true); this.pos += 4; return v; }
  f32() { this.need(4); const v = this.view.getFloat32(this.pos, true); this.pos += 4; return v; }

  text(length) {
    this.need(length);
    const value = decoder.decode(this.bytes.subarray(this.pos, this.pos + length));
    this.pos += length;
    return value;
  }

  string() {
    const length = this.i32();
    if (length < 0 || length > 8192) {
      throw new Error(`EFP: bad string length ${length} at 0x${(this.pos - 4).toString(16)}`);
    }
    return this.text(length);
  }

  count() {
    const value = this.i32();
    if (value < 0 || value > 100000) {
      throw new Error(`EFP: bad count ${value} at 0x${(this.pos - 4).toString(16)}`);
    }
    return value;
  }

  floats(n) { return Array.from({ length: n }, () => this.f32()); }

  color() {
    const b = this.u8();
    const g = this.u8();
    const r = this.u8();
    const a = this.u8();
    return [r, g, b, a];
  }

  list(readItem) {
    const n = this.count();
    return Array.from({ length: n }, () => readItem());
  }
}

// ---- shared pieces ------------------------------------------------------------------------

const readEmit = (c) => ({ min: c.u32(), max: c.u32(), burstRate: c.u32(), minParticles: c.u32(), spawnRate: c.f32() });

// a value graph over time: [begin, end] and a list of (time, value) points
const readGraph = (c, readValue) => ({
  begin: c.f32(),
  end: c.f32(),
  points: c.list(() => ({ time: c.f32(), value: readValue() })),
});

function readResource(c) {
  const resource = {
    backFaceType: c.u32(),
    srcBlend: c.i32(),
    dstBlend: c.i32(),
    srcTextureArg1: c.i32(),
    srcTextureArg2: c.i32(),
    srcTextureOp: c.i32(),
    dstTextureArg1: c.i32(),
    dstTextureArg2: c.i32(),
    dstTextureOp: c.i32(),
    meshes: [],
  };
  resource.meshes = c.list(() => ({ path: c.string(), textures: c.list(() => c.string()) }));
  return resource;
}

// ---- parameters of the global data block (kind given by a name) -----------------------------

function readParameter(c, kind) {
  switch (kind) {
    case 'float': return { kind, value: c.f32() };
    case 'Vector': return { kind, value: c.floats(3) };
    case 'Matrix': return { kind, value: c.floats(16) };
    case 'SEFStaticEmit': return { kind, value: readEmit(c) };
    case 'AxisVector4': return { kind, left: c.floats(4), right: c.floats(16) };
    case 'RotVector': return { kind, left: c.floats(3), right: c.floats(16) };
    case 'AngleVector1': return { kind, left: c.floats(3), right: c.floats(3) };
    case 'FrameScale': return { kind, value: c.list(() => c.floats(3)) };
    case 'BlendScaleGraph': return { kind, value: readGraph(c, () => c.floats(3)) };
    case 'BlendScaleGraphPointer': return { kind, value: c.f32() };
    case 'FrameDiffuse': return { kind, value: c.list(() => c.color()) };
    case 'BlendDiffuseGraph': return { kind, value: readGraph(c, () => c.color()) };
    case 'FrameBANRotation': return { kind, frame: c.f32(), value: c.list(() => c.floats(16)) };
    case 'FrameBANPosition': return { kind, frame: c.f32(), value: c.list(() => c.floats(3)) };
    case 'BSAnimation': return { kind, value: c.list(() => c.string()) };
    case 'FrameTextureSlide': return { kind, frame: c.floats(3), value: c.list(() => c.floats(4)) };
    default: throw new Error(`EFP: unknown parameter kind "${kind}" at 0x${c.pos.toString(16)}`);
  }
}

// ---- command lines ------------------------------------------------------------------------

// payload shape of each command, by command name
const COMMAND_PAYLOADS = {
  StaticEmit: 'emit',
  Attraction: 'float',
  SetPosition: 'vec3', SetSpherePos: 'vec3', SetVelocity: 'vec3', Force: 'vec3',
  SetRotationMat: 'mat', SetRVelocityMat: 'mat',
  SetRotation: 'rot', SetRVelocity: 'rot',
  SetRotationAxis: 'axis', SetRVelocityAxis: 'axis', SetShapeRot: 'axis', SetShapeRotVel: 'axis',
  SetConePos: 'cone', SetConeVel: 'cone', ConeForce: 'cone',
  SetGraphScale: 'scales',
  SetGraphRandomScale: 'float',
  SetGraphDiffuse: 'colors',
  SetBANRot: 'banRot',
  SetBANPos: 'banPos',
  TextureSlide: 'slide',
  NeverExtinct: 'none', NormalTimeExtinct: 'none', NormalTimeLoop: 'none', NormalTimeLife: 'none',
  ViewNone: 'none', ViewBillboard: 'none', ViewVBillboard: 'none', ViewYBillboard: 'none',
  RenderNone: 'none', RenderMesh: 'none', RenderPlate: 'none', RenderLinkObj: 'none', RenderLinkPipe: 'none', RenderLinkDPipe: 'none',
  ProgramUpdate: 'none',
};

function readPayload(c, shape) {
  switch (shape) {
    case 'none': return null;
    case 'emit': return { kind: 'emit', ...readEmit(c) };
    case 'float': return { kind: 'float', value: c.f32() };
    case 'vec3': return { kind: 'vec3', value: c.floats(3) };
    case 'mat': return { kind: 'mat', value: c.floats(16) };
    case 'rot': return { kind: 'rot', left: c.floats(3), right: c.floats(16) };
    case 'axis': return { kind: 'axis', left: c.floats(4), right: c.floats(16) };
    case 'cone': return { kind: 'cone', left: c.floats(3), right: c.floats(3) };
    case 'scales': return { kind: 'scales', value: c.list(() => c.floats(3)) };
    case 'colors': return { kind: 'colors', value: c.list(() => c.color()) };
    case 'banRot': return { kind: 'banRot', frame: c.f32(), value: c.list(() => c.floats(16)) };
    case 'banPos': return { kind: 'banPos', frame: c.f32(), value: c.list(() => c.floats(3)) };
    case 'slide': return { kind: 'slide', frame: c.floats(3), value: c.list(() => c.floats(4)) };
    default: throw new Error(`EFP: internal, unknown payload shape ${shape}`);
  }
}

// one command line, or null when the "present" byte is 0
function readCommand(c) {
  if (c.u8() === 0) return null;
  const name = c.string();
  const shape = COMMAND_PAYLOADS[name];
  if (shape === undefined) {
    throw new Error(`EFP: unknown command "${name}" at 0x${c.pos.toString(16)}`);
  }
  return { name, flags: c.u8(), flag2: c.u8(), start: c.f32(), spacing: c.f32(), end: c.f32(), payload: readPayload(c, shape) };
}

const readProgram = (c) => c.list(() => readCommand(c));

// ---- controllers (named blocks at the top of an effect object) ----------------------------

function readController(c) {
  const name = c.string();
  switch (name) {
    case 'NormalTimeLife':
    case 'NormalTimeLoopLife':
      return { name };
    case 'StaticEmit': return { name, emit: readEmit(c) };
    case 'LinkMode': return { name, values: [c.u32(), c.u32(), c.u32(), c.u32()] };
    case 'BAN': return { name, animations: c.list(() => c.string()) };
    case 'ViewMode': return { name, command: c.string() };
    case 'Shape': return { name, command: c.string(), resource: readResource(c) };
    case 'ScaleGraph': {
      const x = readGraph(c, () => c.f32());
      const y = readGraph(c, () => c.f32());
      const z = readGraph(c, () => c.f32());
      return { name, x, y, z, extra: [c.f32(), c.f32()] };
    }
    case 'DiffuseGraph': {
      const alpha = readGraph(c, () => c.u8());
      const diffuse = readGraph(c, () => c.color());
      return { name, alpha, diffuse };
    }
    case 'Program': return { name, program: readProgram(c) };
    default: throw new Error(`EFP: unknown controller "${name}" at 0x${c.pos.toString(16)}`);
  }
}

// ---- effect object ------------------------------------------------------------------------

function readEffectObject(c) {
  const effect = {};
  effect.dataOffset = c.u32();
  effect.name = c.string();
  effect.controllers = c.list(() => readController(c));
  effect.totalFrames = c.i32();
  effect.parameters = c.list(() => {
    const kind = c.string();
    return readParameter(c, kind);
  });
  effect.preProgram = readProgram(c);
  effect.emitterProgram = readProgram(c);
  effect.postEmitterProgram = readProgram(c);
  effect.lifeCommand = readCommand(c);
  effect.updateProgram = readProgram(c);
  effect.unknown = [c.u8(), c.u8(), c.i32(), c.i32(), c.i32(), c.u8(), c.i32(), c.u8()];
  effect.viewCommand = readCommand(c);
  effect.resource = readResource(c);
  effect.renderCommand = readCommand(c);
  effect.trailingProgram = readProgram(c);
  effect.renderProgram = readProgram(c);
  effect.children = c.list(() => readEffectObject(c));
  return effect;
}

/** Read an .efp file (ArrayBuffer) -> { version, root }. Throws on anything unexpected, or on leftover bytes. */
export function parseEffect(buffer) {
  const c = new Cursor(buffer);
  const signature = c.text(8);
  if (signature !== 'JMXVEFF ') {
    throw new Error(`EFP: bad signature "${signature}"`);
  }
  const version = Number(c.text(4));
  if (![10, 11, 12, 13].includes(version)) {
    throw new Error(`EFP: version ${version} not supported (only 0010-0013)`);
  }
  // 0012 added the effect's own scale; 0013 added a draw-order flag and two reserved words.
  const scale = version >= 12 ? c.f32() : 1;
  const flags = version >= 13 ? c.u32() : 0;
  if (version >= 13) {
    c.u32();
    c.u32();
  }

  const root = readEffectObject(c);
  if (c.pos !== c.bytes.length) {
    throw new Error(`EFP: ${c.bytes.length - c.pos} unread byte(s) at 0x${c.pos.toString(16)}`);
  }
  return { version, root, scale, flags };
}

/** Every texture path an effect (and its children) names, for preloading. */
export function effectTexturePaths(effect) {
  const found = new Set();
  const visit = (node) => {
    const resources = [node.resource, ...node.controllers.map((controller) => controller.resource)];
    for (const resource of resources) {
      for (const mesh of resource?.meshes ?? []) {
        for (const texture of mesh.textures) {
          if (texture && texture.toLowerCase() !== 'none') found.add(texture);
        }
      }
    }
    node.children.forEach(visit);
  };
  visit(effect.root);
  return [...found];
}

// =====================================================================================
// 2. Glow table
// =====================================================================================

/**
 * One row of the client's Media/resinfo/itemtypenumber.txt = one glow:
 *   itemType  minPlus  offX,offY  texture  duration  (7)  colorMax  colorMin  (1000)  flag
 *   - itemType    the glow type (itemoption.txt maps an item code to it)
 *   - minPlus     the glow shows from this plus level up; a level between two rows uses the lower row
 *   - offX,offY   how the glow texture scrolls over the item (UV units per frame, assumed 60 fps)
 *   - texture     the glow texture, a .ddj under prim\mtrl\itemoption
 *   - duration    seconds for the tint to go from colorMin to colorMax
 *   - colorMax / colorMin   RGB as 0..1 fractions
 * The two columns I can't explain (the 7 and the 1000) are ignored.
 */

// Additive light that leaves the canvas alpha alone. Plain AdditiveBlending also writes alpha, which on a
// transparent canvas turns every drawn pixel (even black ones) into an opaque dark mark.
const ADDITIVE_KEEP_ALPHA = {
  blending: THREE.CustomBlending,
  blendEquation: THREE.AddEquation,
  blendSrc: THREE.SrcAlphaFactor,
  blendDst: THREE.OneFactor,
  blendSrcAlpha: THREE.ZeroFactor,
  blendDstAlpha: THREE.OneFactor,
};

export const UV_SCROLL_FPS = 60;

/**
 * Parse itemtypenumber.txt into rows. Lines that don't start with a number (comments) are
 * skipped, so an empty or missing file simply gives no glow.
 */
export function parseGlowTable(text) {
  const rows = [];
  for (const line of text.split(/\r?\n/)) {
    const cells = line.trim().split(/\s+/);
    if (cells.length < 8 || !/^\d+$/.test(cells[0])) continue;

    rows.push({
      itemType: Number(cells[0]),
      minPlus: Number(cells[1]),
      offset: cells[2].split(',').map(Number),
      texture: cells[3],
      duration: Number(cells[4]),
      colorMax: cells[6].split(',').map(Number),
      colorMin: cells[7].split(',').map(Number),
      flag: Number(cells[9] ?? 0),
    });
  }
  return rows;
}


/** The row for an item type and plus level, or null when the level is below the first row. */
export function findGlow(itemType, level, rows = []) {
  const candidates = rows.filter((row) => row.itemType === itemType && row.minPlus <= level);
  if (candidates.length === 0) return null;
  return candidates.reduce((best, row) => (row.minPlus > best.minPlus ? row : best));
}

// =====================================================================================
// 3. .efp particle runtime (the game's own effect simulation)
// =====================================================================================

/**
 * The .efp runtime follows the game client's EasyFx update (CEFEffect / CEFUpdater / CEFGroup /
 * CEFElement). Every object of the file is a particle system that emits from each live particle
 * of its parent; the root system is emitted by the effect object itself. The simulation runs on
 * the client's 50 ms grid, in world (scale) units, and the renderer draws the plates in gamma
 * space like Direct3D 9.
 *
 * The parsed JMXVEFF tree is first rewritten into the flat shape the runtime uses: one node per
 * object, with its baked per-frame command table, render state, emitter settings and children.
 */

/**
 * The game's itemdata (the optionefp rows of the item catalog) gives every weapon effect a
 * min_plus of 8: the glow table starts the coloured sheen at +3, but the .efp particles only
 * appear on a +8 weapon or better.
 */
export const WEAPON_EFFECT_MIN_PLUS = 8;

// ---- the client's item resinfo tables --------------------------------------------------------
// /SRO/Media/resinfo holds the same rows the client reads:
//   itemtypenumber.txt  the glow table (item type, min plus, texture, tint; see parseGlowTable)
//   itemoption.txt      item code -> glow item type (the first column of the glow table)
//   itemoptionefp.txt   item code -> the +N effect (file, scale_pct, socket, min_plus)
//   itemrare.txt        item code -> one or more rarity layers (file, scale_pct, socket)
// An item can stack several rare layers on different sockets (a light beam on one, the
// sparkle/fire on another), which is why the client shows more than one effect. The tables
// are optional: without them the item simply has no glow, +N or rarity effect.

const tabCells = (line) => line.split('\t');
const effectFile = (path) => path.replaceAll('\\', '/').split('/').pop();

/** Parse the four resinfo text files into lookup tables. Empty or missing input is allowed. */
export function parseResinfoTables({ itemtypenumber = '', itemoption = '', itemoptionefp = '', itemrare = '' } = {}) {
  const glowType = new Map();
  for (const line of itemoption.split(/\r?\n/)) {
    if (!line.trim()) continue;
    const cells = tabCells(line);
    const type = Number(cells[1]);
    if (cells[0].trim() && Number.isFinite(type)) glowType.set(cells[0].trim(), type);
  }

  const optionEfp = new Map();
  for (const line of itemoptionefp.split(/\r?\n/)) {
    if (!line.trim()) continue;
    const cells = tabCells(line);
    if (cells.length < 7) continue;
    const scale = Number(cells[2]);
    const bone = cells[3].trim();
    optionEfp.set(cells[0].trim(), {
      file: effectFile(cells[1].trim()),
      scale: Number.isFinite(scale) && scale > 0 ? scale / 100 : 1,
      bone: !bone || bone.toLowerCase() === 'none' ? null : bone,
      minPlus: Number(cells[5]) || WEAPON_EFFECT_MIN_PLUS,
    });
  }

  const rareEfp = new Map();
  for (const line of itemrare.split(/\r?\n/)) {
    if (!line.trim()) continue;
    const cells = tabCells(line);
    if (cells.length < 4) continue;
    const code = cells[0].trim();
    if (!code) continue;
    const scale = Number(cells[2]);
    const bone = cells[3].trim();
    const layer = {
      file: effectFile(cells[1].trim()),
      scale: Number.isFinite(scale) && scale > 0 ? scale / 100 : 1,
      bone: !bone || bone.toLowerCase() === 'none' ? null : bone,
    };
    const list = rareEfp.get(code);
    if (list) list.push(layer);
    else rareEfp.set(code, [layer]);
  }

  return { glowRows: parseGlowTable(itemtypenumber), glowType, optionEfp, rareEfp };
}

/**
 * The effect of each weapon kind, exactly as the original itemdata (optionefp) describes it:
 *   file   the .efp under /SRO/Particles/system
 *   bone   the item-skeleton socket the client hangs the effect on (ai_start is the grip,
 *          ai_end the tip, Bone01/Bone03 the item's own sockets)
 *   scales scale_pct per item degree (1..10), from the same rows
 * The a files are authored from the tip socket and the b files from the grip; both run along the
 * socket's +X axis. Two-handed weapons switch between them by degree, so those kinds carry a
 * per-degree list. The scale is the median of the rows for that kind and degree (the catalog
 * stores a per-item value, but the character data carries only the code).
 */
const EFP = {
  a: 'system_enchant_a_01.efp',
  b: 'system_enchant_b_01.efp',
  bow: 'system_enchantbow_a_01.efp',
  staff: 'system_enchantstaff_a_01.efp',
  harp: 'system_enchantharp_a_01.efp',
  shield: 'system_enchantshield_a_01.efp',
};

const WEAPON_EFFECT_FAMILIES = {
  ITEM_CH_BLADE: { file: EFP.b, bone: 'ai_start', scales: [130, 130, 130, 169, 169, 169, 175, 200, 210, 250] },
  ITEM_CH_BOW: { file: EFP.bow, bone: 'Bone01', scales: [100, 100, 110, 130, 150, 160, 170, 180, 175, 190] },
  ITEM_CH_SHIELD: { file: EFP.shield, bone: 'Bone01', scales: [90, 90, 100, 110, 120, 130, 140, 145, 143, 143] },
  ITEM_CH_SPEAR: { file: EFP.a, bone: 'ai_end', scales: [160, 160, 160, 160, 180, 160, 180, 230, 180, 230] },
  ITEM_CH_SWORD: { file: EFP.a, bone: 'ai_end', scales: [130, 130, 130, 130, 150, 150, 150, 165, 185, 175] },
  ITEM_CH_TBLADE: {
    files: [EFP.b, EFP.b, EFP.a, EFP.b, EFP.a, EFP.b, EFP.a, EFP.a, EFP.b, EFP.b],
    bones: ['ai_start', 'ai_start', 'ai_end', 'ai_start', 'ai_end', 'ai_start', 'ai_end', 'ai_end', 'ai_start', 'ai_start'],
    scales: [180, 200, 200, 215, 210, 225, 240, 247, 280, 310],
  },
  ITEM_EU_AXE: { file: EFP.bow, bone: 'Bone03', scales: [55, 55, 50, 60, 65, 70, 70, 90, 90, 95] },
  ITEM_EU_CROSSBOW: { file: EFP.bow, bone: 'ai_end', scales: [60, 60, 60, 70, 70, 80, 85, 95, 100, 105] },
  ITEM_EU_DAGGER: { file: EFP.a, bone: 'ai_end', scales: [70, 70, 80, 80, 80, 80, 85, 85, 85, 90] },
  ITEM_EU_DARKSTAFF: { file: EFP.staff, bone: 'Bone03', scales: [40, 40, 45, 55, 55, 65, 60, 65, 70, 75] },
  ITEM_EU_HARP: { file: EFP.harp, bone: 'Bone03', scales: [90, 90, 90, 100, 100, 100, 100, 100, 100, 100] },
  ITEM_EU_SHIELD: { file: EFP.shield, bone: 'Bone01', scales: [90, 90, 100, 100, 110, 130, 120, 120, 130, 120] },
  ITEM_EU_STAFF: { file: EFP.staff, bone: 'Bone03', scales: [40, 45, 45, 55, 60, 70, 70, 70, 75, 70] },
  ITEM_EU_SWORD: { file: EFP.a, bone: 'ai_end', scales: [120, 120, 125, 135, 150, 165, 165, 170, 170, 182] },
  ITEM_EU_TSTAFF: {
    files: [EFP.a, EFP.a, EFP.a, EFP.b, EFP.b, EFP.b, EFP.b, EFP.b, EFP.b, EFP.b],
    bones: ['ai_end', 'ai_end', 'ai_end', 'ai_start', 'ai_start', 'ai_start', 'ai_start', 'ai_start', 'ai_start', 'ai_start'],
    scales: [100, 110, 110, 160, 160, 160, 180, 190, 195, 200],
  },
  ITEM_EU_TSWORD: { file: EFP.b, bone: 'ai_start', scales: [180, 180, 200, 220, 220, 235, 235, 230, 235, 230] },
};

const DEFAULT_EFFECT = { file: EFP.b, bone: null, scale: 1 };

/**
 * Item code + plus level -> the layers to play.
 *   option  the +N effect from itemoptionefp (exact row when the tables are loaded, otherwise
 *           the kind/degree fallback), null below its min_plus
 *   rare    every itemrare row for the exact item code; these do not depend on the plus level
 */
function resolveWeaponEffect(code, level, tables) {
  if (!code) return { option: null, rare: [] };

  const exact = tables?.optionEfp?.get(code) ?? null;
  let option = null;
  if (exact) {
    if (level >= (exact.minPlus ?? WEAPON_EFFECT_MIN_PLUS)) option = exact;
  } else if (level >= WEAPON_EFFECT_MIN_PLUS) {
    const parts = code.split('_');
    const family = WEAPON_EFFECT_FAMILIES[parts.slice(0, 3).join('_')];
    if (!family) {
      option = DEFAULT_EFFECT;
    } else {
      const degree = Math.max(1, Math.min(10, Number(parts[3]) || 1));
      const at = (value) => (Array.isArray(value) ? value[degree - 1] : value);
      option = {
        file: at(family.file ?? family.files),
        bone: at(family.bone ?? family.bones),
        scale: family.scales[degree - 1] / 100,
      };
    }
  }

  return { option, rare: tables?.rareEfp?.get(code) ?? [] };
}

/** The item-skeleton bone with this name, case-insensitively. */
function findBone(skeleton, name) {
  const byName = skeleton?.boneByName;
  if (!byName) return null;
  if (byName.has(name)) return byName.get(name);
  const lower = name.toLowerCase();
  for (const [key, bone] of byName) {
    if (key.toLowerCase() === lower) return bone;
  }
  return null;
}

const EFFECT_GRID_MS = 50; // the client steps effects 20 times a second
const TWO_PI = Math.PI * 2;

// ------------------------------------------------------------------ 3 x 3 row-vector maths
// The client stores Direct3D row-vector matrices: v' = v * M. Every matrix here is 3 x 3.
const I3 = () => new Float32Array([1, 0, 0, 0, 1, 0, 0, 0, 1]);

function multiply3(a, b) {
  const out = new Float32Array(9);
  for (let i = 0; i < 3; i++) {
    for (let j = 0; j < 3; j++) {
      out[i * 3 + j] = a[i * 3] * b[j] + a[i * 3 + 1] * b[3 + j] + a[i * 3 + 2] * b[6 + j];
    }
  }
  return out;
}

function inverse3(m) {
  const c00 = m[4] * m[8] - m[5] * m[7];
  const c01 = m[5] * m[6] - m[3] * m[8];
  const c02 = m[3] * m[7] - m[4] * m[6];
  const det = m[0] * c00 + m[1] * c01 + m[2] * c02;
  if (Math.abs(det) < 1e-12) return I3();
  const k = 1 / det;
  return new Float32Array([
    c00 * k, (m[2] * m[7] - m[1] * m[8]) * k, (m[1] * m[5] - m[2] * m[4]) * k,
    c01 * k, (m[0] * m[8] - m[2] * m[6]) * k, (m[2] * m[3] - m[0] * m[5]) * k,
    c02 * k, (m[1] * m[6] - m[0] * m[7]) * k, (m[0] * m[4] - m[1] * m[3]) * k,
  ]);
}

const transform3 = (v, m) => [
  v[0] * m[0] + v[1] * m[3] + v[2] * m[6],
  v[0] * m[1] + v[1] * m[4] + v[2] * m[7],
  v[0] * m[2] + v[1] * m[5] + v[2] * m[8],
];
const add3 = (a, b) => [a[0] + b[0], a[1] + b[1], a[2] + b[2]];
const sub3 = (a, b) => [a[0] - b[0], a[1] - b[1], a[2] - b[2]];
const scale3 = (a, s) => [a[0] * s, a[1] * s, a[2] * s];
const pick = (list, at) => list[Math.min(at, list.length - 1)]; // a short list keeps its last value
const sameMatrix = (a, b) => {
  for (let i = 0; i < 9; i++) if (a[i] !== b[i]) return false;
  return true;
};

// ------------------------------------------------------------------ data preparation (once per file)
const truncWindow = (value, life) => {
  if (Number.isNaN(value)) return -1;
  return Math.max(-1, Math.min(Math.trunc(value), life));
};

/** The per-particle frame table of a node (Effect.cpp Compile, sub_CA9070 + sub_CA0F40). */
function compileTable(node) {
  const life = node.life | 0;
  node.table = Array.from({ length: Math.max(life, 0) }, () => []);
  node.program.forEach((command, commandIndex) => {
    const f = command.timeFlags;
    const start = (f & 1) ? truncWindow(life * Math.trunc(command.start / 100), life) : truncWindow(command.start, life);
    const step = ((f >> 1) & 1) ? (life * command.step) / 100 : command.step;
    let end;
    switch ((f >> 2) % 5) {
      case 0: end = truncWindow(command.end, life); break;
      case 1: end = truncWindow(life * Math.trunc(command.end / 100), life); break;
      case 2: end = truncWindow(start + Math.trunc(command.end), life); break;
      case 3: end = truncWindow(start - life * Math.trunc(command.end / -100), life); break;
      default:
        if (command.end < 1) return;
        end = truncWindow(start + Math.trunc(command.end * step), life);
    }
    end = Math.min(end, life - 1);
    if (start < 0 || start > end || step < 1e-6) return;
    let k = 0;
    for (let t = start; t <= end + 1e-4 && k < 0xffff; t += step, k++) {
      const frame = Math.floor(t);
      if (frame >= 0 && frame < node.table.length) node.table[frame].push([commandIndex, k]);
    }
  });
  node.children.forEach(compileTable);
}

// Command name -> how many variants its source byte may select (clamped like the client).
const COMMAND_VARIANTS = {
  SetRotationMat: 4, SetRVelocityMat: 1,
  SetRotation: 4, SetRVelocity: 1,
  SetRotationAxis: 4, SetRVelocityAxis: 1,
  SetBANRot: 4,
  SetPosition: 12, SetConePos: 12, SetBANPos: 12, SetSpherePos: 3,
  SetVelocity: 4, SetConeVel: 4, Force: 4, ConeForce: 4,
  Attraction: 2,
  TextureSlide: 1, SetGraphScale: 1, SetGraphRandomScale: 1, SetGraphDiffuse: 1,
  SetShapeRot: 1, SetShapeRotVel: 1,
};

// The simulation treats these families the same; only the stored payload differs.
const COMMAND_ALIAS = {
  SetRotationMat: 'SetRotation',
  SetRotationAxis: 'SetRotation',
  SetRVelocityMat: 'SetRVelocity',
  SetRVelocityAxis: 'SetRVelocity',
};

const matrixFrom4x4 = (m) => Float32Array.from([m[0], m[1], m[2], m[4], m[5], m[6], m[8], m[9], m[10]]);
const firstTexture = (resource) => {
  for (const mesh of resource?.meshes ?? []) {
    for (const texture of mesh.textures) {
      if (texture && texture.toLowerCase() !== 'none') return texture;
    }
  }
  return null;
};
const firstMesh = (resource) => {
  for (const mesh of resource?.meshes ?? []) {
    if (mesh.path && mesh.path.toLowerCase() !== 'none') return mesh.path;
  }
  return null;
};

/** One baked command of the per-frame program, in the shape the simulation reads. */
function convertCommand(command) {
  const variants = COMMAND_VARIANTS[command.name];
  if (!variants) return null;
  const op = {
    op: COMMAND_ALIAS[command.name] ?? command.name,
    variant: Math.min(command.flags, variants - 1),
    timeFlags: command.flag2,
    start: command.start,
    step: command.spacing,
    end: command.end,
  };
  const payload = command.payload;
  switch (command.name) {
    case 'SetPosition':
    case 'SetSpherePos':
    case 'SetVelocity':
    case 'Force':
      op.v = payload.value;
      break;
    case 'SetConePos':
    case 'SetConeVel':
    case 'ConeForce':
      op.v = payload.right; // converted (min, max, half-angle radians)
      break;
    case 'SetRotation':
    case 'SetRVelocity':
    case 'SetRotationAxis':
    case 'SetRVelocityAxis':
    case 'SetShapeRot':
    case 'SetShapeRotVel':
      op.m = matrixFrom4x4(payload.right);
      break;
    case 'SetRotationMat':
    case 'SetRVelocityMat':
      op.m = matrixFrom4x4(payload.value);
      break;
    case 'SetBANRot':
      op.mats = payload.value.map(matrixFrom4x4);
      break;
    case 'SetBANPos':
      op.vecs = payload.value;
      break;
    case 'Attraction':
      op.v = [payload.value];
      break;
    case 'TextureSlide':
      op.uvs = payload.value;
      break;
    case 'SetGraphScale':
      op.vecs = payload.value;
      break;
    case 'SetGraphDiffuse':
      // Pack the file's b, g, r, a bytes the way the renderer reads a vertex colour (AARRGGBB).
      op.argb = payload.value.map(([r, g, b, a]) => (((a << 24) | (r << 16) | (g << 8) | b) >>> 0));
      break;
    case 'SetGraphRandomScale':
      break;
    default:
      return null;
  }
  return op;
}

const lifeKindOf = (command) => {
  const name = command?.name ?? 'NormalTimeExtinct';
  if (name === 'NormalTimeLoop') return 'Loop';
  if (name === 'NeverExtinct') return 'Never';
  return 'Extinct';
};

const viewOf = (command) => {
  switch (command?.name) {
    case 'ViewBillboard': return 'Billboard';
    case 'ViewYBillboard': return 'YBillboard';
    case 'ViewVBillboard': return 'VBillboard';
    default: return 'None';
  }
};

const renderOf = (command) => {
  switch (command?.name) {
    case 'RenderPlate': return 'Plate';
    case 'RenderMesh': return 'Mesh';
    case 'RenderLinkPipe': return 'LinkPipe';
    case 'RenderLinkDPipe': return 'LinkDPipe';
    case 'RenderLinkObj': return 'LinkObj';
    default: return 'None';
  }
};

/**
 * parseEffect() -> the runtime model: `{ root, nodeCount, scale }`, its nodes numbered depth first
 * and their frame tables compiled. Call once per file, then reuse the model for every play.
 */
export function prepareEffect(parsed) {
  let nodeCount = 0;

  const build = (object) => {
    const node = {
      index: nodeCount++,
      name: object.name,
      life: object.totalFrames | 0,
      lifeKind: lifeKindOf(object.lifeCommand),
      emits: false,
      emit: null,
      copyRot: object.unknown[0] !== 0,
      keepPrevPos: object.unknown[1] !== 0,
      rotVel: object.unknown[5] !== 0,
      shapeRotVel: object.unknown[7] !== 0,
      linkTransform: object.unknown[2],
      linkRot: object.unknown[3],
      linkVel: object.unknown[4],
      linkPos: object.unknown[6],
      view: viewOf(object.viewCommand),
      render: renderOf(object.renderCommand),
      state: [
        object.resource.backFaceType === 2 ? 3 : object.resource.backFaceType,
        object.resource.srcBlend,
        object.resource.dstBlend,
        object.resource.srcTextureArg1,
        object.resource.srcTextureArg2,
        object.resource.srcTextureOp,
        object.resource.dstTextureArg1,
        object.resource.dstTextureArg2,
        object.resource.dstTextureOp,
      ],
      texture: firstTexture(object.resource),
      mesh: firstMesh(object.resource),
      scaleGraph: [],
      program: [],
      table: null,
      children: [],
    };

    const emitter = object.emitterProgram.find((command) => command?.name === 'StaticEmit');
    if (emitter) {
      node.emits = true;
      node.emit = {
        delay: emitter.payload.min,
        duration: emitter.payload.max,
        interval: emitter.payload.burstRate,
        maxAlive: emitter.payload.minParticles,
        perTick: emitter.payload.spawnRate,
      };
    }

    const scaleGraph = object.parameters.find((parameter) => parameter.kind === 'BlendScaleGraph')?.value;
    if (scaleGraph) node.scaleGraph = scaleGraph.points.map((point) => [point.time, ...point.value]);

    for (const command of object.renderProgram) {
      if (!command) continue;
      const op = convertCommand(command);
      if (op) node.program.push(op);
    }

    node.children = object.children.map(build);
    return node;
  };

  const root = build(parsed.root);
  compileTable(root);
  return { root, nodeCount, scale: parsed.scale > 0 ? parsed.scale : 1 };
}

const usesParent = (command) => {
  switch (command.op) {
    case 'SetRotation':
    case 'SetBANRot':
      return command.variant === 3;
    case 'SetPosition':
    case 'SetConePos':
    case 'SetBANPos':
      return command.variant % 3 === 2 || Math.floor(command.variant / 3) === 3;
    case 'SetSpherePos':
      return command.variant === 2;
    case 'SetVelocity':
    case 'SetConeVel':
    case 'Force':
    case 'ConeForce':
      return command.variant >= 3;
    default:
      return false;
  }
};

// ------------------------------------------------------------------ the running effect (CEFEffect)
const LINK_KEYS = ['linkTransform', 'linkRot', 'linkVel', 'linkPos'];

export class EfpEffect {
  constructor(data, seed = 1) {
    this.data = data;
    this.rng = seed || 1;
    this.elements = [];
    this.motions = [];
    this.free = [];
    this.emitters = [];
    this.freeEmitters = [];
    this.updaters = Array.from({ length: data.nodeCount }, () => ({
      elements: [], emitters: [], dead: [], ownerDied: false,
    }));
    this.live = [];
    this.scale = data.scale || 1;
    this.loop = false;
    this.moved = false;
    this.prevRot = I3();

    const element = this.newElement();
    element.alive = true;
    element.age = -1; // the first update is its age 0
    this.elements.push(element);
    this.motions.push(this.newMotion());
    this.emitters.push({ node: data.root, owner: 0, ownerGen: 0, acc: 0, live: 0, tail: -1, finished: false, ended: false });
    this.updaters[data.root.index].emitters.push(0);
  }

  newElement() {
    return {
      node: null, owner: -1, emitter: -1, prev: -1, next: -1,
      links: [-1, -1, -1, -1], linkGens: [0, 0, 0, 0],
      gen: 0, age: 0, alive: false, dying: false, rotated: false, diffused: false,
      pos: [0, 0, 0], prevPos: [0, 0, 0], vel: [0, 0, 0],
      scale: [1, 1, 1], rot: I3(), shapeRot: I3(),
      argb: 0xffffffff, uv: [0, 0, 1, 1],
    };
  }

  newMotion() {
    return { delta: I3(), rotVel: I3(), shapeRotVel: I3() };
  }

  rand01() {
    let r = this.rng;
    r ^= r << 13; r >>>= 0;
    r ^= r >>> 17;
    r ^= r << 5; r >>>= 0;
    this.rng = r;
    return (r & 0xffffff) / 0x1000000;
  }

  setMatrix(rot, worldPos) {
    const element = this.elements[0];
    if (!sameMatrix(element.rot, rot)) {
      element.rot = Float32Array.from(rot);
      element.rotated = true;
      this.moved = true;
    }
    const place = scale3(worldPos, this.scale > 0 ? 1 / this.scale : 1);
    const moved = place[0] !== element.pos[0] || place[1] !== element.pos[1] || place[2] !== element.pos[2];
    element.pos = place;
    if (element.age < 0) {
      element.prevPos = place.slice();
      this.prevRot = Float32Array.from(element.rot);
    }
    this.moved = this.moved || moved;
  }

  linked(index, of, link) {
    if (index < 0) return null;
    const target = this.elements[index];
    return target.alive && target.gen === this.elements[of].linkGens[link] ? target : null;
  }

  ownerUp(from, levels) {
    let at = from;
    for (let level = 0; level < levels && at >= 0; level++) at = this.elements[at].owner;
    return levels > 0 ? at : -1;
  }

  addEmitters(node, owner) {
    for (const child of node.children) {
      if (!child.emits) continue;
      const emitter = { node: child, owner, ownerGen: this.elements[owner].gen, acc: 0, live: 0, tail: -1, finished: false, ended: false };
      let slot;
      if (this.freeEmitters.length) {
        slot = this.freeEmitters.pop();
        this.emitters[slot] = emitter;
      } else {
        slot = this.emitters.length;
        this.emitters.push(emitter);
      }
      this.updaters[child.index].emitters.push(slot);
    }
  }

  spawn(node, emitterIndex) {
    let index;
    if (this.free.length) index = this.free.pop();
    else {
      index = this.elements.length;
      this.elements.push(this.newElement());
      this.motions.push(this.newMotion());
    }
    const emitter = this.emitters[emitterIndex];
    const ownerIndex = emitter.owner;
    const owner = this.elements[ownerIndex];
    const gen = this.elements[index].gen + 1;
    const element = this.newElement();
    element.gen = gen;
    element.node = node;
    element.owner = ownerIndex;
    element.emitter = emitterIndex;
    element.alive = true;
    element.prev = emitter.tail;
    if (emitter.tail >= 0) this.elements[emitter.tail].next = index;
    emitter.tail = index;
    this.elements[index] = element;
    this.live.push(index);
    const motion = this.newMotion();
    motion.delta = node.linkRot === -1 ? I3() : inverse3(this.motions[ownerIndex].delta);
    element.rot = node.linkRot === -1 ? I3() : multiply3(owner.rot, motion.delta);
    this.motions[index] = motion;
    element.pos = owner.pos.slice();
    element.prevPos = owner.pos.slice();
    element.vel = owner.vel.slice();
    LINK_KEYS.forEach((key, link) => {
      element.links[link] = this.ownerUp(index, node[key]);
      element.linkGens[link] = element.links[link] >= 0 ? this.elements[element.links[link]].gen : 0;
    });
    const target = this.linked(element.links[3], index, 3);
    if (target) {
      element.vel = sub3(element.vel, target.vel);
      element.pos = add3(element.pos, sub3(target.prevPos, target.pos));
    }
    emitter.live++;
    this.updaters[node.index].elements.push(index);
    this.addEmitters(node, index);
    return index;
  }

  kill(index) {
    const gone = this.elements[index];
    if (!gone.alive) return;
    const emitter = this.emitters[gone.emitter];
    emitter.acc -= 1;
    emitter.live--;
    if (gone.prev >= 0) this.elements[gone.prev].next = gone.next;
    if (gone.next >= 0) this.elements[gone.next].prev = gone.prev;
    if (emitter.tail === index) emitter.tail = gone.prev;
    gone.prev = gone.next = -1;
    for (const child of gone.node.children) this.updaters[child.index].ownerDied = true;
    gone.alive = false;
    this.free.push(index);
  }

  followLinks(element, of) {
    let target = this.linked(element.links[0], of, 0);
    if (target && target.rotated) {
      element.pos = add3(transform3(sub3(element.pos, target.prevPos), this.motions[element.links[0]].delta), target.prevPos);
    }
    target = this.linked(element.links[1], of, 1);
    if (target && target.rotated) {
      element.rot = multiply3(element.rot, this.motions[element.links[1]].delta);
      element.rotated = true;
    }
    target = this.linked(element.links[2], of, 2);
    if (target && target.rotated) element.vel = transform3(element.vel, this.motions[element.links[2]].delta);
  }

  move(node, element, motion, of) {
    if (node.copyRot) motion.delta = element.rot;
    if (node.keepPrevPos) element.prevPos = element.pos.slice();
    element.rotated = false;
    element.diffused = false;
    this.followLinks(element, of);
    if (node.rotVel) {
      element.rot = multiply3(element.rot, motion.rotVel);
      element.rotated = true;
    }
    const target = this.linked(element.links[3], of, 3);
    if (target) element.pos = add3(element.pos, sub3(target.pos, target.prevPos));
    element.pos = add3(element.pos, element.vel);
    if (node.shapeRotVel) element.shapeRot = multiply3(motion.shapeRotVel, element.shapeRot);
  }

  updateNode(node, step) {
    const updater = this.updaters[node.index];
    if (updater.dead.length) {
      for (const index of updater.dead) this.kill(index);
      updater.dead = [];
      const alive = (index) => this.elements[index].alive;
      this.live = this.live.filter(alive);
      updater.elements = updater.elements.filter(alive);
    }

    // 1. StaticEmit
    const ownerDied = updater.ownerDied;
    updater.ownerDied = false;
    const keptEmitters = [];
    for (const emitterIndex of updater.emitters) {
      const emitter = this.emitters[emitterIndex];
      if (ownerDied) {
        const owner = this.elements[emitter.owner];
        emitter.ended = emitter.ended || !owner.alive || owner.gen !== emitter.ownerGen;
      }
      if (emitter.ended) {
        if (emitter.live === 0) {
          this.freeEmitters.push(emitterIndex);
          continue;
        }
        keptEmitters.push(emitterIndex);
        continue;
      }
      const emit = node.emit || { delay: 0, duration: 0, interval: 0, maxAlive: 0, perTick: 0 };
      const time = this.elements[emitter.owner].age - emit.delay;
      emitter.finished = time >= emit.duration;
      if (time < emit.duration && emit.interval > 0 && time >= 0 && time % emit.interval === 0) {
        const before = emitter.acc;
        const after = Math.min(before + emit.perTick, emit.maxAlive);
        emitter.acc = after;
        for (let n = Math.trunc(after) - Math.trunc(before); n > 0; n--) this.spawn(node, emitterIndex);
      }
      keptEmitters.push(emitterIndex);
    }
    updater.emitters = keptEmitters;

    // 2. every particle: motion, its age's program, and how far it turned
    for (const index of updater.elements) {
      const element = this.elements[index];
      const motion = this.motions[index];
      this.move(node, element, motion, index);
      if (element.age >= 0 && element.age < node.table.length) {
        for (const [commandIndex, k] of node.table[element.age]) this.run(element, motion, node.program[commandIndex], k);
      }
      if (node.copyRot) motion.delta = multiply3(inverse3(motion.delta), element.rot);
    }

    // 3. what they emitted
    for (const child of node.children) this.updateNode(child, step);

    // 4. age and end
    const life = node.life | 0;
    for (const index of this.updaters[node.index].elements) {
      const element = this.elements[index];
      if (element.dying) continue;
      let dies = false;
      if (node.lifeKind === 'Extinct') {
        element.age += step;
        dies = element.age >= life;
        if (dies) element.age = life - 1;
      } else if (node.lifeKind === 'Loop') {
        element.age = life > 0 ? (element.age + step) % life : 0;
      } else {
        element.age = element.age < 1 ? Math.min(element.age + step, 1) : element.age;
        dies = life === 0;
      }
      if (dies) {
        element.dying = true;
        this.updaters[node.index].dead.push(index);
      }
    }
  }

  linkPass(node) {
    for (const index of this.updaters[node.index].elements) {
      const element = this.elements[index];
      const motion = this.motions[index];
      if (node.copyRot) motion.delta = element.rot;
      if (node.keepPrevPos) element.prevPos = element.pos.slice();
      element.rotated = false;
      this.followLinks(element, index);
      const target = this.linked(element.links[3], index, 3);
      if (target) element.pos = add3(element.pos, sub3(target.pos, target.prevPos));
      if (node.copyRot) motion.delta = multiply3(inverse3(motion.delta), element.rot);
    }
    for (const child of node.children) this.linkPass(child);
  }

  /** step = the 50 ms grid lines crossed. false = the effect has ended. */
  update(step) {
    const element = this.elements[0];
    this.motions[0].delta = multiply3(inverse3(this.prevRot), element.rot);
    const top = this.updaters[this.data.root.index];
    if (step <= 0) {
      if (this.moved && element.age >= 0) this.linkPass(this.data.root);
    } else {
      element.age++;
      this.updateNode(this.data.root, step);
      if (this.loop) {
        for (const index of top.dead) {
          this.elements[index].dying = false;
          this.elements[index].age = 0;
        }
        top.dead = [];
      }
    }
    this.prevRot = Float32Array.from(element.rot);
    element.prevPos = element.pos.slice();
    element.rotated = false;
    this.moved = false;
    if (step <= 0) return true;
    return top.emitters.some((index) => !this.emitters[index].finished) || top.elements.length > 0;
  }

  run(element, motion, command, runIndex) {
    const owner = this.elements[element.owner];
    const parent = element.prev >= 0 ? this.elements[element.prev] : null;
    if (!parent && usesParent(command)) return;

    const framed = (v, frame) => {
      if (frame === 1) return transform3(v, element.rot);
      if (frame === 2) return transform3(v, owner.rot);
      if (frame === 3) return parent ? transform3(v, parent.rot) : v;
      return v;
    };

    const cone = (mma) => {
      const length = mma[0] + this.rand01() * (mma[1] - mma[0]);
      const tilt = this.rand01() * mma[2];
      const turn = this.rand01() * TWO_PI;
      const x = -Math.sin(tilt) * length;
      return [x * Math.cos(turn), Math.cos(tilt) * length, x * Math.sin(turn)];
    };

    switch (command.op) {
      case 'SetRotation':
        switch (command.variant) {
          case 0: element.rot = Float32Array.from(command.m); element.rotated = true; break;
          case 1: element.rot = multiply3(command.m, element.rot); element.rotated = true; break;
          case 2: element.rot = multiply3(command.m, owner.rot); element.rotated = true; break;
          case 3: if (parent) { element.rot = multiply3(command.m, parent.rot); element.rotated = true; } break;
          default: motion.rotVel = command.m;
        }
        break;
      case 'SetRVelocity':
        motion.rotVel = command.m;
        break;
      case 'SetBANRot':
        if (command.mats && command.mats.length) {
          const key = pick(command.mats, runIndex);
          element.rot = command.variant === 0 ? key : command.variant === 1 ? multiply3(element.rot, key)
            : command.variant === 2 ? multiply3(key, owner.rot) : parent ? multiply3(key, parent.rot) : element.rot;
          element.rotated = true;
        }
        break;
      case 'SetPosition':
      case 'SetConePos':
      case 'SetBANPos': {
        if (command.op === 'SetBANPos' && !(command.vecs && command.vecs.length)) break;
        const v = command.op === 'SetPosition' ? command.v : command.op === 'SetConePos' ? cone(command.v) : pick(command.vecs, runIndex);
        const base = command.variant % 3;
        const frame = Math.floor(command.variant / 3);
        const from = base === 0 ? element.pos : base === 1 ? owner.pos : parent ? parent.pos : owner.pos;
        element.pos = add3(from, framed(v, frame));
        break;
      }
      case 'SetSpherePos': {
        let u;
        do {
          u = [this.rand01() * 2 - 1, this.rand01() * 2 - 1, this.rand01() * 2 - 1];
        } while (u[0] * u[0] + u[1] * u[1] + u[2] * u[2] > 1);
        const offset = [u[0] * command.v[0], u[1] * command.v[1], u[2] * command.v[2]];
        element.pos = add3(command.variant === 0 ? element.pos : command.variant === 1 ? owner.pos : parent ? parent.pos : owner.pos, offset);
        break;
      }
      case 'SetVelocity':
      case 'SetConeVel':
      case 'Force':
      case 'ConeForce': {
        const isCone = command.op === 'SetConeVel' || command.op === 'ConeForce';
        let v = framed(isCone ? cone(command.v) : command.v, Math.min(command.variant, 3));
        if (command.op === 'ConeForce' && command.variant === 0) v = add3(v, framed(cone(command.v), 1));
        element.vel = command.op === 'Force' || command.op === 'ConeForce' ? add3(element.vel, v) : v;
        break;
      }
      case 'Attraction': {
        if (command.variant && !parent) break;
        const away = sub3(element.pos, command.variant ? parent.pos : owner.pos);
        const length = Math.hypot(away[0], away[1], away[2]);
        if (length > 1e-5) element.vel = add3(element.vel, scale3(away, command.v[0] / length));
        break;
      }
      case 'TextureSlide':
        if (command.uvs && command.uvs.length) element.uv = pick(command.uvs, runIndex).slice();
        break;
      case 'SetGraphScale':
        if (command.vecs && command.vecs.length) element.scale = pick(command.vecs, runIndex).slice();
        break;
      case 'SetGraphRandomScale': {
        const graph = element.node.scaleGraph;
        if (!graph || !graph.length) break;
        const t = this.rand01();
        let at = 0;
        while (at + 1 < graph.length && graph[at + 1][0] <= t) at++;
        element.scale = [graph[at][1], graph[at][2], graph[at][3]];
        if (at + 1 < graph.length && graph[at + 1][0] > graph[at][0]) {
          const part = Math.max(0, Math.min(1, (t - graph[at][0]) / (graph[at + 1][0] - graph[at][0])));
          for (let axis = 0; axis < 3; axis++) {
            element.scale[axis] += (graph[at + 1][axis + 1] - graph[at][axis + 1]) * part;
          }
        }
        break;
      }
      case 'SetGraphDiffuse':
        element.diffused = true;
        if (command.argb && command.argb.length) element.argb = pick(command.argb, runIndex) >>> 0;
        break;
      case 'SetShapeRot':
        element.shapeRot = Float32Array.from(command.m);
        break;
      case 'SetShapeRotVel':
        motion.shapeRotVel = command.m;
        break;
      default:
        break;
    }
  }
}

// =====================================================================================
// 4. .efp renderer (plates, billboards and linked ribbons)
// =====================================================================================

// D3DBLEND -> three.js factors
const BLEND_FACTORS = {
  1: THREE.ZeroFactor,
  2: THREE.OneFactor,
  3: THREE.SrcColorFactor,
  4: THREE.OneMinusSrcColorFactor,
  5: THREE.SrcAlphaFactor,
  6: THREE.OneMinusSrcAlphaFactor,
  7: THREE.DstAlphaFactor,
  8: THREE.OneMinusDstAlphaFactor,
  9: THREE.DstColorFactor,
  10: THREE.OneMinusDstColorFactor,
};

const EFFECT_VERTEX_SHADER = `
attribute vec4 vcolor;
varying vec4 vColor;
varying vec2 vUv;
void main() {
    vColor = vcolor;
    vUv = uv;
    gl_Position = projectionMatrix * modelViewMatrix * vec4(position, 1.0);
}`;

// D3D9 texture stage 0: ARG 2 = the texel, else the vertex colour; ops 1 disable .. 10 subtract.
const EFFECT_FRAGMENT_SHADER = `
uniform sampler2D map;
uniform vec3 colorStage;
uniform vec3 alphaStage;
varying vec4 vColor;
varying vec2 vUv;
vec4 stageOp(vec3 st, vec4 texel, vec4 vtx) {
    vec4 a1 = st.y == 2.0 ? texel : vtx;
    vec4 a2 = st.z == 2.0 ? texel : vtx;
    int op = int(st.x);
    vec4 o = a1 * a2;
    if (op == 1) o = vtx;
    else if (op == 2) o = a1;
    else if (op == 3) o = a2;
    else if (op == 5) o = a1 * a2 * 2.0;
    else if (op == 6) o = a1 * a2 * 4.0;
    else if (op == 7) o = a1 + a2;
    else if (op == 8) o = a1 + a2 - 0.5;
    else if (op == 9) o = (a1 + a2 - 0.5) * 2.0;
    else if (op == 10) o = a1 - a2;
    return clamp(o, 0.0, 1.0);
}
void main() {
    vec4 t = texture2D(map, vUv);
    gl_FragColor = vec4(stageOp(colorStage, t, vColor).rgb, stageOp(alphaStage, t, vColor).a);
}`;

const PLATE_CORNERS = [[-0.5, 0.5], [0.5, 0.5], [0.5, -0.5], [-0.5, -0.5]];
const PLATE_UVS = [[0, 0], [1, 0], [1, 1], [0, 1]];
const WHITE_TEXTURE = new THREE.DataTexture(new Uint8Array([255, 255, 255, 255]), 1, 1);
WHITE_TEXTURE.needsUpdate = true;

/** Grow-only vertex buffers of one node, rebuilt every frame. */
class NodeBatch {
  constructor(material) {
    this.geometry = new THREE.BufferGeometry();
    this.mesh = new THREE.Mesh(this.geometry, material);
    this.mesh.frustumCulled = false;
    this.capacity = 0;
    this.reserve(256);
  }

  reserve(vertices) {
    if (vertices <= this.capacity) return;
    let capacity = Math.max(256, this.capacity);
    while (capacity < vertices) capacity *= 2;
    this.capacity = capacity;
    this.pos = new Float32Array(capacity * 3);
    this.uv = new Float32Array(capacity * 2);
    this.col = new Uint8Array(capacity * 4);
    this.geometry.setAttribute('position', new THREE.BufferAttribute(this.pos, 3).setUsage(THREE.DynamicDrawUsage));
    this.geometry.setAttribute('uv', new THREE.BufferAttribute(this.uv, 2).setUsage(THREE.DynamicDrawUsage));
    this.geometry.setAttribute('vcolor', new THREE.BufferAttribute(this.col, 4, true).setUsage(THREE.DynamicDrawUsage));
  }

  begin() {
    this.count = 0;
  }

  /** One triangle corner: p in game space (already scaled), uv, AARRGGBB. */
  vertex(p, u, v, argb) {
    if (this.count >= this.capacity) {
      const old = { pos: this.pos, uv: this.uv, col: this.col, n: this.count };
      this.reserve(this.count + 1);
      this.pos.set(old.pos.subarray(0, old.n * 3));
      this.uv.set(old.uv.subarray(0, old.n * 2));
      this.col.set(old.col.subarray(0, old.n * 4));
    }
    const i = this.count++;
    this.pos[i * 3] = p[0];
    this.pos[i * 3 + 1] = p[1];
    this.pos[i * 3 + 2] = -p[2]; // game space -> three.js space
    this.uv[i * 2] = u;
    this.uv[i * 2 + 1] = v;
    this.col[i * 4] = (argb >>> 16) & 255;
    this.col[i * 4 + 1] = (argb >>> 8) & 255;
    this.col[i * 4 + 2] = argb & 255;
    this.col[i * 4 + 3] = argb >>> 24;
  }

  end() {
    for (const name of ['position', 'uv', 'vcolor']) this.geometry.attributes[name].needsUpdate = true;
    this.geometry.setDrawRange(0, this.count);
    this.mesh.visible = this.count > 0;
  }
}

/** Draws one effect with three.js. Game space -> three.js space = mirror on Z. */
export class EfpView {
  /**
   * @param effect EfpEffect
   * @param assets { texture(path) -> THREE.Texture | null, mesh(path) -> {pos, uv, idx} | null }
   * @param baseUrl prefix handed to the asset callbacks ('' when they take the file's own paths)
   * @param renderOrderBase first batch render order; stack layers by adding 1000 per layer
   */
  constructor(effect, assets, baseUrl = '', renderOrderBase = 10) {
    this.effect = effect;
    this.group = new THREE.Group();
    this.group.name = 'weapon-effect';
    this.batches = new Map();
    this.meshes = new Map();
    const nodes = [];
    const walk = (node) => { nodes.push(node); node.children.forEach(walk); };
    walk(effect.data.root);
    for (const node of nodes) {
      if (node.render === 'None') continue;
      if (node.render === 'Mesh') {
        const mesh = node.mesh && assets.mesh ? assets.mesh(baseUrl + node.mesh) : null;
        if (!mesh) continue;
        this.meshes.set(node.index, mesh);
      }
      const texture = node.texture
        ? (assets.texture ? assets.texture(baseUrl + node.texture) : null)
        : WHITE_TEXTURE;
      if (!texture) continue;
      const state = node.state;
      const material = new THREE.ShaderMaterial({
        uniforms: {
          map: { value: texture },
          colorStage: { value: new THREE.Vector3(state[5], state[3], state[4]) },
          alphaStage: { value: new THREE.Vector3(state[8], state[6], state[7]) },
        },
        vertexShader: EFFECT_VERTEX_SHADER,
        fragmentShader: EFFECT_FRAGMENT_SHADER,
        transparent: true,
        blending: THREE.CustomBlending,
        blendEquation: THREE.AddEquation,
        blendSrc: BLEND_FACTORS[state[1]] ?? THREE.SrcAlphaFactor,
        blendDst: BLEND_FACTORS[state[2]] ?? THREE.OneMinusSrcAlphaFactor,
        depthTest: true,
        depthWrite: node.render === 'Mesh', // only mesh groups write depth
        // mirrored to three.js space, the game's clockwise front faces become three's front faces
        side: state[0] === 1 || node.render !== 'Mesh' ? THREE.DoubleSide : THREE.FrontSide,
      });
      const batch = new NodeBatch(material);
      batch.mesh.renderOrder = renderOrderBase + node.index;
      this.batches.set(node.index, batch);
      this.group.add(batch.mesh);
    }
  }

  dispose() {
    for (const batch of this.batches.values()) {
      batch.geometry.dispose();
      batch.mesh.material.dispose();
    }
    this.group.removeFromParent();
  }

  /** camera: three.js camera (its right/up/forward are turned into game space for billboards) */
  draw(camera) {
    if (!camera) return;
    const forwardVector = new THREE.Vector3();
    camera.getWorldDirection(forwardVector);
    const forward = [forwardVector.x, forwardVector.y, -forwardVector.z];
    let right = [forward[2], 0, -forward[0]]; // up (0,1,0) x forward
    const rightLength = Math.hypot(right[0], right[2]);
    right = rightLength > 0 ? [right[0] / rightLength, 0, right[2] / rightLength] : [1, 0, 0];
    const up = [
      forward[1] * right[2] - forward[2] * right[1],
      forward[2] * right[0] - forward[0] * right[2],
      forward[0] * right[1] - forward[1] * right[0],
    ];
    this.cam = { right, up, forward, camera };

    for (const batch of this.batches.values()) batch.begin();
    const S = this.effect.scale;
    const elements = this.effect.elements;
    for (const index of this.effect.live) {
      const element = elements[index];
      if (!element.alive || !element.node) continue;
      const node = element.node;
      const batch = this.batches.get(node.index);
      if (!batch) continue;
      if (node.render === 'Plate') this.plate(batch, element, node, S);
      else if (node.render === 'Mesh') this.meshPart(batch, element, node, S);
      else if (element.prev < 0) this.linked(batch, element, node, S); // the oldest particle draws the ribbon
    }
    for (const batch of this.batches.values()) batch.end();
  }

  frameOf(element, node) {
    let view = element.rot;
    let shapeOnly = false;
    const { right, up, forward } = this.cam;
    if (node.view === 'Billboard' || node.view === 'YBillboard') {
      const u = node.view === 'YBillboard' ? [0, 1, 0] : up;
      view = [right[0], right[1], right[2], u[0], u[1], u[2], forward[0], forward[1], forward[2]];
    } else if (node.view === 'VBillboard') {
      const length = Math.hypot(element.vel[0], element.vel[1], element.vel[2]);
      const y = length > 0 ? scale3(element.vel, 1 / length) : [0, 1, 0];
      const level = Math.hypot(y[0], y[2]);
      shapeOnly = length <= 0 || level <= 0;
      if (!shapeOnly) {
        const z = [-y[2] / level, 0, y[0] / level];
        view = [
          y[1] * z[2] - y[2] * z[1], y[2] * z[0] - y[0] * z[2], y[0] * z[1] - y[1] * z[0],
          y[0], y[1], y[2],
          z[0], z[1], z[2],
        ];
      }
    }
    return shapeOnly ? element.shapeRot : multiply3(element.shapeRot, view);
  }

  plate(batch, element, node, S) {
    const matrix = this.frameOf(element, node);
    const ax = element.scale[0] * S;
    const ay = element.scale[1] * S;
    const X = [matrix[0] * ax, matrix[1] * ax, matrix[2] * ax];
    const Y = [matrix[3] * ay, matrix[4] * ay, matrix[5] * ay];
    const P = scale3(element.pos, S);
    const corner = (k) => [
      P[0] + PLATE_CORNERS[k][0] * X[0] + PLATE_CORNERS[k][1] * Y[0],
      P[1] + PLATE_CORNERS[k][0] * X[1] + PLATE_CORNERS[k][1] * Y[1],
      P[2] + PLATE_CORNERS[k][0] * X[2] + PLATE_CORNERS[k][1] * Y[2],
    ];
    const uvAt = (k) => [element.uv[0] + PLATE_UVS[k][0] * element.uv[2], element.uv[1] + PLATE_UVS[k][1] * element.uv[3]];
    for (const k of [0, 1, 2, 0, 2, 3]) {
      const uv = uvAt(k);
      batch.vertex(corner(k), uv[0], uv[1], element.argb);
    }
  }

  meshPart(batch, element, node, S) {
    const mesh = this.meshes.get(node.index);
    if (!mesh) return;
    const matrix = this.frameOf(element, node);
    const sx = element.scale[0] * S;
    const sy = element.scale[1] * S;
    const sz = element.scale[2] * S;
    const P = scale3(element.pos, S);
    const { pos, uv, idx } = mesh;
    for (let t = 0; t < idx.length; t++) {
      const v = idx[t];
      const x = pos[v * 3] * sx;
      const y = pos[v * 3 + 1] * sy;
      const z = pos[v * 3 + 2] * sz;
      batch.vertex([
        P[0] + x * matrix[0] + y * matrix[3] + z * matrix[6],
        P[1] + x * matrix[1] + y * matrix[4] + z * matrix[7],
        P[2] + x * matrix[2] + y * matrix[5] + z * matrix[8],
      ], element.uv[0] + uv[v * 2] * element.uv[2], element.uv[1] + uv[v * 2 + 1] * element.uv[3], element.argb);
    }
  }

  /** Ribbons along an emitter's particles, oldest first (AddLinked / AddFacingStrip). */
  linked(batch, head, node, S) {
    const elements = this.effect.elements;
    const object = node.render === 'LinkObj';
    const control = [];
    const edgeA = [];
    const edgeB = [];
    for (let element = head; element; element = element.next >= 0 ? elements[element.next] : null) {
      const last = control[control.length - 1];
      const same = last
        && Math.abs(element.pos[0] - last.pos[0]) <= 1e-6
        && Math.abs(element.pos[1] - last.pos[1]) <= 1e-6
        && Math.abs(element.pos[2] - last.pos[2]) <= 1e-6;
      if (same && !object) continue;
      if (same) {
        control.pop();
        edgeA.pop();
        edgeB.pop();
      }
      control.push({ pos: element.pos, argb: element.argb, width: element.scale[0] });
      if (object) {
        const width = element.scale[0];
        const y = [element.rot[3], element.rot[4], element.rot[5]];
        edgeA.push(add3(element.pos, scale3(y, width)));
        edgeB.push(sub3(element.pos, scale3(y, width)));
      }
    }
    const n = control.length;
    if (n < 2) return;
    if (node.render === 'LinkDPipe') {
      this.facingStrip(batch, control, S);
      return;
    }
    const SAMPLES = 3;
    const ctl = (i) => Math.max(0, Math.min(i - 1, n - 1));
    const weights = (t) => [(1 - t) ** 3 / 6, (3 * t ** 3 - 6 * t ** 2 + 4) / 6, (-3 * t ** 3 + 3 * t ** 2 + 3 * t + 1) / 6, t ** 3 / 6];
    const spline = (points, w, span) => {
      const out = [0, 0, 0];
      for (let k = 0; k < 4; k++) {
        const p = points[ctl(span + k)];
        out[0] += p[0] * w[k];
        out[1] += p[1] * w[k];
        out[2] += p[2] * w[k];
      }
      return out;
    };
    const mix = (a, b, t) => {
      let out = 0;
      for (let s = 0; s < 32; s += 8) {
        out |= ((Math.trunc((1 - t) * ((a >>> s) & 255) + t * ((b >>> s) & 255)) & 255) << s);
      }
      return out >>> 0;
    };
    if (!object) {
      const points = control.map((entry) => entry.pos);
      const path = [];
      for (let span = 0; span + 1 < n; span++) {
        for (let s = 0; s < SAMPLES; s++) {
          const t = s / SAMPLES;
          path.push({
            pos: spline(points, weights(t), span),
            argb: mix(control[span].argb, control[span + 1].argb, t),
            width: control[span].width + (s * (control[span + 1].width - control[span].width)) / SAMPLES,
          });
        }
      }
      path.push(control[n - 1]);
      this.facingStrip(batch, path, S);
      return;
    }
    if (n < 3) return;
    const pairs = SAMPLES * (n - 2) + 1;
    const verts = [];
    for (let pair = 0; pair < pairs; pair++) {
      const last = pair + 1 === pairs;
      const span = last ? n - 2 : Math.floor(pair / SAMPLES);
      const t = last ? 0 : (pair % SAMPLES) / SAMPLES;
      let a;
      let b;
      let argb;
      if (last) {
        a = edgeA[n - 2];
        b = edgeB[n - 2];
        argb = control[n - 2].argb;
      } else {
        const w = weights(t);
        a = spline(edgeA, w, span);
        b = spline(edgeB, w, span);
        argb = mix(control[span].argb, control[span + 1].argb, t);
      }
      const u = 1 - pair / (pairs - 1);
      verts.push([scale3(a, S), u, 0, argb], [scale3(b, S), u, 1, argb]);
    }
    this.strip(batch, verts);
  }

  facingStrip(batch, path, S) {
    const n = path.length;
    if (n < 2) return;
    const { right, up, camera } = this.cam;
    const screen = path.map((p) => {
      const v = new THREE.Vector3(p.pos[0] * S, p.pos[1] * S, -p.pos[2] * S).project(camera);
      return [v.x, v.y];
    });
    const verts = [];
    for (let k = 0; k < n; k++) {
      const a = screen[k === 0 ? 0 : k - 1];
      const b = screen[k + 1 === n ? n - 1 : k + 1];
      const along = [a[0] - b[0], a[1] - b[1]];
      let side = [
        right[0] * along[1] - up[0] * along[0],
        right[1] * along[1] - up[1] * along[0],
        right[2] * along[1] - up[2] * along[0],
      ];
      const length = Math.hypot(side[0], side[1], side[2]);
      side = length > 0 && Number.isFinite(length) ? scale3(side, path[k].width / length) : [0, 0, 0];
      const u = k / (n - 1);
      verts.push(
        [scale3(add3(path[k].pos, side), S), u, 0, path[k].argb],
        [scale3(sub3(path[k].pos, side), S), u, 1, path[k].argb],
      );
    }
    this.strip(batch, verts);
  }

  /** A triangle strip as a list, every second triangle turned so all wind the same way. */
  strip(batch, verts) {
    for (let i = 0; i + 2 < verts.length; i++) {
      const order = (i & 1) ? [i + 1, i, i + 2] : [i, i + 1, i + 2];
      for (const k of order) batch.vertex(verts[k][0], verts[k][1], verts[k][2], verts[k][3]);
    }
  }
}

/** Steps effects on the game's 50 ms grid. */
export class EffectClock {
  constructor() {
    this.ms = 0;
  }

  /** -> how many grid lines the frame crossed */
  advance(dtMs) {
    const before = Math.floor(this.ms / EFFECT_GRID_MS);
    this.ms += dtMs;
    return Math.min(Math.floor(this.ms / EFFECT_GRID_MS) - before, 10); // a long pause does not replay seconds
  }
}

// =====================================================================================
// 5. createPaletteEffects()
// =====================================================================================

/** D3DX MatrixRotationYawPitchRoll-style Euler matrix (radians, row-major D3D order). */
function eulerRotation(angles) {
  const [x, y, z] = angles;
  const cx = Math.cos(x);
  const sx = Math.sin(x);
  const cy = Math.cos(y);
  const sy = Math.sin(y);
  const cz = Math.cos(z);
  const sz = Math.sin(z);
  return new Float32Array([
    cz * cy, -cy * sz, -sy,
    sz * cx - sy * sx * cz, sy * sx * sz + cz * cx, -sx * cy,
    sy * cx * cz + sz * sx, sx * cz - sz * sy * cx, cy * cx,
  ]);
}

/**
 * The model palette's always-active ambient particle keyframes (BSR `parseBsr().effects`).
 *
 * effects      keyframes [{ id, effect, bone, offset, rotation, attached }]
 * options
 *   mesh                 the item mesh (its topmost parent hosts the effect groups)
 *   itemSkeleton         the item's own skeleton ({ boneByName } from createSkeleton)
 *   itemSkeletonMounted  true when the item skeleton is attached in the scene (worn item);
 *                        false for held items, where it is only the bind frame
 *   contextObject        matrix source for direct keyframes (id != 0); defaults to mesh
 *   visible()            false hides the effect and pauses its clock (outfit switching)
 *   particles            false turns every layer off
 *   scale                context scale (1 for character equipment)
 *   loadParticleFile(path)      -> Promise<ArrayBuffer | null>
 *   loadParticleTexture(path)   -> Promise<THREE.Texture | null>
 *   loadParticleMesh(path)      -> { pos, uv, idx } | null (optional; RenderMesh nodes)
 *   onWarning(message)
 * Returns null when no layer could be created, otherwise
 * { row: null, particleFile, particleFiles, particleCount, update(seconds, camera), dispose() }.
 * Each keyframe hangs on its item-skeleton socket (Bone04/Bone07, Bone_center, ...) and follows
 * the socket every frame; a missing socket is skipped rather than relocated.
 */
export async function createPaletteEffects(effects, {
  mesh = null,
  itemSkeleton = null,
  itemSkeletonMounted = false,
  contextObject = null,
  visible = null,
  particles = true,
  scale = 1,
  loadParticleFile = null,
  loadParticleTexture = null,
  loadParticleMesh = null,
  onWarning = () => {},
} = {}) {
  const keyframes = (effects ?? []).filter((keyframe) => keyframe?.effect);
  if (!particles || keyframes.length === 0 || !mesh || !loadParticleFile || !loadParticleTexture) return null;

  const parts = [];
  const particleFiles = [];
  const textures = new Map();
  const models = new Map();
  const contextScale = scale > 0 ? scale : 1;

  const textureFor = async (path) => {
    if (!textures.has(path)) {
      let texture = null;
      try {
        texture = await loadParticleTexture(path);
      } catch (error) {
        onWarning(`Effect texture ${path} failed to load: ${error.message}`);
      }
      if (texture) {
        // the client samples effect textures in gamma space (no sRGB decode)
        texture.colorSpace = THREE.NoColorSpace;
        texture.needsUpdate = true;
      } else {
        onWarning(`Effect texture ${path} is not available, its plates are skipped`);
      }
      textures.set(path, texture);
    }
    return textures.get(path);
  };

  const modelFor = async (file) => {
    if (!models.has(file)) {
      let model = null;
      try {
        const buffer = await loadParticleFile(file);
        if (buffer) model = prepareEffect(parseEffect(buffer));
        else onWarning(`Effect file ${file} is not available`);
      } catch (error) {
        onWarning(`Effect file ${file} could not be read: ${error.message}`);
      }
      if (model) model.scale = (model.scale > 0 ? model.scale : 1) * contextScale;
      models.set(file, model);
    }
    return models.get(file);
  };

  let host = mesh;
  while (host.parent) host = host.parent;

  for (const [index, keyframe] of keyframes.entries()) {
    const model = await modelFor(keyframe.effect);
    if (!model) continue;

    let matrixObject = null;
    let anchor = null;
    let directOffset = null;
    if (keyframe.attached) {
      const socket = findBone(itemSkeleton, keyframe.bone);
      if (!socket) {
        onWarning(`Effect socket ${keyframe.bone} is not in the item skeleton, ${keyframe.effect} is skipped`);
        continue;
      }
      if (itemSkeletonMounted) {
        matrixObject = socket;
      } else {
        // Held item: the item skeleton is not in the scene graph, only its bind pose is.
        // An anchor under the mesh carries the socket's bind transform and follows the hand.
        anchor = new THREE.Group();
        anchor.name = 'item-effect-anchor';
        socket.updateWorldMatrix(true, false);
        socket.matrixWorld.decompose(anchor.position, anchor.quaternion, new THREE.Vector3());
        mesh.add(anchor);
        matrixObject = anchor;
      }
    } else {
      matrixObject = contextObject ?? mesh;
      directOffset = keyframe.offset ?? [0, 0, 0];
    }

    const paths = new Set();
    const walk = (node) => {
      if (node.texture) paths.add(node.texture);
      node.children.forEach(walk);
    };
    walk(model.root);
    for (const path of paths) await textureFor(path);

    const makeEffect = () => {
      const effect = new EfpEffect(model, ((Math.random() * 0xffffffff) >>> 0) || 1);
      effect.loop = true;
      return effect;
    };

    let effect = makeEffect();
    const view = new EfpView(effect, {
      texture: (path) => textures.get(path) ?? null,
      mesh: (path) => (loadParticleMesh ? loadParticleMesh(path) : null),
    }, '', 10 + index * 1000);

    // The vertices the view writes are in world units: keep the group at the root of the scene.
    if (visible) view.group.visible = !!visible();
    host.add(view.group);

    const MIRROR = [1, 1, -1];
    const rot = new Float32Array(9);
    const extraRotation = keyframe.rotation ? eulerRotation(keyframe.rotation) : null;
    const place = () => {
      matrixObject.updateWorldMatrix(true, false);
      const e = matrixObject.matrixWorld.elements; // column major
      for (let i = 0; i < 3; i++) {
        const length = Math.hypot(e[i * 4], e[i * 4 + 1], e[i * 4 + 2]) || 1; // column i = basis i
        for (let j = 0; j < 3; j++) rot[i * 3 + j] = (e[i * 4 + j] / length) * MIRROR[i] * MIRROR[j];
      }
      let position = [e[12], e[13], -e[14]];
      if (directOffset) {
        const offset = [directOffset[0] * contextScale, directOffset[1] * contextScale, directOffset[2] * contextScale];
        position = add3(position, transform3(offset, rot));
      }
      if (extraRotation) rot.set(multiply3(extraRotation, rot));
      effect.setMatrix(rot, position);
    };

    const clock = new EffectClock();
    let lastMs = null;
    place();

    parts.push({
      update(seconds, camera) {
        if (visible && !visible()) {
          view.group.visible = false;
          lastMs = null;
          return;
        }
        view.group.visible = true;
        const ms = Math.max(0, seconds) * 1000;
        const dt = lastMs === null ? 0 : Math.max(0, ms - lastMs);
        lastMs = ms;
        place();
        const steps = clock.advance(dt);
        if (!effect.update(steps)) {
          effect = makeEffect();
          place();
          view.effect = effect;
        }
        view.draw(camera);
      },
      dispose() {
        view.dispose();
        if (anchor) mesh.remove(anchor);
      },
    });
    particleFiles.push(keyframe.effect);
  }

  if (parts.length === 0) return null;

  if (textures.size > 0) {
    parts.push({
      update() {},
      dispose() {
        textures.forEach((texture) => texture?.dispose());
      },
    });
  }

  return {
    row: null,
    particleFile: particleFiles[0] ?? null,
    particleFiles,
    particleCount: particleFiles.length,
    update(seconds, camera) {
      parts.forEach((part) => part.update(seconds, camera));
    },
    dispose() {
      parts.forEach((part) => part.dispose());
    },
  };
}

// =====================================================================================
// 6. createWeaponEffect()
// =====================================================================================

/**
 * weaponMesh   the plain THREE.Mesh of the weapon (children inherit its place in the hand)
 * level        the weapon's plus level (OptLevel)
 * options
 *   itemType             glow table item type override; null (default) reads itemoption.txt
 *   glow, particles      false turns that part off
 *   itemCode             the item's code (ITEM_CH_SWORD_..., ITEM_EU_TSWORD_...), which picks
 *                        the effect file, socket and scale of the game's itemdata
 *   weaponSkeleton       the item's own skeleton ({ boneByName } from createSkeleton), which
 *                        supplies the exact socket transform the client uses
 *   tables               parseResinfoTables() result (itemtypenumber, itemoption, itemoptionefp,
 *                        itemrare); when present its glow rows, exact +N row and every rare layer
 *                        are used
 *   loadTexture(path)    glow texture loader -> Promise<THREE.Texture | null>
 *   particleFile         effect file name to use instead of the +N row (at the grip)
 *   loadParticleFile(name)      -> Promise<ArrayBuffer | null>   (the .efp)
 *   loadParticleTexture(path)   -> Promise<THREE.Texture | null> (path as in the effect, e.g. textures\oura_18.ddj)
 *   loadParticleMesh(path)      -> { pos, uv, idx } | null      (optional; RenderMesh nodes)
 *   onWarning(message)
 *   rows                 glow rows to use instead of tables.glowRows (parseGlowTable output)
 * Returns null when there is nothing to show, otherwise
 * { row, particleFile, particleFiles, update(seconds, camera), dispose() }.
 * The +N layer and every rare layer play together, each on its own item-skeleton socket.
 * Call update every frame with the elapsed time in seconds and the scene camera (billboards need it).
 */
export async function createWeaponEffect(weaponMesh, level, {
  itemType = null,
  itemCode = null,
  weaponSkeleton = null,
  tables = null,
  glow = true,
  particles = true,
  loadTexture = null,
  particleFile = null,
  loadParticleFile = null,
  loadParticleTexture = null,
  loadParticleMesh = null,
  onWarning = () => {},
  rows = null,
} = {}) {
  const parts = [];
  const glowType = itemType ?? tables?.glowType?.get(itemCode) ?? 1;
  const glowRows = rows ?? tables?.glowRows ?? [];
  const row = glow ? findGlow(glowType, level, glowRows) : null;
  const particleFiles = [];

  // ---- 1. glow from the table ----------------------------------------------------------------
  if (row) {
    let texture = null;
    if (loadTexture) {
      try {
        texture = await loadTexture(row.texture);
      } catch (error) {
        onWarning(`Glow texture ${row.texture} failed to load: ${error.message}`);
      }
    }
    if (!texture) {
      onWarning(`Glow texture ${row.texture} is not available, drawing a plain rim glow instead`);
    }
    if (texture) {
      // The table colours are plain 0..1 values and the shader writes them straight to the screen,
      // so sample the texture raw as well (no sRGB decoding).
      texture.colorSpace = THREE.NoColorSpace;
      texture.needsUpdate = true;
    }

    const uniforms = {
      uMap: { value: texture },
      uUseMap: { value: texture ? 1 : 0 },
      uScroll: { value: new THREE.Vector2() },
      uColorMin: { value: new THREE.Vector3(...row.colorMin) },
      uColorMax: { value: new THREE.Vector3(...row.colorMax) },
      uMix: { value: 0 },
    };

    const material = new THREE.ShaderMaterial({
      uniforms,
      transparent: true,
      depthWrite: false,
      ...ADDITIVE_KEEP_ALPHA,
      side: THREE.DoubleSide,
      // Same surface as the weapon: pull it slightly toward the camera so it wins the depth test
      polygonOffset: true,
      polygonOffsetFactor: -2,
      polygonOffsetUnits: -2,
      vertexShader: `
        varying vec2 vUv;
        varying vec3 vNormal;
        varying vec3 vView;
        void main() {
          vUv = uv;
          vNormal = normalize(normalMatrix * normal);
          vec4 viewPosition = modelViewMatrix * vec4(position, 1.0);
          vView = normalize(-viewPosition.xyz);
          gl_Position = projectionMatrix * viewPosition;
        }`,
      fragmentShader: `
        uniform sampler2D uMap;
        uniform float uUseMap;
        uniform vec2 uScroll;
        uniform vec3 uColorMin;
        uniform vec3 uColorMax;
        uniform float uMix;
        varying vec2 vUv;
        varying vec3 vNormal;
        varying vec3 vView;
        void main() {
          vec3 glowColor = mix(uColorMin, uColorMax, uMix);
          if (uUseMap > 0.5) {
            glowColor *= texture2D(uMap, vUv + uScroll).rgb;
          } else {
            float rim = pow(1.0 - abs(dot(normalize(vNormal), normalize(vView))), 2.0);
            glowColor *= 0.15 + rim;
          }
          gl_FragColor = vec4(glowColor, 1.0);
        }`,
    });

    // Shares the weapon's geometry, so it is not disposed here
    const overlay = new THREE.Mesh(weaponMesh.geometry, material);
    overlay.name = 'weapon-glow';
    overlay.renderOrder = 2;
    overlay.frustumCulled = false;
    weaponMesh.add(overlay);

    parts.push({
      update(seconds) {
        uniforms.uScroll.value.set(row.offset[0] * UV_SCROLL_FPS * seconds, row.offset[1] * UV_SCROLL_FPS * seconds);
        uniforms.uMix.value = 0.5 - 0.5 * Math.cos((2 * Math.PI * seconds) / row.duration);
      },
      dispose() {
        weaponMesh.remove(overlay);
        material.dispose();
        texture?.dispose();
      },
    });
  }

  // ---- 2. the game's particle effects (.efp) ----------------------------------------------------
  // The client plays the +N layer from itemoptionefp and every rarity layer from itemrare. Each
  // layer has its own file and item-skeleton socket (ai_start, ai_end, Bone01/Bone03), so the
  // sparkle, light beam, stars and fire sit on different parts of the same item.
  const resolved = resolveWeaponEffect(itemCode, level, tables);
  const layers = [];
  if (particleFile) layers.push({ ...DEFAULT_EFFECT, file: particleFile, bone: null });
  else if (resolved.option) layers.push(resolved.option);
  layers.push(...resolved.rare);

  if (particles && layers.length > 0 && loadParticleFile && loadParticleTexture) {
    // one texture per distinct path, shared by every layer
    const textures = new Map();
    const textureFor = async (path) => {
      if (!textures.has(path)) {
        let texture = null;
        try {
          texture = await loadParticleTexture(path);
        } catch (error) {
          onWarning(`Effect texture ${path} failed to load: ${error.message}`);
        }
        if (texture) {
          // the client samples effect textures in gamma space (no sRGB decode)
          texture.colorSpace = THREE.NoColorSpace;
          texture.needsUpdate = true;
        } else {
          onWarning(`Effect texture ${path} is not available, its plates are skipped`);
        }
        textures.set(path, texture);
      }
      return textures.get(path);
    };

    for (const [layerIndex, layer] of layers.entries()) {
      if (!layer?.file) continue;

      let model = null;
      try {
        const buffer = await loadParticleFile(layer.file);
        if (buffer) model = prepareEffect(parseEffect(buffer));
        else onWarning(`Effect file ${layer.file} is not available`);
      } catch (error) {
        onWarning(`Effect file ${layer.file} could not be read: ${error.message}`);
      }
      if (!model) continue;

      // The client hangs each layer on the item-data socket, and the socket's own frame is the
      // effect frame. A missing socket is explicit: skip the layer instead of relocating it.
      // The item skeleton is kept detached (see char-viewer), so its world matrix is the socket
      // transform relative to the item mesh.
      const socket = layer.bone ? findBone(weaponSkeleton, layer.bone) : null;
      if (layer.bone && !socket) {
        onWarning(`Effect socket ${layer.bone} is not in the item skeleton, ${layer.file} is skipped`);
        continue;
      }

      model.scale = (model.scale > 0 ? model.scale : 1) * layer.scale;
      const paths = new Set();
      const walk = (node) => {
        if (node.texture) paths.add(node.texture);
        node.children.forEach(walk);
      };
      walk(model.root);
      for (const path of paths) await textureFor(path);

      const makeEffect = () => {
        const effect = new EfpEffect(model, ((Math.random() * 0xffffffff) >>> 0) || 1);
        effect.loop = true; // the item keeps its effect alive
        return effect;
      };

      let effect = makeEffect();
      const view = new EfpView(effect, {
        texture: (path) => textures.get(path) ?? null,
        mesh: (path) => (loadParticleMesh ? loadParticleMesh(path) : null),
      }, '', 10 + layerIndex * 1000);

      // The vertices the view writes are in world units: keep the group at the root of the scene.
      let host = weaponMesh;
      while (host.parent) host = host.parent;
      host.add(view.group);

      // Copy the socket's bind transform onto an anchor under the item mesh. The anchor's
      // world matrix then follows the item's animation, and place() turns it into the effect
      // matrix (game space -> three.js space is the Z mirror).
      const anchor = new THREE.Group();
      anchor.name = 'weapon-effect-anchor';
      if (socket) {
        socket.updateWorldMatrix(true, false);
        socket.matrixWorld.decompose(anchor.position, anchor.quaternion, new THREE.Vector3());
      }
      weaponMesh.add(anchor);

      const MIRROR = [1, 1, -1];
      const rot = new Float32Array(9);
      const place = () => {
        anchor.updateWorldMatrix(true, false);
        const e = anchor.matrixWorld.elements; // column major
        for (let i = 0; i < 3; i++) {
          const length = Math.hypot(e[i * 4], e[i * 4 + 1], e[i * 4 + 2]) || 1; // column i = basis i
          for (let j = 0; j < 3; j++) rot[i * 3 + j] = (e[i * 4 + j] / length) * MIRROR[i] * MIRROR[j];
        }
        effect.setMatrix(rot, [e[12], e[13], -e[14]]);
      };

      const clock = new EffectClock();
      let lastMs = null;
      place();

      parts.push({
        update(seconds, camera) {
          const ms = Math.max(0, seconds) * 1000;
          const dt = lastMs === null ? 0 : Math.max(0, ms - lastMs);
          lastMs = ms;
          place();
          const steps = clock.advance(dt);
          if (!effect.update(steps)) {
            effect = makeEffect();
            effect.setMatrix(rot, [anchor.matrixWorld.elements[12], anchor.matrixWorld.elements[13], -anchor.matrixWorld.elements[14]]);
            view.effect = effect;
          }
          view.draw(camera);
        },
        dispose() {
          view.dispose();
          weaponMesh.remove(anchor);
        },
      });
      particleFiles.push(layer.file);
    }

    if (textures.size > 0) {
      parts.push({
        update() {},
        dispose() {
          textures.forEach((texture) => texture?.dispose());
        },
      });
    }
  }

  if (parts.length === 0) return null;

  return {
    row,
    particleFile: particleFiles[0] ?? null,
    particleFiles,
    particleCount: particleFiles.length,
    update(seconds, camera) {
      parts.forEach((part) => part.update(seconds, camera));
    },
    dispose() {
      parts.forEach((part) => part.dispose());
    },
  };
}
