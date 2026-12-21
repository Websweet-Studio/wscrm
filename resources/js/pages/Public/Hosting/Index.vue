<script setup lang="ts">
import PixelField from '@/components/PixelField.vue';
import CustomerPublicLayout from '@/layouts/CustomerPublicLayout.vue';
import { formatPrice, getHostingPlanFinalPrice } from '@/lib/utils';
import { Link, usePage } from '@inertiajs/vue3';
import { Check, Search } from 'lucide-vue-next';
import { computed, ref } from 'vue';

interface HostingPlan {
    id: number;
    plan_name: string;
    service_type: string;
    billing_period: string;
    storage_gb: number;
    cpu_cores: number;
    ram_gb: number;
    bandwidth: string;
    selling_price: number;
    discount_percent: number;
    use_bulk_pricing?: boolean;
    features?: Record<string, unknown> | string | null;
    is_active: boolean;
}

interface Props {
    hostingPlans: HostingPlan[];
    filters: {
        search?: string;
        tab?: string;
    };
}

const props = defineProps<Props>();

const page = usePage();
const isCustomer = page.props.auth?.customer !== null;
const isAdmin = page.props.auth?.user !== null;

const search = ref(props.filters.search || '');
const activeTab = ref(props.filters.tab === 'vps' ? 'vps' : 'hosting');

const setActiveTab = (tab: string) => {
    activeTab.value = tab;
    activeVpsSub.value = '';
};

const billingPeriodLabels: Record<string, string> = {
    monthly: '/bulan',
    quarterly: '/3 bulan',
    semi_annually: '/6 bulan',
    annually: '/tahun',
};

const companyWhatsapp = computed(() => {
    return (page.props.brandingSettings as any)?.company_whatsapp || '';
});

const getWhatsappLink = (text: string) => {
    const raw = companyWhatsapp.value;
    if (!raw) return '';
    const phone = String(raw).replace(/[^\d]/g, '');
    return `https://wa.me/${phone}?text=${encodeURIComponent(text)}`;
};


// Paket Lite (entry-level) disembunyikan dari halaman publik
const visiblePlans = computed(() =>
    props.hostingPlans.filter((plan) => !(plan.service_type === 'hosting' && plan.plan_name.toLowerCase() === 'lite')),
);

const backupLabels: Record<string, string> = { daily: 'harian', weekly: 'mingguan', monthly: 'bulanan' };

/** features tersimpan sebagai objek JSON; ubah jadi label yang bisa dibaca. */
const fiturPaket = (plan: HostingPlan): string[] => {
    const raw = typeof plan.features === 'string' ? JSON.parse(plan.features) : plan.features;
    const f = (raw || {}) as Record<string, unknown>;
    const out: string[] = [];
    const kuota = (value: unknown, satuan: string) =>
        /^\d+$/.test(String(value)) ? `${value} ${satuan}` : `${satuan.charAt(0).toUpperCase() + satuan.slice(1)} tanpa batas`;
    if (f.ssl_certificate) out.push('SSL gratis');
    if (f.backup) out.push(`Backup ${backupLabels[String(f.backup)] || String(f.backup)}`);
    if (f.email_accounts) out.push(kuota(f.email_accounts, 'email'));
    if (f.databases) out.push(kuota(f.databases, 'database'));
    return out;
};

const vpsSubCategories = [
    { key: 'budget', label: 'Budget VPS', match: (name: string) => name.toLowerCase().includes('budget') },
    { key: 'ce', label: 'VPS SE', match: (name: string) => /ce\s/.test(name.toLowerCase()) },
];

const activeVpsSub = ref('');

const subKeysForName = (name: string): string => {
    const lower = name.toLowerCase();
    const keys: string[] = [];
    if (lower.includes('budget')) keys.push('budget');
    if (/ce\s/.test(lower)) keys.push('ce');
    return keys.join(' ');
};

const allPlans = computed(() =>
    visiblePlans.value
        .map((plan) => ({ ...plan, fitur: fiturPaket(plan), vpsSub: subKeysForName(plan.plan_name) }))
        .sort((a, b) => getHostingPlanFinalPrice(a) - getHostingPlanFinalPrice(b)),
);

