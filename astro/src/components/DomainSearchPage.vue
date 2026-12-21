<script setup lang="ts">
import PixelField from '@/components/PixelField.vue';
import CustomerPublicLayout from '@/layouts/CustomerPublicLayout.vue';
import { formatPrice } from '@/lib/utils';
import { Check, Search, X } from 'lucide-vue-next';
import { computed, onMounted, provide, ref } from 'vue';
import { PAGE_KEY } from '../shims/inertia';

interface DomainPriceItem {
    id: number;
    extension: string;
    selling_price: number | string;
    renewal_price_with_tax: number | string;
    is_active?: boolean;
}

const props = defineProps<{
    page: Record<string, any>;
    domainPrices: DomainPriceItem[];
}>();

provide(PAGE_KEY, props.page);

const branding = computed<Record<string, any>>(() => props.page.props?.brandingSettings || {});
const priceList = ref<DomainPriceItem[]>(props.domainPrices || []);
const requestedDomain = ref('');
const domain = ref('');
const newSearch = ref('');
const loading = ref(false);
const availabilityResults = ref<Record<string, any>>({});

const normExtension = (value?: string) => (value || '').trim().replace(/^\./, '').toLowerCase();

const priceFor = (extension: string): DomainPriceItem | undefined => {
    const bare = normExtension(extension);
    return priceList.value.find((item) => normExtension(item.extension) === bare);
};

const bareExtension = (fullDomain: string) => {
    const parts = fullDomain.split('.');
    return parts.length > 1 ? parts.slice(1).join('.') : fullDomain;
};

const hasil = computed(() =>
    Object.entries(availabilityResults.value).map(([fullDomain, result]) => {
        const extension = bareExtension(fullDomain);
        const price = priceFor(extension);
        return {
            fullDomain,
            extension,
            tersedia: Boolean(result?.success && result?.available),
            belumDiketahui: !result?.success,
            perkiraan: Boolean(result?.fallback),
            harga: price?.selling_price ?? 0,
            perpanjangan: price?.renewal_price_with_tax ?? 0,
        };
    }),
);

const jumlahTersedia = computed(() => hasil.value.filter((item) => item.tersedia).length);
const punyaHarga = (extension: string) => priceFor(extension) !== undefined;

const waLink = (fullDomain: string) => {
    const raw = branding.value.company_whatsapp || '';
    const phone = String(raw).replace(/[^\d]/g, '');
    if (!phone) return '';
    return `https://wa.me/${phone}?text=${encodeURIComponent(`Halo, saya ingin daftarkan domain ${fullDomain}.`)}`;
};

