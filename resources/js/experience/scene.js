/**
 * Campe 3D destination explorer (Three.js).
 *
 * Two rendering modes:
 *  - Custom model: a GLB uploaded for the branch is shown as-is (it is assumed
 *    to represent the real site). Hotspot markers are overlaid.
 *  - Demonstration: when no model exists, a stylised scene is generated from
 *    the hotspot configuration (terrain, trees, paths, tents/cabins/domes,
 *    coffee bar…). The UI labels this mode as a demonstration.
 *
 * The module owns WebGL only. All UI (panels, lists, buttons) lives in the
 * Alpine component; communication is via the returned API and callbacks.
 */
import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';
import { GLTFLoader } from 'three/addons/loaders/GLTFLoader.js';

const PRESETS = {
    pine_highland: {
        sky: 0xdde7df, fogNear: 80, fogFar: 190,
        ground: 0x71905f, groundAlt: 0x587a4b, path: 0xcdb895,
        foliage: [0x2f5d46, 0x284f3c, 0x3b6b4f], trunk: 0x5b4130,
        treeCount: 150, treeShape: 'pine', water: null,
    },
    riverside: {
        sky: 0xe3ebe4, fogNear: 85, fogFar: 200,
        ground: 0x7c9b5d, groundAlt: 0x67864c, path: 0xd2bf9a,
        foliage: [0x3d6e48, 0x4a7c50, 0x335f41], trunk: 0x60452f,
        treeCount: 110, treeShape: 'broadleaf', water: 'river', waterColor: 0x6d9fae,
    },
    coastal: {
        sky: 0xf2ecdd, fogNear: 90, fogFar: 210,
        ground: 0xdcc79d, groundAlt: 0xcdb486, path: 0xb9a37c,
        foliage: [0x4c7d4e, 0x5d8a52, 0x41704a], trunk: 0x7a5a3c,
        treeCount: 55, treeShape: 'palm', water: 'sea', waterColor: 0x4f9ab0,
    },
};

const WORLD_RADIUS = 72;

/** Deterministic PRNG so a branch's generated scene is identical on every visit. */
function rng(seedString) {
    let h = 1779033703 ^ seedString.length;
    for (let i = 0; i < seedString.length; i++) {
        h = Math.imul(h ^ seedString.charCodeAt(i), 3432918353);
        h = (h << 13) | (h >>> 19);
    }
    return () => {
        h = Math.imul(h ^ (h >>> 16), 2246822507);
        h = Math.imul(h ^ (h >>> 13), 3266489909);
        return ((h ^= h >>> 16) >>> 0) / 4294967296;
    };
}

function smoothstep(edge0, edge1, x) {
    const t = Math.min(1, Math.max(0, (x - edge0) / (edge1 - edge0)));
    return t * t * (3 - 2 * t);
}

/** Gentle rolling terrain, flat in the middle where facilities sit, rising at the rim. */
function heightAt(x, z) {
    const r = Math.hypot(x, z);
    const roll = 0.9 * Math.sin(x * 0.07) * Math.cos(z * 0.06) + 0.5 * Math.sin((x + z) * 0.11);
    return roll * smoothstep(24, 60, r) + Math.pow(r / WORLD_RADIUS, 3) * 9;
}

function material(color, options = {}) {
    return new THREE.MeshStandardMaterial({ color, roughness: 0.85, metalness: 0, flatShading: true, ...options });
}

function isMobile() {
    return window.matchMedia('(max-width: 768px), (pointer: coarse)').matches;
}

