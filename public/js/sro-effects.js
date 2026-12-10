import * as THREE from 'three';

/**
 * Item glow for enhanced (+N) weapons, driven by the game's glow table (itemtypenumber.txt).
 *
 * One table row = one glow:
 *   itemType  minPlus  offX,offY  texture  duration  (7)  colorMax  colorMin  (1000)  flag
 *   - minPlus     the glow shows from this plus level up. A level between two rows uses the lower row
 *                 (+4 uses the +3 row); above the last row (+15) the last row keeps being used.
 *   - offX,offY   how the glow texture scrolls over the item (UV units per frame)
 *   - texture     the glow texture, a .ddj under prim\mtrl\itemoption
 *   - duration    seconds for the colour to go from colorMin to colorMax
 *   - colorMax / colorMin   RGB as 0..1 fractions (x 255 for the 0..255 value)
 * The two columns I can't explain (the 7 and the 1000) are ignored.
 *
 * How I draw it (my reading of the table; the engine code is not available to me):
 *   - the weapon's own geometry is drawn a second time on top of itself with additive blending,
 *     using the weapon's UVs to sample the glow texture;
 *   - the texture scrolls by (offX, offY) per frame, assumed 60 frames per second (UV_SCROLL_FPS);
 *   - the tint eases back and forth between colorMin and colorMax, one full cycle per `duration`.
 * Without the texture (missing file) a plain tinted rim glow is drawn instead.
 *
 * Electric sparks: the glow table says nothing about them, so they are drawn procedurally on top of the
 * glow: jagged lightning arcs that flash along the weapon plus short-lived spark points, tinted with the
 * row's max colour. From SPARKS_MIN_PLUS up; more arcs and sparks at higher plus levels.
 *
 * Item types: the table has types 1-4. I use type 1 for weapons (as in your own notes). Types 2-4 are
 * the same colours and textures; 3 and 4 scroll straight up/down at +3..+10 and 2/4 have the last
 * column set to 1. If a weapon kind should use another type, pass { itemType }.
 */
// String.raw keeps the backslashes of the texture paths (a plain template string would eat them)
export const GLOW_TABLE_TEXT = String.raw`
1	3	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	4	7	1.000,1.000,1.000	0.988,1.000,0.690	1000	0
1	5	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	0
1	6	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	0
1	7	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.388,0.502,0.890	0.094,0.580,0.380	1000	0
1	8	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	0
1	9	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	0
1	10	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.392,0.000	0.996,0.392,0.000	1000	0
1	11	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.000,0.400,0.000	0.000,0.400,0.000	1000	0
1	12	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.800,0.000,0.000	0.800,0.000,0.000	1000	0
1	13	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.039,0.039,0.902	0.039,0.039,0.902	1000	0
1	14	0.005000,-0.005000	prim\mtrl\itemoption\option_texture25.ddj	5	7	0.313,0.996,0.294	0.313,0.996,0.294	1000	0
1	15	0.005000,-0.005000	prim\mtrl\itemoption\option_texture26.ddj	5	7	0.000,0.380,1.000	0.000,0.380,1.000	1000	0
2	3	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	4	7	1.000,1.000,1.000	0.988,1.000,0.690	1000	1
2	5	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	1
2	6	0.005000,-0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	1
2	7	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.388,0.502,0.890	0.094,0.580,0.380	1000	1
2	8	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	1
2	9	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	1
2	10	0.005000,-0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.392,0.000	0.996,0.392,0.000	1000	1
2	11	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.000,0.400,0.000	0.000,0.400,0.000	1000	1
2	12	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.800,0.000,0.000	0.800,0.000,0.000	1000	1
2	13	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.039,0.039,0.902	0.039,0.039,0.902	1000	1
2	14	0.005000,-0.005000	prim\mtrl\itemoption\option_texture25.ddj	5	7	0.313,0.996,0.294	0.313,0.996,0.294	1000	1
2	15	0.005000,-0.005000	prim\mtrl\itemoption\option_texture26.ddj	5	7	0.000,0.380,1.000	0.000,0.380,1.000	1000	1
3	3	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	4	7	1.000,1.000,1.000	0.988,1.000,0.690	1000	0
3	5	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	0
3	6	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	0
3	7	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.388,0.502,0.890	0.094,0.580,0.380	1000	0
3	8	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	0
3	9	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	0
3	10	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.392,0.000	0.996,0.392,0.000	1000	0
3	11	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.000,0.400,0.000	0.000,0.400,0.000	1000	0
3	12	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.800,0.000,0.000	0.800,0.000,0.000	1000	0
3	13	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.039,0.039,0.902	0.039,0.039,0.902	1000	0
3	14	0.005000,-0.005000	prim\mtrl\itemoption\option_texture25.ddj	5	7	0.313,0.996,0.294	0.313,0.996,0.294	1000	0
3	15	0.005000,-0.005000	prim\mtrl\itemoption\option_texture26.ddj	5	7	0.000,0.380,1.000	0.000,0.380,1.000	1000	0
4	3	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	4	7	1.000,1.000,1.000	0.988,1.000,0.690	1000	1
4	5	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	1
4	6	0.000000,0.005000	prim\mtrl\itemoption\option_texture13.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	1
4	7	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.388,0.502,0.890	0.094,0.580,0.380	1000	1
4	8	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.173,0.510	0.902,0.122,0.761	1000	1
4	9	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.992,0.996,0.510	0.831,0.231,0.000	1000	1
4	10	0.000000,0.005000	prim\mtrl\itemoption\option_texture14.ddj	5	7	0.996,0.392,0.000	0.996,0.392,0.000	1000	1
4	11	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.000,0.400,0.000	0.000,0.400,0.000	1000	1
4	12	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.800,0.000,0.000	0.800,0.000,0.000	1000	1
4	13	0.005000,-0.005000	prim\mtrl\itemoption\option_texture20.ddj	5	7	0.039,0.039,0.902	0.039,0.039,0.902	1000	1
4	14	0.005000,-0.005000	prim\mtrl\itemoption\option_texture25.ddj	5	7	0.313,0.996,0.294	0.313,0.996,0.294	1000	1
4	15	0.005000,-0.005000	prim\mtrl\itemoption\option_texture26.ddj	5	7	0.000,0.380,1.000	0.000,0.380,1.000	1000	1
`;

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
export const SPARKS_MIN_PLUS = 3; // electric sparks from this plus level (the first glow row)

