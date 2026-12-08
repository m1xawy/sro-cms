import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { loadCharacter } from './sro-character.js';

/**
 * Mounts a 3D viewer on every <canvas class="char-viewer-canvas" data-model-url="...">.
 *
 * Attributes on the canvas:
 *   data-model-url     required. The character API, e.g. /api/ranking/character/Faisca
 *   data-assets-url    where the extracted client files are served (default /sro/Data)
 *   data-base-bsr      base character .bsr, used only when the API has no model.base
 *   data-item-root     folder that item icon paths are resolved under when the API has no
 *                      model.equipment (default res), see "Fallback" below
 *   data-auto-rotate   "false" to stop the slow turntable
 *
 * The canvas gets data-state = loading | ready | error (style it from CSS) and
 * fires 'charviewer:ready' / 'charviewer:error' events. canvas.charViewer.dispose()
 * frees the GPU memory.
 *
 * API contract (preferred): the character JSON carries a "model" block
 *   "model": {
 *     "base": "<path of the base character .bsr>",
 *     "equipment": [ { "slot": 3, "bsr": "<path of the item .bsr>" }, ... ],
 *     "avatar": [ { "slot": 0, "bsr": "<path>" }, ... ],
 *     "job": [ { "slot": 6, "bsr": "<path>" }, ... ]
 *   }
 * Paths use the client's own backslash form (prim\mesh\...).
 *
 * Fallback when there is no model block: equipment .bsr paths are derived from the
 * icon path of slots 0-5, e.g. "item/europe/woman_item/light_10_ca.png" becomes
 * "<item-root>\item\europe\woman_item\light_10_ca.bsr". That matches the
 * folder of the one item I have seen (clothes_09_aa), but it is a guess.
 *
 * Equipment slots (SRO convention):
 *   0: head, 1: chest, 2: shoulder, 3: hands, 4: legs, 5: foot
 *   6: weapon (right hand), 7: shield (left hand)
 *   8: pendant (not shown in 3D)
 *   9-12: avatar slots (head, chest, shoulder, hands)
 *   Job equipment: various slots depending on job type
 */

const ARMOR_SLOTS = [0, 1, 2, 3, 4, 5]; // head, chest, shoulder, hands, legs, foot
const WEAPON_SLOT = 6;
const SHIELD_SLOT = 7;
const AVATAR_SLOTS = [0, 1, 2, 3, 4]; // avatar head, chest, shoulder, hands, (foot?)

// Map slot to hand attachment for weapons/shields
const SLOT_HAND_MAP = {
  [WEAPON_SLOT]: 'right',
  [SHIELD_SLOT]: 'left',
};

