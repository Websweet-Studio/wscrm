/*
  Interaktivitas ringan untuk halaman publik yang di-render statis (SSR)
  tanpa hidrasi Vue/Inertia. Sengaja tanpa dependensi agar bundle < 5 KB:
  menu mobile, logout, berbagi/salin tautan, filter hosting/domain, dan
  animasi PixelField.
*/

function initPublicPages(): void {
    // Halaman yang dihidrasi Vue menangani menu, canvas, dan interaksi sendiri.
    if (document.body?.hasAttribute('data-hydrated-page')) return;

    initMobileMenu();
    initLogout();
    initShareAndCopy();
    initHostingPage();
    initDomainsPage();
    initPixelFields();
}

/* ------------------------------- Menu mobile ------------------------------ */

function initMobileMenu(): void {
    const toggle = document.querySelector<HTMLButtonElement>('[data-public-menu-toggle]');
    const panel = document.querySelector<HTMLElement>('[data-public-mobile-menu]');
    if (!toggle || !panel) return;

    const setOpen = (open: boolean) => {
        panel.hidden = !open;
        toggle.setAttribute('aria-expanded', String(open));
        toggle.setAttribute('aria-label', open ? 'Tutup menu' : 'Buka menu');
        toggle.querySelectorAll<HTMLElement>('[data-public-menu-icon]').forEach((icon) => {
            const active = open === (icon.dataset.publicMenuIcon === 'close');
            icon.hidden = !active;
        });
        document.body.style.overflow = open ? 'hidden' : '';
    };

    toggle.addEventListener('click', () => setOpen(panel.hidden));
    panel.addEventListener('click', (event) => {
        const link = (event.target as Element | null)?.closest('a');
        if (link) setOpen(false);
    });
}

/* --------------------------------- Logout --------------------------------- */

function csrfToken(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content || '';
}

function initLogout(): void {
    document.addEventListener('click', (event) => {
        const button = (event.target as Element | null)?.closest<HTMLElement>('[data-logout-url]');
        if (!button) return;
        const url = button.dataset.logoutUrl;
        if (!url) return;
        event.preventDefault();
        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'X-CSRF-TOKEN': csrfToken(),
                'X-Requested-With': 'XMLHttpRequest',
                Accept: 'text/html',
            },
        })
            .then(() => {
                window.location.href = '/';
            })
            .catch(() => {
                button.removeAttribute('disabled');
            });
    });
}

/* ----------------------------- Bagikan & salin ---------------------------- */

function initShareAndCopy(): void {
    document.addEventListener('click', (event) => {
        const target = event.target as Element | null;
        if (!target) return;

        const shareButton = target.closest<HTMLElement>('[data-share-platform]');
        if (shareButton) {
            const platform = shareButton.dataset.sharePlatform;
            const url = encodeURIComponent(window.location.href);
            const title = encodeURIComponent(
                document.querySelector<HTMLMetaElement>('meta[property="og:title"]')?.content || document.title,
            );
            const targets: Record<string, string> = {
                facebook: `https://www.facebook.com/sharer/sharer.php?u=${url}`,
                twitter: `https://twitter.com/intent/tweet?url=${url}&text=${title}`,
                linkedin: `https://www.linkedin.com/sharing/share-offsite/?url=${url}`,
            };
            if (platform && targets[platform]) {
                window.open(targets[platform], '_blank', 'width=600,height=400');
            }
            return;
        }

        const copyButton = target.closest<HTMLElement>('[data-public-copy]');
        if (copyButton) {
            navigator.clipboard
                ?.writeText(window.location.href)
                .then(() => {
                    copyButton.style.color = 'var(--kpub-green)';
                    setTimeout(() => {
                        copyButton.style.color = '';
                    }, 1800);
                })
                .catch(() => {});
        }
    });
}

/* ----------------------------- Hosting filter ----------------------------- */