export function createExperience(container, config, callbacks = {}) {
    const preset = PRESETS[config.environment] || PRESETS.pine_highland;
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const mobile = isMobile();
    const random = rng(config.branch?.slug || 'campe');

    // ---------------------------------------------------------------- renderer
    let renderer;
    try {
        renderer = new THREE.WebGLRenderer({ antialias: !mobile, powerPreference: 'high-performance' });
    } catch (error) {
        callbacks.onError?.('webgl');
        return null;
    }

    renderer.setPixelRatio(Math.min(window.devicePixelRatio || 1, mobile ? 1.5 : 2));
    renderer.setSize(container.clientWidth, container.clientHeight);
    renderer.outputColorSpace = THREE.SRGBColorSpace;
    renderer.toneMapping = THREE.ACESFilmicToneMapping;
    renderer.toneMappingExposure = 1.05;
    renderer.shadowMap.enabled = !mobile;
    renderer.shadowMap.type = THREE.PCFSoftShadowMap;
    renderer.domElement.setAttribute('aria-hidden', 'true');
    renderer.domElement.style.touchAction = 'none';
    container.appendChild(renderer.domElement);

    // ------------------------------------------------------------------- scene
    const scene = new THREE.Scene();
    scene.background = new THREE.Color(preset.sky);
    scene.fog = new THREE.Fog(preset.sky, preset.fogNear, preset.fogFar);

    const camera = new THREE.PerspectiveCamera(42, container.clientWidth / container.clientHeight, 0.5, 500);
    const home = new THREE.Vector3(config.camera?.x ?? 42, config.camera?.y ?? 34, config.camera?.z ?? 42);
    // Portrait screens see less width; start further back so the whole site fits.
    if (container.clientWidth / container.clientHeight < 1) home.multiplyScalar(1.65);
    camera.position.copy(home);

    const controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;
    controls.dampingFactor = 0.08;
    controls.minDistance = 10;
    controls.maxDistance = 120;
    controls.minPolarAngle = 0.2;
    controls.maxPolarAngle = Math.PI * 0.46;
    controls.target.set(0, 0, 0);
    controls.autoRotate = !reducedMotion;
    controls.autoRotateSpeed = 0.35;
    controls.addEventListener('start', () => (controls.autoRotate = false));
    controls.addEventListener('change', () => {
        // Keep the orbit target inside the site.
        const t = controls.target;
        const r = Math.hypot(t.x, t.z);
        if (r > 45) {
            t.x *= 45 / r;
            t.z *= 45 / r;
        }
        t.y = Math.max(0, Math.min(t.y, 12));
    });

    const hemi = new THREE.HemisphereLight(0xf6f1e4, preset.groundAlt, 1.25);
    scene.add(hemi);

    const sun = new THREE.DirectionalLight(0xfff1dc, 2.4);
    sun.position.set(45, 70, 25);
    sun.castShadow = renderer.shadowMap.enabled;
    sun.shadow.mapSize.set(2048, 2048);
    Object.assign(sun.shadow.camera, { left: -70, right: 70, top: 70, bottom: -70, near: 10, far: 200 });
    sun.shadow.bias = -0.0005;
    scene.add(sun);

    const disposables = [];
    const track = (thing) => {
        disposables.push(thing);
        return thing;
    };

    const pickables = [];
    const hotspotAnchors = new Map(); // id -> Vector3 (world position of marker)
    const hotspotGroups = new Map(); // id -> Object3D

    const hotspots = (config.hotspots || []).map((h) => ({
        ...h,
        x: Number(h.position?.[0] ?? 0),
        y: Number(h.position?.[1] ?? 0),
        z: Number(h.position?.[2] ?? 0),
    }));

    // ------------------------------------------------------------ world builder
    function buildGround() {
        const geometry = track(new THREE.CircleGeometry(WORLD_RADIUS, 120, 0, Math.PI * 2));
        geometry.rotateX(-Math.PI / 2);
        const pos = geometry.attributes.position;
        const colors = [];
        const a = new THREE.Color(preset.ground);
        const b = new THREE.Color(preset.groundAlt);
        const c = new THREE.Color();
        for (let i = 0; i < pos.count; i++) {
            const x = pos.getX(i);
            const z = pos.getZ(i);
            pos.setY(i, heightAt(x, z));
            c.copy(a).lerp(b, 0.5 + 0.5 * Math.sin(x * 0.21 + z * 0.17) * Math.cos(z * 0.13));
            colors.push(c.r, c.g, c.b);
        }
        geometry.setAttribute('color', new THREE.Float32BufferAttribute(colors, 3));
        geometry.computeVertexNormals();

        const ground = new THREE.Mesh(geometry, track(material(0xffffff, { vertexColors: true })));
        ground.receiveShadow = true;
        scene.add(ground);

        // Soft skirt so the world edge fades into fog instead of floating.
        const skirt = new THREE.Mesh(
            track(new THREE.CylinderGeometry(WORLD_RADIUS, WORLD_RADIUS + 25, 18, 64, 1, true)),
            track(material(preset.groundAlt, { side: THREE.BackSide })),
        );
        skirt.position.y = -9 + heightAt(WORLD_RADIUS, 0);
        scene.add(skirt);
    }

    function buildWater() {
        if (preset.water === 'river') {
            const geometry = track(new THREE.PlaneGeometry(9, WORLD_RADIUS * 2, 1, 80));
            geometry.rotateX(-Math.PI / 2);
            const pos = geometry.attributes.position;
            for (let i = 0; i < pos.count; i++) {
                const z = pos.getZ(i);
                const x = pos.getX(i) - 34 + Math.sin(z * 0.05) * 8;
                pos.setX(i, x);
                pos.setY(i, heightAt(x, z) + 0.12);
            }
            geometry.computeVertexNormals();
            scene.add(new THREE.Mesh(geometry, track(material(preset.waterColor, { roughness: 0.25, metalness: 0.1, flatShading: false }))));
        }

        if (preset.water === 'sea') {
            const sea = new THREE.Mesh(
                track(new THREE.PlaneGeometry(400, 160)),
                track(material(preset.waterColor, { roughness: 0.2, metalness: 0.1, flatShading: false })),
            );
            sea.rotation.x = -Math.PI / 2;
            sea.position.set(0, 0.35, -118);
            scene.add(sea);
        }
    }

    function nearHotspot(x, z, clearance) {
        return hotspots.some((h) => Math.hypot(h.x - x, h.z - z) < clearance);
    }

    function buildTrees() {
        const count = Math.round(preset.treeCount * (mobile ? 0.6 : 1));
        const placements = [];
        let guard = 0;
        while (placements.length < count && guard++ < count * 20) {
            const angle = random() * Math.PI * 2;
            const radius = 14 + random() * (WORLD_RADIUS - 18);
            const x = Math.cos(angle) * radius;
            const z = Math.sin(angle) * radius;
            if (nearHotspot(x, z, 12)) continue;
            if (preset.water === 'river' && Math.abs(x - (-34 + Math.sin(z * 0.05) * 8)) < 8) continue;
            if (preset.water === 'sea' && z < -40) continue;
            placements.push({ x, z, s: 0.75 + random() * 0.7, r: random() * Math.PI });
        }

        const trunkGeo = track(new THREE.CylinderGeometry(0.22, 0.32, preset.treeShape === 'palm' ? 5.5 : 2.2, 6));
        trunkGeo.translate(0, preset.treeShape === 'palm' ? 2.75 : 1.1, 0);
        const foliageGeo = track(
            preset.treeShape === 'pine'
                ? new THREE.ConeGeometry(1.7, 5.6, 7).translate(0, 4.6, 0)
                : preset.treeShape === 'palm'
                  ? new THREE.SphereGeometry(1.9, 7, 4).scale(1.3, 0.45, 1.3).translate(0, 5.8, 0)
                  : new THREE.IcosahedronGeometry(2.1, 0).translate(0, 3.6, 0),
        );

        const trunks = new THREE.InstancedMesh(trunkGeo, track(material(preset.trunk)), placements.length);
        const foliage = new THREE.InstancedMesh(foliageGeo, track(material(0xffffff)), placements.length);
        const m = new THREE.Matrix4();
        const q = new THREE.Quaternion();
        const color = new THREE.Color();

        placements.forEach((p, i) => {
            q.setFromAxisAngle(new THREE.Vector3(0, 1, 0), p.r);
            m.compose(new THREE.Vector3(p.x, heightAt(p.x, p.z), p.z), q, new THREE.Vector3(p.s, p.s, p.s));
            trunks.setMatrixAt(i, m);
            foliage.setMatrixAt(i, m);
            foliage.setColorAt(i, color.setHex(preset.foliage[i % preset.foliage.length]));
        });

        for (const mesh of [trunks, foliage]) {
            mesh.castShadow = renderer.shadowMap.enabled;
            mesh.receiveShadow = false;
            scene.add(mesh);
        }
    }

    function buildPaths() {
        const hub = hotspots.find((h) => h.kind === 'reception') || { x: 0, z: 0 };
        const mat = track(material(preset.path));

        for (const h of hotspots) {
            if (h === hub || h.kind === 'parking') continue;
            const mid = new THREE.Vector3((hub.x + h.x) / 2 + (random() - 0.5) * 6, 0, (hub.z + h.z) / 2 + (random() - 0.5) * 6);
            const curve = new THREE.CatmullRomCurve3([new THREE.Vector3(hub.x, 0, hub.z), mid, new THREE.Vector3(h.x, 0, h.z)]);
            const points = curve.getPoints(40);
            const vertices = [];
            const indices = [];
            const width = h.kind === 'trail' ? 0.9 : 1.5;

            points.forEach((p, i) => {
                const next = points[Math.min(i + 1, points.length - 1)];
                const prev = points[Math.max(i - 1, 0)];
                const dir = new THREE.Vector3().subVectors(next, prev).normalize();
                const side = new THREE.Vector3(-dir.z, 0, dir.x).multiplyScalar(width / 2);
                for (const s of [side, side.clone().negate()]) {
                    const x = p.x + s.x;
                    const z = p.z + s.z;
                    vertices.push(x, heightAt(x, z) + 0.05, z);
                }
                if (i < points.length - 1) {
                    const a = i * 2;
                    indices.push(a, a + 1, a + 2, a + 1, a + 3, a + 2);
                }
            });

            const geometry = track(new THREE.BufferGeometry());
            geometry.setAttribute('position', new THREE.Float32BufferAttribute(vertices, 3));
            geometry.setIndex(indices);
            geometry.computeVertexNormals();
            const mesh = new THREE.Mesh(geometry, mat);
            mesh.receiveShadow = true;
            scene.add(mesh);
        }
    }

    // --------------------------------------------------------- structure kits
    const palette = {
        canvas: track(material(0xf3ead8)),
        canvasTrim: track(material(0xc8793f)),
        wood: track(material(0x8a6544)),
        woodDark: track(material(0x553c27)),
        roof: track(material(0x3a3a34)),
        glass: track(material(0xffd9a0, { emissive: 0xffb866, emissiveIntensity: 0.9 })),
        stone: track(material(0x9a948a)),
        asphalt: track(material(0x5d5a55)),
        line: track(material(0xf5f1e6)),
        dome: track(material(0xf7f4ee, { roughness: 0.5 })),
    };

    const geo = {
        bellTent: track(new THREE.ConeGeometry(2.2, 3.4, 10).translate(0, 1.7, 0)),
        bellWall: track(new THREE.CylinderGeometry(2.25, 2.25, 0.9, 10, 1, true).translate(0, 0.45, 0)),
        smallTent: track(new THREE.ConeGeometry(1.1, 1.5, 4).translate(0, 0.75, 0)),
        pitch: track(new THREE.BoxGeometry(4, 0.08, 4)),
        box: track(new THREE.BoxGeometry(1, 1, 1)),
        roof: track(new THREE.CylinderGeometry(0, 1, 1, 4, 1).rotateY(Math.PI / 4)),
        dome: track(new THREE.SphereGeometry(2.4, 12, 8, 0, Math.PI * 2, 0, Math.PI / 2)),
        post: track(new THREE.CylinderGeometry(0.1, 0.1, 1.2, 5)),
        stone: track(new THREE.DodecahedronGeometry(0.45, 0)),
        table: track(new THREE.CylinderGeometry(0.6, 0.6, 0.08, 10)),
        ring: track(new THREE.RingGeometry(2.6, 3.1, 40).rotateX(-Math.PI / 2)),
    };

    function mesh(geometry, mat, { x = 0, y = 0, z = 0, sx = 1, sy = 1, sz = 1, ry = 0 } = {}) {
        const m = new THREE.Mesh(geometry, mat);
        m.position.set(x, y, z);
        m.scale.set(sx, sy, sz);
        m.rotation.y = ry;
        m.castShadow = renderer.shadowMap.enabled;
        m.receiveShadow = true;
        return m;
    }

    function cabin(w, h, d, withPorch = true) {
        const g = new THREE.Group();
        g.add(mesh(geo.box, palette.wood, { y: h / 2, sx: w, sy: h, sz: d }));
        g.add(mesh(geo.roof, palette.roof, { y: h + 0.9, sx: w * 0.78, sy: 1.8, sz: d * 0.78 }));
        g.add(mesh(geo.box, palette.glass, { y: h * 0.55, z: d / 2 + 0.01, sx: w * 0.35, sy: h * 0.35, sz: 0.05 }));
        if (withPorch) g.add(mesh(geo.box, palette.woodDark, { y: 0.15, z: d / 2 + 0.9, sx: w, sy: 0.3, sz: 1.8 }));
        return g;
    }

    function accommodationUnit(kindLabel) {
        const kind = String(kindLabel || '').toLowerCase();
        const g = new THREE.Group();
        if (kind.includes('dome')) {
            g.add(mesh(geo.dome, palette.dome));
            g.add(mesh(geo.box, palette.woodDark, { y: 0.1, sx: 6, sy: 0.2, sz: 6 }));
        } else if (kind.includes('pitch')) {
            g.add(mesh(geo.pitch, palette.woodDark, { y: 0.04 }));
            g.add(mesh(geo.smallTent, palette.canvasTrim, { x: -0.6, ry: 0.4 }));
        } else if (kind.includes('tent')) {
            g.add(mesh(geo.bellWall, palette.canvas));
            g.add(mesh(geo.bellTent, palette.canvas, { y: 0.8 }));
            g.add(mesh(geo.box, palette.woodDark, { y: 0.08, sx: 5.4, sy: 0.16, sz: 5.4 }));
        } else if (kind.includes('bungalow')) {
            g.add(cabin(5.5, 2.8, 4.6));
        } else {
            g.add(cabin(3.8, 2.6, 3.4));
        }
        return g;
    }

    function structureFor(h) {
        const g = new THREE.Group();
        switch (h.kind) {
            case 'accommodation': {
                const count = Math.max(1, Math.min(Number(h.accommodation?.units) || 3, mobile ? 4 : 6));
                const spacing = 6.5;
                for (let i = 0; i < count; i++) {
                    const angle = (i - (count - 1) / 2) * 0.55;
                    const unit = accommodationUnit(h.accommodation?.kind);
                    unit.position.set(Math.sin(angle) * spacing * (count > 1 ? 1.4 : 0), 0, -Math.cos(angle) * spacing * (count > 1 ? 0.6 : 0));
                    unit.rotation.y = -angle;
                    g.add(unit);
                }
                break;
            }
            case 'coffee': {
                g.add(cabin(6.5, 3.2, 5));
                for (let i = 0; i < 3; i++) {
                    g.add(mesh(geo.table, palette.woodDark, { x: -2.5 + i * 2.5, y: 0.8, z: 5 }));
                    g.add(mesh(geo.post, palette.woodDark, { x: -2.5 + i * 2.5, y: 0.4, z: 5, sy: 0.65 }));
                }
                if (!mobile) {
                    const glow = new THREE.PointLight(0xffb866, 18, 16, 2);
                    glow.position.set(0, 2.5, 3.5);
                    g.add(glow);
                }
                break;
            }
            case 'reception':
                g.add(cabin(7, 3.4, 5));
                break;
            case 'facility':
                g.add(cabin(4.5, 2.6, 3.5, false));
                break;
            case 'parking': {
                g.add(mesh(geo.box, palette.asphalt, { y: 0.05, sx: 13, sy: 0.1, sz: 8 }));
                for (let i = -2; i <= 2; i++) g.add(mesh(geo.box, palette.line, { x: i * 2.6, y: 0.12, sx: 0.12, sy: 0.02, sz: 4 }));
                g.add(mesh(geo.box, track(material(0x7a8f99)), { x: -2.6, y: 0.7, z: 0.5, sx: 1.8, sy: 1.1, sz: 3.6 }));
                g.add(mesh(geo.box, track(material(0xb36b3f)), { x: 2.6, y: 0.7, z: -0.3, sx: 1.8, sy: 1.1, sz: 3.6 }));
                break;
            }
            case 'viewpoint': {
                g.add(mesh(geo.box, palette.wood, { y: 1.2, sx: 6, sy: 0.25, sz: 4 }));
                for (const [px, pz] of [[-2.8, -1.8], [2.8, -1.8], [-2.8, 1.8], [2.8, 1.8]]) {
                    g.add(mesh(geo.post, palette.woodDark, { x: px, y: 0.6, z: pz }));
                    g.add(mesh(geo.post, palette.woodDark, { x: px, y: 1.9, z: pz }));
                }
                break;
            }
            case 'trail':
                for (let i = 0; i < 6; i++) g.add(mesh(geo.stone, palette.stone, { x: (i - 3) * 1.6, y: 0.2, z: Math.sin(i) * 0.8, ry: i }));
                break;
            default:
                g.add(cabin(3.5, 2.4, 3, false));
        }
        return g;
    }

    function buildStructures() {
        for (const h of hotspots) {
            const group = structureFor(h);
            group.position.set(h.x, heightAt(h.x, h.z), h.z);
            // Face the site centre so entrances look toward the paths.
            group.rotation.y = Math.atan2(-h.x, -h.z) + Math.PI;
            group.traverse((o) => {
                if (o.isMesh) {
                    o.userData.hotspotId = h.id;
                    pickables.push(o);
                }
            });
            scene.add(group);
            hotspotGroups.set(h.id, group);
        }
    }

    function registerAnchors(heightFor) {
        for (const h of hotspots) {
            hotspotAnchors.set(h.id, new THREE.Vector3(h.x, heightFor(h) + (h.y || 0) + 4.5, h.z));
        }
    }

    // Selection ring under the focused hotspot.
    const ring = new THREE.Mesh(geo.ring, track(new THREE.MeshBasicMaterial({ color: 0xc8793f, transparent: true, opacity: 0.85, depthWrite: false })));
    ring.visible = false;
    scene.add(ring);

    // ------------------------------------------------------------ build world
    const loadingManager = new THREE.LoadingManager();
    loadingManager.onProgress = (_url, loaded, total) => callbacks.onProgress?.(total ? loaded / total : 1);

    if (config.modelUrl) {
        registerAnchors((h) => h.y || 0);
        new GLTFLoader(loadingManager).load(
            config.modelUrl,
            (gltf) => {
                gltf.scene.traverse((o) => {
                    if (o.isMesh) {
                        o.castShadow = renderer.shadowMap.enabled;
                        o.receiveShadow = true;
                        pickables.push(o);
                    }
                });
                scene.add(gltf.scene);
                callbacks.onReady?.();
            },
            (event) => event.total && callbacks.onProgress?.(event.loaded / event.total),
            () => callbacks.onError?.('model'),
        );
    } else {
        buildGround();
        buildWater();
        buildTrees();
        buildPaths();
        buildStructures();
        registerAnchors((h) => heightAt(h.x, h.z));
        callbacks.onProgress?.(1);
        queueMicrotask(() => callbacks.onReady?.());
    }

    // ------------------------------------------------------- marker overlay
    const overlay = config.overlay;
    const projected = new THREE.Vector3();
    const toCamera = new THREE.Vector3();

    function positionMarkers() {
        if (!overlay) return;
        const width = container.clientWidth;
        const height = container.clientHeight;
        for (const el of overlay.querySelectorAll('[data-hotspot-id]')) {
            const anchor = hotspotAnchors.get(el.dataset.hotspotId);
            if (!anchor) continue;
            projected.copy(anchor).project(camera);
            toCamera.subVectors(anchor, camera.position);
            const visible = projected.z < 1 && Math.abs(projected.x) < 1.1 && Math.abs(projected.y) < 1.1;
            const x = (projected.x * 0.5 + 0.5) * width;
            const y = (-projected.y * 0.5 + 0.5) * height;
            const scale = Math.max(0.7, Math.min(1.05, 60 / toCamera.length())) * (mobile ? 0.82 : 1);
            el.style.transform = `translate(-50%, -100%) translate(${x}px, ${y}px) scale(${scale})`;
            el.style.opacity = visible ? '1' : '0';
            el.style.pointerEvents = visible ? 'auto' : 'none';
            el.style.zIndex = String(1000 - Math.round(toCamera.length()));
        }
    }

    // ---------------------------------------------------------- interaction
    const raycaster = new THREE.Raycaster();
    const pointer = new THREE.Vector2();
    let downAt = null;

    function onPointerDown(e) {
        downAt = { x: e.clientX, y: e.clientY };
    }

    function onPointerUp(e) {
        if (!downAt || Math.hypot(e.clientX - downAt.x, e.clientY - downAt.y) > 6) return;
        const rect = renderer.domElement.getBoundingClientRect();
        pointer.set(((e.clientX - rect.left) / rect.width) * 2 - 1, -((e.clientY - rect.top) / rect.height) * 2 + 1);
        raycaster.setFromCamera(pointer, camera);
        const hit = raycaster.intersectObjects(pickables, false).find((i) => i.object.userData.hotspotId);
        if (hit) callbacks.onSelect?.(hit.object.userData.hotspotId);
    }

    renderer.domElement.addEventListener('pointerdown', onPointerDown);
    renderer.domElement.addEventListener('pointerup', onPointerUp);

    // Camera tween (instant when reduced motion is requested).
    let tween = null;

    function flyTo(position, target) {
        controls.autoRotate = false;
        if (reducedMotion) {
            camera.position.copy(position);
            controls.target.copy(target);
            controls.update();
            return;
        }
        tween = {
            start: performance.now(),
            duration: 1100,
            fromPos: camera.position.clone(),
            toPos: position,
            fromTarget: controls.target.clone(),
            toTarget: target,
        };
    }

    function stepTween(now) {
        if (!tween) return;
        const t = Math.min(1, (now - tween.start) / tween.duration);
        const k = 1 - Math.pow(1 - t, 3);
        camera.position.lerpVectors(tween.fromPos, tween.toPos, k);
        controls.target.lerpVectors(tween.fromTarget, tween.toTarget, k);
        if (t >= 1) tween = null;
    }

    // ------------------------------------------------------------ main loop
    let running = false;
    let visible = true;

    function frame(now) {
        stepTween(now);
        controls.update();
        if (ring.visible && !reducedMotion) ring.material.opacity = 0.55 + 0.3 * Math.sin(now / 300);
        renderer.render(scene, camera);
        positionMarkers();
    }

    function setRunning(shouldRun) {
        if (shouldRun === running) return;
        running = shouldRun;
        renderer.setAnimationLoop(shouldRun ? frame : null);
    }

    const intersection = new IntersectionObserver(([entry]) => {
        visible = entry.isIntersecting;
        setRunning(visible && !document.hidden);
    });
    intersection.observe(container);

    const onVisibility = () => setRunning(visible && !document.hidden);
    document.addEventListener('visibilitychange', onVisibility);

    const resize = new ResizeObserver(() => {
        const { clientWidth: w, clientHeight: h } = container;
        if (!w || !h) return;
        camera.aspect = w / h;
        camera.updateProjectionMatrix();
        renderer.setSize(w, h);
    });
    resize.observe(container);

    setRunning(true);

    // ------------------------------------------------------------------ API
    return {
        focus(id) {
            const anchor = hotspotAnchors.get(id);
            if (!anchor) return;
            const target = new THREE.Vector3(anchor.x, Math.max(0, anchor.y - 4.5), anchor.z);
            const away = new THREE.Vector3(anchor.x, 0, anchor.z).normalize();
            if (away.lengthSq() === 0) away.set(1, 0, 1).normalize();
            const position = target.clone().add(away.multiplyScalar(mobile ? 34 : 28)).add(new THREE.Vector3(0, mobile ? 26 : 21, 0));
            ring.position.set(target.x, target.y + 0.15, target.z);
            ring.visible = true;
            flyTo(position, target);
        },
        reset() {
            ring.visible = false;
            flyTo(home.clone(), new THREE.Vector3(0, 0, 0));
        },
        zoom(factor) {
            const dir = new THREE.Vector3().subVectors(camera.position, controls.target);
            const length = THREE.MathUtils.clamp(dir.length() * factor, controls.minDistance, controls.maxDistance);
            flyTo(controls.target.clone().add(dir.setLength(length)), controls.target.clone());
        },
        dispose() {
            setRunning(false);
            intersection.disconnect();
            resize.disconnect();
            document.removeEventListener('visibilitychange', onVisibility);
            renderer.domElement.removeEventListener('pointerdown', onPointerDown);
            renderer.domElement.removeEventListener('pointerup', onPointerUp);
            controls.dispose();
            scene.traverse((o) => {
                if (o.isMesh || o.isInstancedMesh) o.geometry?.dispose();
            });
            disposables.forEach((d) => d.dispose?.());
            renderer.dispose();
            renderer.domElement.remove();
        },
    };
}