const filteredPlans = computed(() => {
    const q = search.value.trim().toLowerCase();
    return allPlans.value.filter((plan) => {
        if (q && !plan.plan_name.toLowerCase().includes(q)) return false;
        if (activeTab.value !== plan.service_type) return false;
        if (activeTab.value === 'vps' && activeVpsSub.value && !plan.vpsSub.split(' ').includes(activeVpsSub.value)) {
            return false;
        }
        return true;
    });
});

/** Kolom "Termasuk" hanya berguna bila paket punya rincian fitur. */
const adaFitur = computed(() => allPlans.value.some((plan) => plan.fitur.length > 0));

/** Angka desimal gaya Indonesia: 1,5 GB, bukan 1.5 GB. */
const num = (value: number | string) => String(value).replace(/\.0+$/, '').replace('.', ',');
</script>

<template>
    <CustomerPublicLayout title="Paket Shared Hosting & VPS Profesional" description="Harga hosting dan VPS per tahun dengan SSL dan backup harian. Naik kelas kapan saja tanpa pindah server.">
        <section class="kcontainer pixel-ui hosting-page pt-10 pb-20 md:pt-14 md:pb-24" data-hosting-page :data-hosting-initial-tab="activeTab">
            <div class="kcard relative overflow-hidden">
                <PixelField class="absolute inset-0" :cell="8" :fps="2" />
                <div class="relative px-6 py-10 sm:px-10 sm:py-14">
                    <p class="font-mono text-[11px] uppercase tracking-[0.22em]" style="color: var(--kpub-muted);">
                        Hosting &amp; VPS · harga terbuka
                    </p>
                    <h1 class="mt-4 max-w-3xl text-4xl sm:text-5xl md:text-[3.25rem] md:leading-[1.08]">
                        Hosting yang cukup untuk website bisnis, tanpa berlebihan.
                    </h1>
                    <p class="mt-4 max-w-xl text-base sm:text-lg" style="color: var(--kpub-muted);">
                        Semua paket sudah termasuk SSL, backup, dan panel kontrol. Bayar per periode, tanpa kontrak mengikat.
                    </p>
                </div>
            </div>

            <!-- Toolbar: pencarian, dua tab layanan, lalu filter sub-kategori VPS -->
            <div class="mt-10 flex flex-col gap-4 border-y py-4 lg:flex-row lg:items-center lg:justify-between" style="border-color: var(--kpub-line);">
                <div class="flex items-center gap-2">
                    <label for="hosting-search" class="sr-only">Cari paket</label>
                    <div class="relative">
                        <Search class="pointer-events-none absolute top-1/2 left-4 h-4 w-4 -translate-y-1/2" style="color: var(--kpub-faint);" />
                        <input id="hosting-search" v-model="search" type="search" placeholder="Cari nama paket" class="kfield kfield-icon w-64" data-hosting-search />
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <div class="flex items-center gap-1 p-1" style="background-color: var(--kpub-surface);">
                        <button
                            v-for="tab in [{ key: 'hosting', label: 'Shared Hosting' }, { key: 'vps', label: 'VPS' }]"
                            :key="tab.key"
                            type="button"
                            class="px-4 py-1.5 text-sm transition-colors"
                            :data-hosting-tab="tab.key"
                            :style="
                                activeTab === tab.key
                                    ? 'background-color: #ffffff; color: var(--kpub-ink);'
                                    : 'color: var(--kpub-muted);'
                            "
                            @click="setActiveTab(tab.key)"
                        >
                            {{ tab.label }}
                        </button>
                    </div>

                    <div :hidden="activeTab !== 'vps'" class="flex flex-wrap items-center gap-1.5" data-vps-sub-wrap>
                        <button type="button" class="kbtn kbtn-outline !px-3 !py-1.5 !text-xs" :style="activeVpsSub === '' ? 'border-color: var(--kpub-ink); font-weight: 600;' : ''" data-vps-sub="" @click="activeVpsSub = ''">Semua</button>
                        <button
                            v-for="sub in vpsSubCategories"
                            :key="sub.key"
                            type="button"
                            class="kbtn kbtn-outline !px-3 !py-1.5 !text-xs"
                            :data-vps-sub="sub.key"
                            :style="activeVpsSub === sub.key ? 'border-color: var(--kpub-ink); font-weight: 600;' : ''"
                            @click="activeVpsSub = sub.key"
                        >
                            {{ sub.label }}
                        </button>
                    </div>
                </div>
            </div>

            <p class="knum mt-4 text-sm" style="color: var(--kpub-muted);" data-hosting-count>
                {{ filteredPlans.length }} paket · harga per {{ activeTab === 'vps' ? 'periode sewa' : 'periode tagihan' }}, belum termasuk PPN bila berlaku
            </p>

            <!-- Tabel paket: satu baris per paket, angka rata kanan -->
            <div :hidden="filteredPlans.length === 0" class="kcard mt-6 overflow-hidden" data-hosting-table>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[860px] border-collapse text-left">
                        <thead>
                            <tr class="border-b" style="border-color: var(--kpub-line);">
                                <th class="px-6 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">Paket</th>
                                <th class="px-4 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">Penyimpanan</th>
                                <th class="px-4 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">CPU</th>
                                <th class="px-4 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">RAM</th>
                                <th class="px-4 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">Bandwidth</th>
                                <th v-if="adaFitur" class="px-4 py-3.5 text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">Termasuk</th>
                                <th class="px-4 py-3.5 text-right text-xs font-medium tracking-wide uppercase" style="color: var(--kpub-muted);">Harga</th>
                                <th class="px-6 py-3.5" />
                            </tr>
                        </thead>
                        <tbody>
                            <tr
                                v-for="plan in allPlans"
                                :key="plan.id"
                                class="border-b transition-colors last:border-b-0"
                                style="border-color: var(--kpub-line);"
                                :data-plan-type="plan.service_type"
                                :data-plan-name="plan.plan_name.toLowerCase()"
                                :data-plan-vps-sub="plan.vpsSub"
                                :hidden="!(plan.service_type === activeTab && (!search || plan.plan_name.toLowerCase().includes(search.trim().toLowerCase())) && (activeTab !== 'vps' || !activeVpsSub || plan.vpsSub.split(' ').includes(activeVpsSub)))"
                            >
                                <td class="px-6 py-4">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-medium">{{ plan.plan_name }}</span>
                                        <span
                                            class="px-2 py-0.5 text-[10px] font-medium tracking-wide uppercase"
                                            :style="
                                                plan.service_type === 'vps'
                                                    ? 'background-color: #f1f0fb; color: #4c3f9e;'
                                                    : 'background-color: var(--kpub-green-soft); color: var(--kpub-green);'
                                            "
                                        >{{ plan.service_type === 'vps' ? 'VPS' : 'Shared' }}</span>
                                    </div>
                                    <div v-if="!plan.use_bulk_pricing && plan.discount_percent > 0" class="knum mt-0.5 text-xs" style="color: var(--kpub-green);">
                                        hemat {{ plan.discount_percent }}%
                                    </div>
                                </td>
                                <td class="knum whitespace-nowrap px-4 py-4 text-sm">{{ num(plan.storage_gb) }} GB SSD</td>
                                <td class="knum whitespace-nowrap px-4 py-4 text-sm">{{ num(plan.cpu_cores) }} vCPU</td>
                                <td class="knum whitespace-nowrap px-4 py-4 text-sm">{{ num(plan.ram_gb) }} GB</td>
                                <td class="knum whitespace-nowrap px-4 py-4 text-sm">{{ /^unlimited$/i.test(plan.bandwidth) ? 'Tanpa batas' : plan.bandwidth }}</td>
                                <td v-if="adaFitur" class="px-4 py-4">
                                    <div class="flex max-w-[220px] flex-wrap gap-x-3 gap-y-1 text-xs" style="color: var(--kpub-muted);">
                                        <span v-for="feature in plan.fitur" :key="feature" class="inline-flex items-center gap-1">
                                            <Check class="h-3 w-3 shrink-0" style="color: var(--kpub-green);" />
                                            {{ feature }}
                                        </span>
                                    </div>
                                </td>
                                <td class="knum px-4 py-4 text-right">
                                    <div v-if="!plan.use_bulk_pricing && plan.discount_percent > 0" class="text-xs line-through" style="color: var(--kpub-faint);">
                                        {{ formatPrice(plan.selling_price) }}
                                    </div>
                                    <div class="text-sm font-medium">{{ formatPrice(getHostingPlanFinalPrice(plan)) }}</div>
                                    <div class="text-xs" style="color: var(--kpub-muted);">{{ billingPeriodLabels[plan.billing_period] || '/tahun' }}</div>
                                </td>
                                <td class="px-6 py-4 text-right">
                                    <a
                                        :href="getWhatsappLink(`Halo, saya ingin beli ${plan.service_type.toUpperCase()} ${plan.plan_name} ${num(plan.storage_gb)} GB.`)"
                                        target="_blank"
                                        rel="noopener noreferrer"
                                        class="kbtn kbtn-primary !px-4 !py-2 !text-xs"
                                    >Pesan</a>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div :hidden="filteredPlans.length > 0" class="kcard mt-6 px-6 py-16 text-center" data-hosting-empty>
                <h2 class="text-xl">Tidak ada paket yang cocok</h2>
                <p class="mt-2 text-sm" style="color: var(--kpub-muted);" data-hosting-empty-text>
                    {{ search ? 'Coba kata kunci lain, atau kosongkan pencarian.' : 'Belum ada paket aktif untuk kategori ini.' }}
                </p>
            </div>

            <!-- Penutup -->
            <div v-if="!isCustomer && !isAdmin" class="kpanel-pixel mt-14 overflow-hidden px-6 py-12 sm:px-12" style="background-color: var(--kpub-deep);">
                <div class="flex flex-col items-start justify-between gap-6 sm:flex-row sm:items-end">
                    <div class="max-w-lg">
                        <h2 class="text-2xl sm:text-3xl" style="color: #ffffff;">Belum yakin paket mana?</h2>
                        <p class="mt-3 text-sm" style="color: var(--kpub-deep-ink);">
                            Sebutkan kebutuhan Anda, kami sarankan yang paling murah yang masih cukup. Atau langsung buat akun dan pesan sendiri.
                        </p>
                    </div>
                    <div class="flex flex-col gap-2 sm:flex-row">
                        <Link href="/customer/register" class="kbtn" style="background-color: #ffffff; color: var(--kpub-deep);">Buat akun</Link>
                        <Link href="/domains" class="kbtn" style="border: 1px solid rgba(255, 255, 255, 0.28); color: #ffffff;">Lihat domain</Link>
                    </div>
                </div>
            </div>
        </section>
    </CustomerPublicLayout>
