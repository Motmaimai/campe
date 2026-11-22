import fs from 'node:fs/promises';
import * as THREE from 'three';
import { GLTFExporter } from 'three/addons/exporters/GLTFExporter.js';
import { mergeGeometries } from 'three/addons/utils/BufferGeometryUtils.js';

// GLTFExporter reads its Blob through the browser FileReader API.
globalThis.FileReader = class {
    async readAsArrayBuffer(blob) {
        this.result = await blob.arrayBuffer();
        this.onloadend?.();
    }
};

const scene = new THREE.Scene();
scene.name = 'Campe Hải Hòa · PA-05';
const batches = new Map();
const palette = {
    gravel: '#b9ab8b', grass: '#75864c', paving: '#d8c6a7', edge: '#998677',
    red: '#843d32', trim: '#4d342b', cream: '#e8d6b9', steel: '#373c3a',
    wood: '#ab744c', glass: '#668b84', leaf: '#566943', leafLight: '#7c9357',
};
const position = (x, y, z) => new THREE.Vector3(x - 9, y, z - 22.5);

function add(geometry, color, x, y, z, rotation = new THREE.Euler()) {
    const matrix = new THREE.Matrix4().compose(
        position(x, y, z),
        new THREE.Quaternion().setFromEuler(rotation),
        new THREE.Vector3(1, 1, 1),
    );
    geometry.applyMatrix4(matrix);
    const items = batches.get(color) ?? [];
    items.push(geometry.index ? geometry.toNonIndexed() : geometry);
    batches.set(color, items);
}

function box(x, y, z, width, height, length, color, rotation = new THREE.Euler()) {
    add(new THREE.BoxGeometry(width, height, length), color, x, y, z, rotation);
}

function slab(x, z, width, length, color, height = 0.12) {
    box(x + width / 2, height / 2, z + length / 2, width, height, length, color);
}

function gable(x, z, width, length, eave, peak, color) {
    const run = width / 2;
    const rise = peak - eave;
    const angle = Math.atan2(rise, run);
    const slope = Math.hypot(run, rise) + 0.18;
    for (const side of [-1, 1]) {
        box(x + run + side * run / 2, (eave + peak) / 2, z + length / 2,
            slope, 0.13, length + 0.25, color, new THREE.Euler(0, 0, -side * angle));
    }
}

function table(x, z) {
    add(new THREE.CylinderGeometry(0.46, 0.46, 0.08, 12), 'wood', x, 0.79, z);
    add(new THREE.CylinderGeometry(0.05, 0.09, 0.72, 8), 'trim', x, 0.38, z);
    for (const side of [-1, 1]) {
        box(x + side * 0.67, 0.44, z, 0.34, 0.10, 0.35, 'leaf');
        box(x + side * 0.80, 0.62, z, 0.07, 0.42, 0.35, 'wood');
        box(x + side * 0.67, 0.23, z, 0.08, 0.44, 0.10, 'trim');
    }
}

slab(0, 0, 18, 45, 'grass', 0.04);
slab(-2, -2, 22, 49, 'gravel', 0.02);
slab(7.65, 6, 2.7, 39, 'edge', 0.055);
for (let row = 0; row < 78; row++) {
    for (let col = 0; col < 5; col++) {
        slab(7.75 + col * 0.5, 6 + row * 0.5, 0.5, 0.5, (row + col) % 2 ? 'grass' : 'paving', 0.065);
    }
}
slab(7.75, 40, 2.5, 5, 'paving', 0.075);
slab(0, 0, 18, 6, 'paving', 0.09);

// Rear service block: WC Nam, WC Nữ and bar share the existing red shell.
box(4.5, 1.35, 1.5, 9, 2.7, 3, 'red');
box(4.5, 2.84, 1.5, 9.25, 0.16, 3.25, 'red');
for (const x of [0.75, 2.25]) box(x, 1.03, 3.02, 0.75, 1.95, 0.08, 'trim');
box(6.1, 1.61, 3.03, 4.8, 0.92, 0.09, 'trim');
box(6.1, 1.14, 3.22, 5.1, 0.12, 0.48, 'wood');

// Open 9 × 6 m seating shelter and its low boundary.
box(13.5, 3.51, 3, 9.15, 0.14, 6.12, 'red', new THREE.Euler(-0.1, 0, 0));
for (const x of [9.1, 12.1, 15.1, 17.9]) {
    for (const z of [0.1, 5.9]) box(x, 1.7, z, 0.13, 3.4, 0.13, 'red');
}
box(13.5, 0.43, 0.12, 9, 0.8, 0.16, 'cream');
box(17.9, 0.43, 3, 0.16, 0.8, 6, 'cream');
for (const x of [10.5, 16.5]) box(x, 0.43, 5.9, 3, 0.8, 0.16, 'cream');
for (const x of [10.8, 13.5, 16.2]) table(x, 3.4);

// A-frame café lounge (aligned along the plot, 6 × 12 m).
slab(0.75, 9, 6, 12, 'paving');
gable(0.75, 9, 6, 12, 0.28, 4, 'cream');
for (const z of [9.1, 13.1, 17.1, 20.9]) {
    gable(0.75, z, 6, 0.05, 0.28, 3.91, 'trim');
}
for (const z of [11, 15, 19]) {
    table(2.55, z);
    table(5.05, z);
}

// Four 6 × 3 m bungalow shells with 1 m verandas.
for (const z of [11, 18, 25, 32]) {
    slab(11.25, z, 6, 4, 'wood');
    box(14.25, 1.28, z + 1.5, 6, 2.32, 3, 'cream');
    // Rotate the north–south ridge geometry to run along the 6 m wall.
    for (const side of [-1, 1]) {
        box(14.25, 2.87, z + 1.5 + side * 0.75, 6.3, 0.12, 1.94,
            'steel', new THREE.Euler(side * 0.55, 0, 0));
    }
    box(13.55, 1.31, z + 3.02, 1.25, 2.0, 0.06, 'glass');
    box(15.8, 1.43, z + 3.02, 1.45, 1.02, 0.06, 'glass');
    slab(10.25, z + 3.2, 1, 0.65, 'paving', 0.07);
}

for (const x of [0.28, 17.72]) {
    for (const z of [8, 14, 20, 26, 32, 38, 43]) {
        add(new THREE.CylinderGeometry(0.1, 0.16, 2.2, 7), 'trim', x, 1.1, z);
        add(new THREE.IcosahedronGeometry(0.98, 1), z % 3 ? 'leaf' : 'leafLight', x, 2.5, z);
    }
}
for (const x of [7.52, 10.48]) {
    for (const z of [8, 14, 20, 26, 32, 38]) {
        box(x, 0.57, z, 0.08, 1.13, 0.08, 'trim');
        box(x, 1.16, z, 0.16, 0.14, 0.16, 'cream');
    }
}
for (const x of [7.4, 10.6]) box(x, 1.5, 43.9, 0.18, 3, 0.18, 'wood');
box(9, 2.76, 43.9, 3.35, 0.35, 0.18, 'wood');

for (const [color, geometries] of batches) {
    const geometry = mergeGeometries(geometries);
    const mesh = new THREE.Mesh(geometry, new THREE.MeshStandardMaterial({ color: palette[color], roughness: 0.87 }));
    mesh.name = color;
    scene.add(mesh);
}

const glb = await new GLTFExporter().parseAsync(scene, { binary: true });
await fs.writeFile(new URL('./campe-hai-hoa-pa05.glb', import.meta.url), Buffer.from(glb));