/** Parse the table text into rows. Lines that don't start with a number (comments) are skipped. */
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

export const GLOW_ROWS = parseGlowTable(GLOW_TABLE_TEXT);

/** The row for an item type and plus level, or null when the level is below the first row. */
export function findGlow(itemType, level, rows = GLOW_ROWS) {
  const candidates = rows.filter((row) => row.itemType === itemType && row.minPlus <= level);
  if (candidates.length === 0) return null;
  return candidates.reduce((best, row) => (row.minPlus > best.minPlus ? row : best));
}

/**
 * weaponMesh   the plain THREE.Mesh of the weapon (children inherit its place in the hand)
 * level        the weapon's plus level (OptLevel)
 * options      itemType (default 1), loadTexture(path) -> Promise<THREE.Texture | null>,
 *              onWarning(message), rows (a different table), sparks (default true: electric sparks)
 * Returns null when there is no glow for that level, otherwise { row, update(seconds), dispose() }.
 * Call update every frame with the elapsed time in seconds.
 */
export async function createWeaponEffect(weaponMesh, level, { itemType = 1, loadTexture = null, onWarning = () => {}, rows = GLOW_ROWS, sparks: withSparks = true } = {}) {
  const row = findGlow(itemType, level, rows);
  if (!row) return null;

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
        vec3 glow = mix(uColorMin, uColorMax, uMix);
        if (uUseMap > 0.5) {
          glow *= texture2D(uMap, vUv + uScroll).rgb;
        } else {
          float rim = pow(1.0 - abs(dot(normalize(vNormal), normalize(vView))), 2.0);
          glow *= 0.15 + rim;
        }
        gl_FragColor = vec4(glow, 1.0);
      }`,
  });

  // Shares the weapon's geometry, so it is not disposed here
  const overlay = new THREE.Mesh(weaponMesh.geometry, material);
  overlay.name = 'weapon-glow';
  overlay.renderOrder = 2;
  overlay.frustumCulled = false;
  weaponMesh.add(overlay);

  // ---- Electric sparks: lightning arcs between two points on the weapon's surface, flashing on and
  // off, plus spark points that rise off the surface and fade. Everything lives in the weapon's local
  // space, so it follows the hand.
  let electric = null;
  if (withSparks && level >= SPARKS_MIN_PLUS) {
    const geometry = weaponMesh.geometry;
    const positionAttribute = geometry.getAttribute('position');
    const points = [];
    for (let i = 0; i < positionAttribute.count; i++) {
      points.push(new THREE.Vector3().fromBufferAttribute(positionAttribute, i));
    }
    geometry.computeBoundingBox();
    const size = geometry.boundingBox.getSize(new THREE.Vector3());
    const length = Math.max(size.x, size.y, size.z);
    const longAxis = size.x >= size.y && size.x >= size.z ? 'x' : (size.y >= size.z ? 'y' : 'z');

    // The table colours are display (sRGB) values; the built-in materials expect linear ones
    const base = new THREE.Color().setRGB(row.colorMax[0], row.colorMax[1], row.colorMax[2], THREE.SRGBColorSpace);
    const core = base.clone().lerp(new THREE.Color(1, 1, 1), 0.65);

    const arcCount = Math.min(1 + Math.floor((level - SPARKS_MIN_PLUS) / 3) + 1, 5);
    const segments = 9;
    const strands = 3; // one bright core strand and two fainter ones, jittered, so the bolt looks thick
    const verticesPerArc = segments * 2 * strands;
    const arcPositions = new Float32Array(arcCount * verticesPerArc * 3);
    const arcColors = new Float32Array(arcCount * verticesPerArc * 3);
    const arcGeometry = new THREE.BufferGeometry();
    arcGeometry.setAttribute('position', new THREE.BufferAttribute(arcPositions, 3));
    arcGeometry.setAttribute('color', new THREE.BufferAttribute(arcColors, 3));
    const arcMaterial = new THREE.LineBasicMaterial({ vertexColors: true, transparent: true, ...ADDITIVE_KEEP_ALPHA, depthWrite: false });
    const arcLines = new THREE.LineSegments(arcGeometry, arcMaterial);
    arcLines.name = 'weapon-arcs';
    arcLines.renderOrder = 3;
    arcLines.frustumCulled = false;
    weaponMesh.add(arcLines);

    const arcs = [];
    for (let i = 0; i < arcCount; i++) {
      arcs.push({ visible: false, nextChange: Math.random() * 0.4 });
    }

    // Spark points: soft round dots
    const sparkCount = Math.min(10 + level * 2, 40);
    const sparkPositions = new Float32Array(sparkCount * 3);
    const sparkColors = new Float32Array(sparkCount * 3);
    const sparkGeometry = new THREE.BufferGeometry();
    sparkGeometry.setAttribute('position', new THREE.BufferAttribute(sparkPositions, 3));
    sparkGeometry.setAttribute('color', new THREE.BufferAttribute(sparkColors, 3));
    const dot = document.createElement('canvas');
    dot.width = 32;
    dot.height = 32;
    const dotContext = dot.getContext('2d');
    const gradient = dotContext.createRadialGradient(16, 16, 0, 16, 16, 16);
    gradient.addColorStop(0, 'rgba(255,255,255,1)');
    gradient.addColorStop(0.35, 'rgba(255,255,255,0.55)');
    gradient.addColorStop(1, 'rgba(255,255,255,0)');
    dotContext.fillStyle = gradient;
    dotContext.fillRect(0, 0, 32, 32);
    const dotTexture = new THREE.CanvasTexture(dot);
    const sparkMaterial = new THREE.PointsMaterial({
      size: length * 0.05,
      map: dotTexture,
      vertexColors: true,
      transparent: true,
      ...ADDITIVE_KEEP_ALPHA,
      depthWrite: false,
    });
    const sparkPoints = new THREE.Points(sparkGeometry, sparkMaterial);
    sparkPoints.name = 'weapon-sparks';
    sparkPoints.renderOrder = 3;
    sparkPoints.frustumCulled = false;
    weaponMesh.add(sparkPoints);

    const sparkStates = [];
    for (let i = 0; i < sparkCount; i++) {
      sparkStates.push({ born: -Math.random() * 0.5, life: 0.2 + Math.random() * 0.35, origin: new THREE.Vector3(), direction: new THREE.Vector3() });
    }

    const jitter = new THREE.Vector3();
    const pointA = new THREE.Vector3();
    const pointB = new THREE.Vector3();
    const pathPoint = new THREE.Vector3();
    const strandPoints = [];
    for (let i = 0; i <= segments; i++) {
      strandPoints.push(new THREE.Vector3());
    }

    electric = {
      update(seconds) {
        // Arcs: flash on for a moment at a new random place, then off for a random gap
        for (let arcIndex = 0; arcIndex < arcs.length; arcIndex++) {
          const arc = arcs[arcIndex];
          const offset = arcIndex * verticesPerArc * 3;

          if (seconds >= arc.nextChange) {
            arc.visible = !arc.visible;
            arc.nextChange = seconds + (arc.visible ? 0.05 + Math.random() * 0.1 : 0.05 + Math.random() * 0.3);

            if (arc.visible) {
              // Two surface points a fair way apart along the weapon's long axis
              pointA.copy(points[Math.floor(Math.random() * points.length)]);
              pointB.copy(pointA);
              for (let attempt = 0; attempt < 24; attempt++) {
                const candidate = points[Math.floor(Math.random() * points.length)];
                const along = Math.abs(candidate[longAxis] - pointA[longAxis]);
                if (along > length * 0.12 && along < length * 0.4 && candidate.distanceTo(pointA) < length * 0.5) {
                  pointB.copy(candidate);
                  break;
                }
              }

              for (let strand = 0; strand < strands; strand++) {
                const spread = strand === 0 ? 0 : length * 0.012;
                for (let i = 0; i <= segments; i++) {
                  const t = i / segments;
                  const amplitude = Math.sin(Math.PI * t) * length * 0.03 + spread;
                  jitter.set(Math.random() - 0.5, Math.random() - 0.5, Math.random() - 0.5).multiplyScalar(2 * amplitude);
                  strandPoints[i].lerpVectors(pointA, pointB, t).add(jitter);
                }
                for (let i = 0; i < segments; i++) {
                  const vertex = offset + (strand * segments + i) * 6;
                  strandPoints[i].toArray(arcPositions, vertex);
                  strandPoints[i + 1].toArray(arcPositions, vertex + 3);
                }
              }
            }
          }

          // Colours: the arc flickers while visible and is black (invisible, additive) while off
          for (let strand = 0; strand < strands; strand++) {
            const color = strand === 0 ? core : base;
            const brightness = arc.visible ? (strand === 0 ? 1 : 0.55) * (0.55 + Math.random() * 0.45) : 0;
            for (let i = 0; i < segments * 2; i++) {
              const vertex = offset + (strand * segments * 2 + i) * 3;
              arcColors[vertex] = color.r * brightness;
              arcColors[vertex + 1] = color.g * brightness;
              arcColors[vertex + 2] = color.b * brightness;
            }
          }
        }
        arcGeometry.attributes.position.needsUpdate = true;
        arcGeometry.attributes.color.needsUpdate = true;

        // Spark points: born on the surface, drift outward, fade out, then respawn elsewhere
        for (let i = 0; i < sparkStates.length; i++) {
          const state = sparkStates[i];
          if (seconds - state.born > state.life) {
            state.born = seconds;
            state.life = 0.2 + Math.random() * 0.35;
            state.origin.copy(points[Math.floor(Math.random() * points.length)]);
            state.direction.set(Math.random() - 0.5, Math.random() - 0.5, Math.random() - 0.5).normalize();
          }
          const age = (seconds - state.born) / state.life;
          pathPoint.copy(state.origin).addScaledVector(state.direction, age * length * 0.06);
          pathPoint.toArray(sparkPositions, i * 3);
          const brightness = age < 0 ? 0 : Math.sin(Math.PI * Math.min(age, 1));
          sparkColors[i * 3] = core.r * brightness;
          sparkColors[i * 3 + 1] = core.g * brightness;
          sparkColors[i * 3 + 2] = core.b * brightness;
        }
        sparkGeometry.attributes.position.needsUpdate = true;
        sparkGeometry.attributes.color.needsUpdate = true;
      },
      dispose() {
        weaponMesh.remove(arcLines);
        weaponMesh.remove(sparkPoints);
        arcGeometry.dispose();
        arcMaterial.dispose();
        sparkGeometry.dispose();
        sparkMaterial.dispose();
        dotTexture.dispose();
      },
    };
  }

  return {
    row,
    update(seconds) {
      electric?.update(seconds);
      uniforms.uScroll.value.set(row.offset[0] * UV_SCROLL_FPS * seconds, row.offset[1] * UV_SCROLL_FPS * seconds);
      uniforms.uMix.value = 0.5 - 0.5 * Math.cos((2 * Math.PI * seconds) / row.duration);
    },
    dispose() {
      electric?.dispose();
      weaponMesh.remove(overlay);
      material.dispose();
      texture?.dispose();
    },
  };
}