</template>

<style scoped>
[hidden] {
    display: none !important;
}

/* Pastikan halaman ini menang atas CSS publik lama yang masih memakai pil/radius. */
.hosting-page h1,
.hosting-page h2,
.hosting-page h3 {
    font-family: var(--kpub-display);
    font-weight: 400;
    letter-spacing: -0.02em;
    line-height: 1.1;
}

.hosting-page .kcard,
.hosting-page .kfield {
    border-radius: 0;
}

.hosting-page .kbtn {
    border-radius: 0;
    clip-path: polygon(
        0 8px, 4px 8px, 4px 4px, 8px 4px, 8px 0,
        calc(100% - 8px) 0, calc(100% - 8px) 4px, calc(100% - 4px) 4px, calc(100% - 4px) 8px, 100% 8px,
        100% calc(100% - 8px), calc(100% - 4px) calc(100% - 8px), calc(100% - 4px) calc(100% - 4px), calc(100% - 8px) calc(100% - 4px), calc(100% - 8px) 100%,
        8px 100%, 8px calc(100% - 4px), 4px calc(100% - 4px), 4px calc(100% - 8px), 0 calc(100% - 8px)
    );
}

.hosting-page .kpanel-pixel {
    border-radius: 0;
    clip-path: polygon(
        0 16px, 8px 16px, 8px 8px, 16px 8px, 16px 0,
        calc(100% - 16px) 0, calc(100% - 16px) 8px, calc(100% - 8px) 8px, calc(100% - 8px) 16px, 100% 16px,
        100% calc(100% - 16px), calc(100% - 8px) calc(100% - 16px), calc(100% - 8px) calc(100% - 8px), calc(100% - 16px) calc(100% - 8px), calc(100% - 16px) 100%,
        16px 100%, 16px calc(100% - 8px), 8px calc(100% - 8px), 8px calc(100% - 16px), 0 calc(100% - 16px)
    );
}
</style>