onMounted(async () => {
    const query = (new URLSearchParams(window.location.search).get('domain') || '').trim();
    if (!query) return;

    requestedDomain.value = query;
    newSearch.value = query;
    const parts = query.split('.');
    domain.value = parts.length > 1 ? parts.slice(0, -1).join('.') : query;
    loading.value = true;

    try {
        const response = await fetch(`/api/public/domains/search?domain=${encodeURIComponent(query)}`, {
            headers: { Accept: 'application/json' },
        });
        if (!response.ok) throw new Error(`HTTP ${response.status}`);
        const payload = await response.json();
        requestedDomain.value = payload.requestedDomain || query;
        domain.value = payload.domain || domain.value;
        availabilityResults.value = payload.availabilityResults || {};
        if (Array.isArray(payload.domainPrices) && payload.domainPrices.length > 0) {
            priceList.value = payload.domainPrices;
        }
    } catch {
        availabilityResults.value = {};
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <CustomerPublicLayout title="Cek Ketersediaan Domain">
        <section class="kcontainer pixel-ui domains-page pt-10 pb-16 md:pt-14 md:pb-24">
            <div class="kcard relative overflow-hidden">
                <PixelField class="absolute inset-0" :cell="8" :fps="2" />
                <div class="relative px-6 py-10 sm:px-10 sm:py-14">
                    <div class="max-w-2xl">
                        <h1 v-if="loading" class="text-3xl sm:text-4xl md:text-[2.75rem] md:leading-[1.1]">
                            Mengecek {{ requestedDomain }}…
                        </h1>
                        <h1 v-else-if="requestedDomain && hasil.length" class="text-3xl sm:text-4xl md:text-[2.75rem] md:leading-[1.1]">
                            <template v-if="jumlahTersedia > 0">{{ domain }} masih bisa dipakai.</template>
                            <template v-else>Belum ada yang tersedia untuk {{ domain }}.</template>
                        </h1>
                        <h1 v-else-if="requestedDomain" class="text-3xl sm:text-4xl md:text-[2.75rem] md:leading-[1.1]">
                            Belum ada yang tersedia untuk {{ domain }}.
                        </h1>
                        <h1 v-else class="text-4xl sm:text-5xl md:text-[3.25rem] md:leading-[1.08]">
                            Cek ketersediaan nama domain.
                        </h1>

                        <p v-if="requestedDomain && !loading && hasil.length" class="knum mt-3 text-base" style="color: var(--kpub-muted);">
                            {{ hasil.length }} ekstensi dicek · {{ jumlahTersedia }} tersedia
                        </p>
                        <p v-else class="mt-4 text-base sm:text-lg" style="color: var(--kpub-muted);">
                            Ketik nama yang Anda inginkan, kami cek ketersediaannya di semua ekstensi sekaligus. Harga registrasi dan perpanjangan sama-sama tertera.
                        </p>
                    </div>

                    <form method="get" action="/domains/search" class="mt-8 flex max-w-2xl flex-col gap-2 sm:flex-row">
                        <label for="domain-search" class="sr-only">Nama domain</label>
                        <div class="relative flex-1">
                            <Search class="pointer-events-none absolute top-1/2 left-4 h-4 w-4 -translate-y-1/2" style="color: var(--kpub-faint);" />
                            <input
                                id="domain-search"
                                name="domain"
                                v-model="newSearch"
                                type="text"
                                inputmode="url"
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="namawebsiteanda.com"
                                class="kfield kfield-icon"
                            />
                        </div>
                        <button type="submit" class="kbtn kbtn-primary shrink-0">
                            {{ requestedDomain ? 'Cari lagi' : 'Cek ketersediaan' }}
                        </button>
                    </form>
                </div>
            </div>

            <div v-if="!loading && requestedDomain && hasil.length" class="kcard mt-10 overflow-hidden">
                <div
                    v-for="item in hasil"
                    :key="item.fullDomain"
                    class="flex flex-col gap-3 border-b px-6 py-5 last:border-b-0 sm:flex-row sm:items-center sm:justify-between"
                    style="border-color: var(--kpub-line);"
                >
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="truncate text-base font-medium">{{ item.fullDomain }}</span>
                            <span
                                v-if="item.tersedia"
                                class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium"
                                style="background-color: var(--kpub-green-soft); color: var(--kpub-green);"
                            >
                                <Check class="h-3 w-3" />
                                Tersedia
                            </span>
                            <span
                                v-else-if="item.belumDiketahui"
                                class="px-2 py-0.5 text-[11px] font-medium"
                                style="background-color: #f2f1ec; color: #6b6257;"
                            >Gagal dicek</span>
                            <span
                                v-else
                                class="inline-flex items-center gap-1 px-2 py-0.5 text-[11px] font-medium"
                                style="background-color: #f4f4f4; color: #585856;"
                            >
                                <X class="h-3 w-3" />
                                Sudah terdaftar
                            </span>
                        </div>
                        <p v-if="item.perkiraan" class="mt-1 text-xs" style="color: var(--kpub-amber);">
                            Hasil perkiraan — ketersediaan belum dikonfirmasi registrar.
                        </p>
                        <p v-else-if="!punyaHarga(item.extension)" class="mt-1 text-xs" style="color: var(--kpub-muted);">
                            Ekstensi ini belum kami jual — tanyakan lewat WhatsApp.
                        </p>
                    </div>

                    <div class="flex items-center justify-between gap-6 sm:justify-end">
                        <div v-if="item.tersedia && punyaHarga(item.extension)" class="knum text-right">
                            <div class="text-base font-medium">{{ formatPrice(item.harga) }}</div>
                            <div class="text-xs" style="color: var(--kpub-muted);">perpanjangan {{ formatPrice(item.perpanjangan) }}</div>
                        </div>
                        <a
                            v-if="item.tersedia && waLink(item.fullDomain)"
                            :href="waLink(item.fullDomain)"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="kbtn kbtn-primary !px-4 !py-2 !text-xs"
                        >Pesan</a>
                        <span v-else-if="!item.tersedia" class="text-xs" style="color: var(--kpub-faint);">tidak bisa dipesan</span>
                    </div>
                </div>
            </div>

            <div v-else-if="loading" class="kcard mt-10 p-10 text-center">
                <h2 class="text-xl">Sedang mengecek ketersediaan…</h2>
                <p class="mt-2 text-sm" style="color: var(--kpub-muted);">
                    Kami sedang menghubungi registrar untuk {{ requestedDomain }}.
                </p>
            </div>

            <div v-else-if="requestedDomain" class="kcard mt-10 p-10 text-center">
                <h2 class="text-xl">Pengecekan tidak tersedia</h2>
                <p class="mt-2 text-sm" style="color: var(--kpub-muted);">
                    Layanan cek domain sedang tidak merespons. Coba lagi sebentar, atau hubungi kami lewat WhatsApp.
                </p>
            </div>

            <div class="mt-10 grid gap-x-8 gap-y-4 border-t pt-8 text-sm sm:grid-cols-2" style="border-color: var(--kpub-line); color: var(--kpub-muted);">
                <div>
                    <p class="font-medium" style="color: var(--kpub-ink);">Nama sudah dipakai?</p>
                    <p class="mt-1">Coba tambahkan kata di depan atau belakang, ubah akhiran, atau pakai ekstensi lain seperti .id dan .my.id.</p>
                </div>
                <div>
                    <p class="font-medium" style="color: var(--kpub-ink);">Butuh nama yang persis?</p>
                    <p class="mt-1">Domain premium bisa dibeli dari pemiliknya lewat jalur khusus. Hubungi kami kalau namanya penting untuk merek Anda.</p>
                </div>
            </div>

            <div class="mt-8 flex flex-col gap-2 sm:flex-row">
                <a href="/domains" class="kbtn kbtn-outline">Lihat semua ekstensi</a>
                <a href="/hosting" class="kbtn kbtn-ghost">Lihat paket hosting</a>
            </div>
        </section>
    </CustomerPublicLayout>
</template>

<style scoped>
.domains-page h1,
.domains-page h2,
.domains-page h3 {
    font-family: var(--kpub-display);
    font-weight: 400;
    letter-spacing: -0.02em;
    line-height: 1.1;
}

.domains-page .kcard,
.domains-page .kfield {
    border-radius: 0;
}

.domains-page .kbtn {
    border-radius: 0;
    clip-path: polygon(
        0 8px, 4px 8px, 4px 4px, 8px 4px, 8px 0,
        calc(100% - 8px) 0, calc(100% - 8px) 4px, calc(100% - 4px) 4px, calc(100% - 4px) 8px, 100% 8px,
        100% calc(100% - 8px), calc(100% - 4px) calc(100% - 8px), calc(100% - 4px) calc(100% - 4px), calc(100% - 8px) calc(100% - 4px), calc(100% - 8px) 100%,
        8px 100%, 8px calc(100% - 4px), 4px calc(100% - 4px), 4px calc(100% - 8px), 0 calc(100% - 8px)
    );
}
</style>