async function mountViewer(canvas) {
  canvas.dataset.state = 'loading';
  canvas.setAttribute('aria-busy', 'true');

  let renderer = null;
  let frameId = 0;
  const cleanups = [];

  try {
    renderer = new THREE.WebGLRenderer({ canvas, antialias: true, alpha: true });
  } catch (error) {
    canvas.dataset.state = 'error';
    canvas.dataset.error = 'WebGL is not available in this browser';
    canvas.setAttribute('aria-busy', 'false');
    canvas.dispatchEvent(new CustomEvent('charviewer:error', { detail: { message: canvas.dataset.error } }));
    return;
  }

  try {
    if (!renderer.extensions.has('WEBGL_compressed_texture_s3tc')) {
      throw new Error('This GPU/browser cannot show the game textures (S3TC compression is missing)');
    }

    const response = await fetch(canvas.dataset.modelUrl, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
    if (!response.ok) {
      throw new Error(`Character API returned HTTP ${response.status}`);
    }
    const json = await response.json();
    if (json.status !== 'success') {
      throw new Error('Character API did not return status "success"');
    }

    const modelPath = (value) => {
      if (typeof value !== 'string') return null;
      const trimmed = value.trim();
      return trimmed === '' || trimmed.toLowerCase() === 'xxx' ? null : trimmed;
    };

    const baseBsr = modelPath(json.model?.base) ?? modelPath(canvas.dataset.baseBsr);
    if (!baseBsr) {
      throw new Error('No base model: add model.base to the API or data-base-bsr to the canvas');
    }

    let equipment = [];
    if (Array.isArray(json.model?.equipment)) {
      equipment = json.model.equipment
        .filter((entry) => modelPath(entry.bsr))
        .map((entry) => {
          const slot = entry.slot ?? 0;
          const attachToHand = SLOT_HAND_MAP[slot];
          return { bsrPath: entry.bsr, replaces: entry.replaces, slot, attachToHand };
        });
    } else {
      const itemRoot = canvas.dataset.itemRoot ?? 'res';
      for (const slot of ARMOR_SLOTS) {
        const imgPath = json.inventory?.equipment?.[slot]?.ImgPath;
        if (!imgPath) continue;
        equipment.push({ bsrPath: `${itemRoot}\\${imgPath.replace(/\.png$/i, '.bsr').replaceAll('/', '\\')}`, slot });
      }
      // Also try weapon and shield from inventory if available
      for (const slot of [WEAPON_SLOT, SHIELD_SLOT]) {
        const imgPath = json.inventory?.equipment?.[slot]?.ImgPath;
        if (!imgPath) continue;
        const attachToHand = SLOT_HAND_MAP[slot];
        equipment.push({ bsrPath: `${itemRoot}\\${imgPath.replace(/\.png$/i, '.bsr').replaceAll('/', '\\')}`, slot, attachToHand });
      }
    }

    // Add avatar equipment
    if (Array.isArray(json.model?.avatar)) {
      for (const entry of json.model.avatar) {
        const bsr = modelPath(entry.bsr);
        if (bsr) {
          equipment.push({ bsrPath: bsr, slot: entry.slot, replaces: entry.replaces });
        }
      }
    }

    // Add job equipment
    if (Array.isArray(json.model?.job)) {
      for (const entry of json.model.job) {
        const bsr = modelPath(entry.bsr);
        if (bsr) {
          // Job equipment typically replaces body parts like regular armor
          equipment.push({ bsrPath: bsr, slot: entry.slot, replaces: entry.replaces });
        }
      }
    }

    const character = await loadCharacter({
      baseUrl: canvas.dataset.assetsUrl ?? '/sro/Data',
      bsrPath: baseBsr,
      equipment,
      flipHandedness: true,
      loadAnimation: true,
    });
    for (const warning of character.warnings) {
      console.warn(`[char-viewer] ${warning}`);
    }

    // Scene
    const scene = new THREE.Scene();
    scene.add(character.group);
    scene.add(new THREE.HemisphereLight(0xffffff, 0x554433, 1.6));
    const key = new THREE.DirectionalLight(0xffffff, 2.2);
    key.position.set(10, 20, 25);
    scene.add(key);

    // Camera framed on the body (T-pose is wide, canvas is usually wide too)
    character.group.updateMatrixWorld(true);
    const box = new THREE.Box3();
    for (const part of character.parts) {
      box.expandByObject(part.mesh);
    }
    const size = box.getSize(new THREE.Vector3());
    const center = box.getCenter(new THREE.Vector3());

    const camera = new THREE.PerspectiveCamera(30, 1, 0.1, 500);
    const controls = new OrbitControls(camera, canvas);
    controls.enablePan = false;
    controls.autoRotate = canvas.dataset.autoRotate !== 'false';
    controls.autoRotateSpeed = 1.5;
    controls.minPolarAngle = Math.PI * 0.2;
    controls.maxPolarAngle = Math.PI * 0.65;
    controls.target.copy(center);

    const resize = () => {
      const width = canvas.clientWidth || canvas.width;
      const height = canvas.clientHeight || canvas.height;
      renderer.setPixelRatio(Math.min(window.devicePixelRatio, 2));
      renderer.setSize(width, height, false);
      camera.aspect = width / height;

      const halfFov = THREE.MathUtils.degToRad(camera.fov / 2);
      const distanceForHeight = (size.y / 2) / Math.tan(halfFov);
      const distanceForWidth = (size.x / 2) / (Math.tan(halfFov) * camera.aspect);
      const distance = Math.max(distanceForHeight, Math.min(distanceForWidth, distanceForHeight * 1.6)) * 1.15 + size.z;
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

    // Only draw while the canvas is on screen
    let lastTime = performance.now();
    const draw = () => {
      const now = performance.now();
      const delta = (now - lastTime) / 1000; // seconds
      lastTime = now;

      // Update animation mixer
      if (character.animationMixer) {
        character.animationMixer.update(delta);
      }

      controls.update();
      renderer.render(scene, camera);
      frameId = requestAnimationFrame(draw);
    };
    const visibility = new IntersectionObserver((entries) => {
      cancelAnimationFrame(frameId);
      if (entries[0].isIntersecting) {
        frameId = requestAnimationFrame(draw);
      }
    });
    visibility.observe(canvas);
    cleanups.push(() => visibility.disconnect());

    canvas.charViewer = {
      character,
      dispose() {
        cancelAnimationFrame(frameId);
        cleanups.forEach((cleanup) => cleanup());
        controls.dispose();
        // Dispose animation mixer
        if (character.animationMixer) {
          character.animationMixer.uncacheRoot(character.group);
        }
        scene.traverse((object) => {
          if (!object.isMesh) return;
          object.geometry.dispose();
          object.material.map?.dispose();
          object.material.dispose();
        });
        renderer.dispose();
        delete canvas.charViewer;
      },
    };

    canvas.dataset.state = 'ready';
    canvas.setAttribute('aria-busy', 'false');
    canvas.dispatchEvent(new CustomEvent('charviewer:ready', { detail: { parts: character.parts.map((part) => part.name), warnings: character.warnings } }));
  } catch (error) {
    console.error('[char-viewer]', error);
    cancelAnimationFrame(frameId);
    cleanups.forEach((cleanup) => cleanup());
    renderer.dispose();
    canvas.dataset.state = 'error';
    canvas.dataset.error = error.message;
    canvas.setAttribute('aria-busy', 'false');
    canvas.dispatchEvent(new CustomEvent('charviewer:error', { detail: { message: error.message } }));
  }
}

for (const canvas of document.querySelectorAll('canvas.char-viewer-canvas[data-model-url]')) {
  mountViewer(canvas);
}