function initHostingPage(): void {
    const root = document.querySelector<HTMLElement>('[data-hosting-page]');
    if (!root) return;

    const rows = Array.from(root.querySelectorAll<HTMLTableRowElement>('tr[data-plan-type]'));
    const tabs = Array.from(root.querySelectorAll<HTMLButtonElement>('[data-hosting-tab]'));
    const subWrap = root.querySelector<HTMLElement>('[data-vps-sub-wrap]');
    const subButtons = Array.from(root.querySelectorAll<HTMLButtonElement>('button[data-vps-sub]'));
    const searchInput = root.querySelector<HTMLInputElement>('[data-hosting-search]');
    const countEl = root.querySelector<HTMLElement>('[data-hosting-count]');
    const tableWrap = root.querySelector<HTMLElement>('[data-hosting-table]');
    const emptyEl = root.querySelector<HTMLElement>('[data-hosting-empty]');
    const emptyText = root.querySelector<HTMLElement>('[data-hosting-empty-text]');

    let activeTab = root.dataset.hostingInitialTab === 'vps' ? 'vps' : 'hosting';
    let activeSub = '';

    const apply = () => {
        const query = (searchInput?.value || '').trim().toLowerCase();
        let visible = 0;

        for (const row of rows) {
            const name = (row.dataset.planName || '').toLowerCase();
            const type = row.dataset.planType || '';
            const subs = (row.dataset.planVpsSub || '').split(' ').filter(Boolean);
            const matches = (!query || name.includes(query)) && type === activeTab && (activeTab !== 'vps' || !activeSub || subs.includes(activeSub));
            row.hidden = !matches;
            if (matches) visible++;
        }

        for (const button of tabs) {
            const active = button.dataset.hostingTab === activeTab;
            button.style.backgroundColor = active ? '#ffffff' : 'transparent';
            button.style.color = active ? 'var(--kpub-ink)' : 'var(--kpub-muted)';
        }

        if (subWrap) subWrap.hidden = activeTab !== 'vps';
        for (const button of subButtons) {
            const active = (button.dataset.vpsSub || '') === activeSub;
            button.style.borderColor = active ? 'var(--kpub-ink)' : '';
            button.style.fontWeight = active ? '600' : '';
        }

        if (countEl) {
            countEl.textContent = `${visible} paket · harga per ${activeTab === 'vps' ? 'periode sewa' : 'periode tagihan'}, belum termasuk PPN bila berlaku`;
        }
        if (tableWrap) tableWrap.hidden = visible === 0;
        if (emptyEl) emptyEl.hidden = visible > 0;
        if (emptyText) {
            emptyText.textContent = query
                ? 'Coba kata kunci lain, atau kosongkan pencarian.'
                : 'Belum ada paket aktif untuk kategori ini.';
        }
    };

    for (const button of tabs) {
        button.addEventListener('click', () => {
            activeTab = button.dataset.hostingTab === 'vps' ? 'vps' : 'hosting';
            activeSub = '';
            apply();
        });
    }
    for (const button of subButtons) {
        button.addEventListener('click', () => {
            activeSub = button.dataset.vpsSub || '';
            apply();
        });
    }
    searchInput?.addEventListener('input', apply);
    apply();
}

/* ------------------------------ Domains filter ----------------------------- */

function initDomainsPage(): void {
    const root = document.querySelector<HTMLElement>('[data-domains-page]');
    if (!root) return;

    const input = document.querySelector<HTMLInputElement>('[data-domains-filter]');
    const rows = Array.from(document.querySelectorAll<HTMLTableRowElement>('tr[data-domain-ext]'));
    const countEl = document.querySelector<HTMLElement>('[data-domains-count]');
    const tableWrap = document.querySelector<HTMLElement>('[data-domains-table]');
    const emptyEl = document.querySelector<HTMLElement>('[data-domains-empty]');
    const emptyText = document.querySelector<HTMLElement>('[data-domains-empty-text]');

    const apply = () => {
        const query = (input?.value || '').trim().toLowerCase();
        let visible = 0;
        for (const row of rows) {
            const matches = !query || (row.dataset.domainExt || '').includes(query);
            row.hidden = !matches;
            if (matches) visible++;
        }
        if (countEl) countEl.textContent = `${visible} ekstensi · harga per tahun`;
        if (tableWrap) tableWrap.hidden = visible === 0;
        if (emptyEl) emptyEl.hidden = visible > 0;
        if (emptyText) {
            emptyText.textContent = query ? 'Coba kata kunci lain, atau lihat seluruh daftar.' : 'Belum ada ekstensi domain yang aktif.';
        }
    };

    input?.addEventListener('input', apply);
    apply();
}

/* ------------------------------- PixelField ------------------------------- */

const PIX_BUCKETS = 8;
const PIX_R = new Uint8Array(PIX_BUCKETS * 2);
const PIX_G = new Uint8Array(PIX_BUCKETS * 2);
const PIX_B = new Uint8Array(PIX_BUCKETS * 2);
const PIX_A = new Uint8Array(PIX_BUCKETS * 2);
for (let deep = 0; deep < 2; deep++) {
    const base = deep ? 0.35 : 0.22;
    for (let b = 0; b < PIX_BUCKETS; b++) {
        const idx = (deep ? PIX_BUCKETS : 0) + b;
        PIX_R[idx] = deep ? 12 : 10;
        PIX_G[idx] = deep ? 42 : 108;
        PIX_B[idx] = deep ? 31 : 77;
        PIX_A[idx] = Math.round(((b + 0.5) / PIX_BUCKETS) * base * 255);
    }
}

function initPixelFields(): void {
    const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    document.querySelectorAll<HTMLCanvasElement>('canvas[data-pixel-field]').forEach((canvas) => {
        initPixelField(canvas, reduced);
    });
}

