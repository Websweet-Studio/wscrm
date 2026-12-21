<script setup lang="ts">
/*
  Animasi piksel di background: kanvas berisi mosaic kotak kecil yang
  menyala-pudar acak. Digambar per-tick (tanpa rAF loop) supaya murah.
  Seluruh area transparan; warna mengikuti palet hijau halaman publik.

  Optimasi TBT:
  - Kanvas internal 0.5x resolusi CSS (pixelated), jadi kerja JS & raster
    4x lebih kecil namun kotak tetap tajam. Jarak antar sel dipertahankan.
  - Piksel digambar lewat satu ImageData (bukan fillRect/path per sel).
  - Timer baru jalan setelah idle, dan berhenti saat kanvas di luar
    viewport / tab tersembunyi.
*/
import { onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(defineProps<{
    /** Ukuran satu piksel dalam px CSS. */
    cell?: number;
    /** Peluang sel baru menyala per tick (0..1), relatif jumlah sel. */
    flip?: number;
    /** Tick per detik. */
    fps?: number;
}>(), {
    cell: 6,
    flip: 0.02,
    fps: 3,
});

const BUCKETS = 8;
// Dua palet (hijau tua & hijau normal) x level alpha, siap tulis RGBA.
const PAL_R = new Uint8Array(BUCKETS * 2);
const PAL_G = new Uint8Array(BUCKETS * 2);
const PAL_B = new Uint8Array(BUCKETS * 2);
const PAL_A = new Uint8Array(BUCKETS * 2);
for (let deep = 0; deep < 2; deep++) {
    const base = deep ? 0.35 : 0.22;
    for (let b = 0; b < BUCKETS; b++) {
        const idx = (deep ? BUCKETS : 0) + b;
        PAL_R[idx] = deep ? 12 : 10;
        PAL_G[idx] = deep ? 42 : 108;
        PAL_B[idx] = deep ? 31 : 77;
        PAL_A[idx] = Math.round(((b + 0.5) / BUCKETS) * base * 255);
    }
}

const canvasRef = ref<HTMLCanvasElement | null>(null);

let ctx: CanvasRenderingContext2D | null = null;
let imageData: ImageData | null = null;
let states: Float32Array = new Float32Array(0);
let cols = 0;
let rows = 0;
let timer: ReturnType<typeof setInterval> | null = null;
let observer: ResizeObserver | null = null;
let intersectionObserver: IntersectionObserver | null = null;
let idleHandle: number | null = null;
let idleTimeout: ReturnType<typeof setTimeout> | null = null;
let cssWidth = 0;
let cssHeight = 0;
let visible = false;
let idleReady = false;
let reduksiGerak = false;
let hadLit = false;

// Posisi kursor terakhir dalam koordinat kanvas; -1 saat di luar.
const mouse = { x: -1, y: -1 };
const JARI_JARI = 90; // px CSS di sekitar kursor yang bereaksi

function onMouseMove(e: PointerEvent): void {
    if (!visible) return;
    const canvas = canvasRef.value;
    if (!canvas) return;
    const rect = canvas.getBoundingClientRect();
    mouse.x = e.clientX - rect.left;
    mouse.y = e.clientY - rect.top;
    if (mouse.x < 0 || mouse.y < 0 || mouse.x > cssWidth || mouse.y > cssHeight) {
        mouse.x = -1;
        mouse.y = -1;
    }
}

function draw(): void {
    if (!ctx || !imageData) return;
    const canvas = canvasRef.value;
    if (!canvas) return;
    const data = imageData.data;
    const lw = canvas.width;
    const lh = canvas.height;
    const cell = props.cell;
    const fillSize = Math.max(1, ((cell - 2) * 0.5) | 0);
    data.fill(0);
    let lit = 0;
    for (let r = 0; r < rows; r++) {
        const rowOffset = r * cols;
        const y0 = ((r * cell + 1) * 0.5) | 0;
        for (let c = 0; c < cols; c++) {
            const a = states[rowOffset + c];
            if (a <= 0.01) continue;
            // Sebagian kecil piksel hijau tua, sisanya hijau normal.
            const deep = ((r * 31 + c * 17) % 23) === 0;
            const level = Math.min(BUCKETS - 1, (a * BUCKETS) | 0);
            const idx = (deep ? BUCKETS : 0) + level;
            const red = PAL_R[idx];
            const green = PAL_G[idx];
            const blue = PAL_B[idx];
            const alpha = PAL_A[idx];
            const x0 = ((c * cell + 1) * 0.5) | 0;
            for (let y = y0; y < y0 + fillSize && y < lh; y++) {
                let p = (y * lw + x0) * 4;
                for (let x = 0; x < fillSize && x0 + x < lw; x++, p += 4) {
                    data[p] = red;
                    data[p + 1] = green;
                    data[p + 2] = blue;
                    data[p + 3] = alpha;
                }
            }
            lit++;
        }
    }
    if (lit) {
        ctx.putImageData(imageData, 0, 0);
        hadLit = true;
    } else if (hadLit) {
        ctx.clearRect(0, 0, lw, lh);
        hadLit = false;
    }
}

function tick(): void {
    const total = cols * rows;
    if (!total) return;
    // Seluruhan bidang meluruh pelan, lalu sebagian kecil piksel menyala ulang.
    for (let i = 0; i < total; i++) {
        states[i] *= 0.88;
    }
    const nyala = Math.max(1, Math.round(total * props.flip));
    for (let n = 0; n < nyala; n++) {
        const i = (Math.random() * total) | 0;
        states[i] = 0.25 + Math.random() * 0.75;
    }

    // Piksel di sekitar kursor menyala lebih terang, meluruh mengikuti tick.
    if (mouse.x >= 0) {
        const sel = JARI_JARI / props.cell;
        const cr = Math.floor(mouse.y / props.cell);
        const cc = Math.floor(mouse.x / props.cell);
        const r1 = Math.max(0, cr - Math.ceil(sel));
        const r2 = Math.min(rows - 1, cr + Math.ceil(sel));
        const c1 = Math.max(0, cc - Math.ceil(sel));
        const c2 = Math.min(cols - 1, cc + Math.ceil(sel));
        for (let r = r1; r <= r2; r++) {
            for (let c = c1; c <= c2; c++) {
                const jarak = Math.hypot((r - cr) * props.cell, (c - cc) * props.cell);
                if (jarak > JARI_JARI) continue;
                const kuat = 1 - jarak / JARI_JARI;
                const i = r * cols + c;
                if (Math.random() < kuat * 0.85) {
                    states[i] = Math.max(states[i], 0.35 + kuat * 0.65 * Math.random());
                }
            }
        }
    }
    draw();
}

function resize(): void {
    const canvas = canvasRef.value;
    if (!canvas) return;
    const parent = canvas.parentElement;
    if (!parent) return;
    const w = parent.clientWidth;
    const h = parent.clientHeight;
    if (!w || !h) return;
    if (ctx && w === cssWidth && h === cssHeight) return;
    cssWidth = w;
    cssHeight = h;

    canvas.width = Math.max(1, Math.ceil(cssWidth / 2));
    canvas.height = Math.max(1, Math.ceil(cssHeight / 2));
    canvas.style.width = `${cssWidth}px`;
    canvas.style.height = `${cssHeight}px`;
    ctx = canvas.getContext('2d');
    imageData = ctx ? ctx.createImageData(canvas.width, canvas.height) : null;
    hadLit = false;

    cols = Math.ceil(cssWidth / props.cell);
    rows = Math.ceil(cssHeight / props.cell);
    states = new Float32Array(cols * rows);
    draw();
}

function syncTimer(): void {
    const shouldRun = idleReady && visible && !reduksiGerak && !document.hidden;
    if (shouldRun && !timer) {
        timer = setInterval(tick, 1000 / props.fps);
    } else if (!shouldRun && timer) {
        clearInterval(timer);
        timer = null;
    }
}

onMounted(() => {
    resize();
    window.addEventListener('pointermove', onMouseMove, { passive: true });
    reduksiGerak = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

    const canvas = canvasRef.value;
    if (canvas) {
        intersectionObserver = new IntersectionObserver((entries) => {
            visible = entries.some((e) => e.isIntersecting);
            if (!visible) {
                mouse.x = -1;
                mouse.y = -1;
            }
            syncTimer();
        });
        intersectionObserver.observe(canvas);
    }

    if (!reduksiGerak) {
        const markIdle = () => {
            idleHandle = null;
            idleTimeout = null;
            idleReady = true;
            syncTimer();
        };
        // Jangan tambah kerja di task hidrasi kritikal.
        const w = window as unknown as { requestIdleCallback?: (cb: () => void, opts?: { timeout: number }) => number; cancelIdleCallback?: (id: number) => void };
        if (typeof w.requestIdleCallback === 'function') {
            idleHandle = w.requestIdleCallback(markIdle, { timeout: 1500 });
        } else {
            idleTimeout = setTimeout(markIdle, 400);
        }
        document.addEventListener('visibilitychange', syncTimer);
    }

    observer = new ResizeObserver(resize);
    if (canvas?.parentElement) {
        observer.observe(canvas.parentElement);
    }
});

onBeforeUnmount(() => {
    if (timer) clearInterval(timer);
    if (idleTimeout) clearTimeout(idleTimeout);
    const w = window as unknown as { cancelIdleCallback?: (id: number) => void };
    if (idleHandle !== null && typeof w.cancelIdleCallback === 'function') {
        w.cancelIdleCallback(idleHandle);
    }
    observer?.disconnect();
    intersectionObserver?.disconnect();
    document.removeEventListener('visibilitychange', syncTimer);
    window.removeEventListener('pointermove', onMouseMove);
});
</script>

<template>
    <canvas
        ref="canvasRef"
        aria-hidden="true"
        class="pointer-events-none absolute inset-0"
        :data-pixel-field="cell"
        :data-pixel-fps="fps"
        :data-pixel-flip="flip"
        style="
            image-rendering: pixelated;
            mask-image: linear-gradient(to bottom, black 55%, transparent 96%);
            -webkit-mask-image: linear-gradient(to bottom, black 55%, transparent 96%);
        "
    ></canvas>
</template>