function initPixelField(canvas: HTMLCanvasElement, reduced: boolean): void {
    const parent = canvas.parentElement;
    if (!parent) return;

    const cell = parseFloat(canvas.dataset.pixelField || '8') || 8;
    const fps = parseFloat(canvas.dataset.pixelFps || '2') || 2;
    const flip = parseFloat(canvas.dataset.pixelFlip || '0.02') || 0.02;
    const radius = 90;

    let ctx: CanvasRenderingContext2D | null = null;
    let imageData: ImageData | null = null;
    let states = new Float32Array(0);
    let cols = 0;
    let rows = 0;
    let timer: ReturnType<typeof setInterval> | null = null;
    let cssWidth = 0;
    let cssHeight = 0;
    let visible = false;
    let idleReady = false;
    let hadLit = false;
    const mouse = { x: -1, y: -1 };

    const draw = () => {
        if (!ctx || !imageData) return;
        const data = imageData.data;
        const lw = canvas.width;
        const lh = canvas.height;
        const fillSize = Math.max(1, ((cell - 2) * 0.5) | 0);
        data.fill(0);
        let lit = 0;
        for (let r = 0; r < rows; r++) {
            const rowOffset = r * cols;
            const y0 = ((r * cell + 1) * 0.5) | 0;
            for (let c = 0; c < cols; c++) {
                const a = states[rowOffset + c];
                if (a <= 0.01) continue;
                const deep = ((r * 31 + c * 17) % 23) === 0;
                const level = Math.min(PIX_BUCKETS - 1, (a * PIX_BUCKETS) | 0);
                const idx = (deep ? PIX_BUCKETS : 0) + level;
                const red = PIX_R[idx];
                const green = PIX_G[idx];
                const blue = PIX_B[idx];
                const alpha = PIX_A[idx];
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
    };

    const tick = () => {
        const total = cols * rows;
        if (!total) return;
        for (let i = 0; i < total; i++) states[i] *= 0.88;
        const nyala = Math.max(1, Math.round(total * flip));
        for (let n = 0; n < nyala; n++) {
            const i = (Math.random() * total) | 0;
            states[i] = 0.25 + Math.random() * 0.75;
        }
        if (mouse.x >= 0) {
            const sel = radius / cell;
            const cr = Math.floor(mouse.y / cell);
            const cc = Math.floor(mouse.x / cell);
            const r1 = Math.max(0, cr - Math.ceil(sel));
            const r2 = Math.min(rows - 1, cr + Math.ceil(sel));
            const c1 = Math.max(0, cc - Math.ceil(sel));
            const c2 = Math.min(cols - 1, cc + Math.ceil(sel));
            for (let r = r1; r <= r2; r++) {
                for (let c = c1; c <= c2; c++) {
                    const jarak = Math.hypot((r - cr) * cell, (c - cc) * cell);
                    if (jarak > radius) continue;
                    const kuat = 1 - jarak / radius;
                    const i = r * cols + c;
                    if (Math.random() < kuat * 0.85) {
                        states[i] = Math.max(states[i], 0.35 + kuat * 0.65 * Math.random());
                    }
                }
            }
        }
        draw();
    };

    const syncTimer = () => {
        const shouldRun = idleReady && visible && !reduced && !document.hidden;
        if (shouldRun && !timer) {
            timer = setInterval(tick, 1000 / fps);
        } else if (!shouldRun && timer) {
            clearInterval(timer);
            timer = null;
        }
    };

    const resize = () => {
        const w = parent.clientWidth;
        const h = parent.clientHeight;
        if (!w || !h) return;
        if (ctx && w === cssWidth && h === cssHeight) return;
        cssWidth = w;
        cssHeight = h;
        canvas.width = Math.max(1, Math.ceil(w / 2));
        canvas.height = Math.max(1, Math.ceil(h / 2));
        canvas.style.width = `${w}px`;
        canvas.style.height = `${h}px`;
        ctx = canvas.getContext('2d');
        imageData = ctx ? ctx.createImageData(canvas.width, canvas.height) : null;
        hadLit = false;
        cols = Math.ceil(w / cell);
        rows = Math.ceil(h / cell);
        states = new Float32Array(cols * rows);
        draw();
    };

    resize();
    window.addEventListener(
        'pointermove',
        (event) => {
            if (!visible) return;
            const rect = canvas.getBoundingClientRect();
            mouse.x = event.clientX - rect.left;
            mouse.y = event.clientY - rect.top;
            if (mouse.x < 0 || mouse.y < 0 || mouse.x > cssWidth || mouse.y > cssHeight) {
                mouse.x = -1;
                mouse.y = -1;
            }
        },
        { passive: true },
    );

    new IntersectionObserver((entries) => {
        visible = entries.some((entry) => entry.isIntersecting);
        if (!visible) {
            mouse.x = -1;
            mouse.y = -1;
        }
        syncTimer();
    }).observe(canvas);

    if (!reduced) {
        const markIdle = () => {
            idleReady = true;
            syncTimer();
        };
        const w = window as unknown as {
            requestIdleCallback?: (cb: () => void, opts?: { timeout: number }) => number;
        };
        if (typeof w.requestIdleCallback === 'function') {
            w.requestIdleCallback(markIdle, { timeout: 1500 });
        } else {
            setTimeout(markIdle, 400);
        }
        document.addEventListener('visibilitychange', syncTimer);
    }

    new ResizeObserver(resize).observe(parent);
}

if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initPublicPages, { once: true });
} else {
    initPublicPages();
}
