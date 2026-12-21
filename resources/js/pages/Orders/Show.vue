<script setup lang="ts">
import PixelField from '@/components/PixelField.vue';
import CustomerLayout from '@/layouts/CustomerLayout.vue';
import { formatDate, formatPrice } from '@/lib/utils';
import { type BreadcrumbItem } from '@/types';
import { Head, Link, router } from '@inertiajs/vue3';
import { ArrowRight, Check, ChevronLeft, Copy, KeyRound, ReceiptText, RefreshCw, Server, ShoppingCart, Trash2, Zap } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

interface OrderItem {
    id: number;
    item_type: string;
    display_name?: string;
    display_spec?: string | null;
    domain_name: string | null;
    quantity: number;
    price: number;
    billing_cycle?: string;
    expires_at?: string;
}

interface Order {
    id: number;
    total_amount: number;
    discount_amount?: number;
    status: string;
    billing_cycle: string;
    domain_name?: string | null;
    expires_at?: string | null;
    created_at: string;
    order_items: OrderItem[];
}

interface Props {
    order: Order;
    mcp_endpoint: string;
    mcp_api_key: string | null;
}

const props = defineProps<Props>();

const deleting = ref(false);
const csrfToken = typeof document !== 'undefined' ? (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement)?.content || '' : '';
const apiKey = ref(props.mcp_api_key);
const showKey = ref(false);
const copiedKey = ref(false);
const copiedMcpEndpoint = ref(false);
const showRegenModal = ref(false);
const regenerating = ref(false);
const regenError = ref('');

const showConfirm = ref(false);
const confirmMessage = ref('');
const confirmCallback = ref<(() => void) | null>(null);
const cancelConfirmButton = ref<HTMLButtonElement | null>(null);

const onModalKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') showConfirm.value = false;
};

watch(showConfirm, async (open) => {
    if (open) {
        document.addEventListener('keydown', onModalKeydown);
        await nextTick();
        cancelConfirmButton.value?.focus();
    } else {
        document.removeEventListener('keydown', onModalKeydown);
    }
});

onBeforeUnmount(() => document.removeEventListener('keydown', onModalKeydown));

const openConfirm = (message: string, callback: () => void, _variant?: string) => {
    confirmMessage.value = message;
    confirmCallback.value = callback;
    showConfirm.value = true;
};

const handleConfirm = () => {
    if (confirmCallback.value) {
        confirmCallback.value();
    }
    showConfirm.value = false;
};

const breadcrumbs: BreadcrumbItem[] = [
    { title: 'Dashboard', href: '/customer/dashboard' },
    { title: 'My Orders', href: '/customer/orders' },
    { title: `Order #${props.order.id}`, href: `/customer/orders/${props.order.id}` },
];

const deleteOrder = () => {
    if (props.order.status !== 'pending') {
        return;
    }

    openConfirm('Apakah Anda yakin ingin menghapus order ini?', () => {
        deleting.value = true;
        router.delete(`/customer/orders/${props.order.id}`, {
            onFinish: () => {
                deleting.value = false;
            },
        });
    });
};

const statusStyle = (status: string) => {
    switch (status) {
        case 'completed':
            return { backgroundColor: 'var(--kpub-green-soft)', borderColor: '#c9e3d7', color: 'var(--kpub-green)' };
        case 'processing':
            return { backgroundColor: '#eef4fb', borderColor: '#cddff0', color: '#0f5f8a' };
        case 'pending':
            return { backgroundColor: '#fff6e8', borderColor: '#f0dcc0', color: 'var(--kpub-amber)' };
        case 'cancelled':
            return { backgroundColor: '#fdf0ee', borderColor: '#f0cfc9', color: '#a12b1f' };
        default:
            return { backgroundColor: 'var(--kpub-surface)', borderColor: 'var(--kpub-line)', color: 'var(--kpub-muted)' };
    }
};

const getStatusText = (status: string) => {
    switch (status) {
        case 'completed':
            return 'Selesai';
        case 'processing':
            return 'Diproses';
        case 'pending':
            return 'Menunggu';
        case 'cancelled':
            return 'Dibatalkan';
        default:
            return status;
    }
};

const subtotal = computed(() => {
    return props.order.order_items.reduce((sum, item) => sum + Number(item.price || 0), 0);
});

const payableAmount = computed(() => {
    const discount = Number(props.order.discount_amount || 0);
    return discount > 0 ? subtotal.value - discount : subtotal.value;
});
const hasHosting = computed(() => props.order.order_items.some((item) => item.item_type === 'hosting'));
const showMcpCard = computed(
    () => hasHosting.value && ['active', 'suspended', 'expired', 'completed', 'processing'].includes(props.order.status),
);

const maskKey = (key: string | null) => {
    if (!key) return '';
    return key.length > 12 ? `${key.slice(0, 8)}••••${key.slice(-4)}` : '••••••••';
};

const copyText = async (text: string) => {
    try {
        await navigator.clipboard.writeText(text);
    } catch {
        const ta = document.createElement('textarea');
        ta.value = text;
        document.body.appendChild(ta);
        ta.select();
        document.execCommand('copy');
        document.body.removeChild(ta);
    }
};

const copyMcpEndpoint = async () => {
    await copyText(props.mcp_endpoint);
    copiedMcpEndpoint.value = true;
    setTimeout(() => (copiedMcpEndpoint.value = false), 1500);
};

const copyMcpKey = async () => {
    if (!apiKey.value) return;
    await copyText(apiKey.value);
    copiedKey.value = true;
    setTimeout(() => (copiedKey.value = false), 1500);
};

const openRegenModal = () => {
    regenError.value = '';
    showRegenModal.value = true;
};

const confirmRegenKey = async () => {
    if (regenerating.value) return;
    regenerating.value = true;
    regenError.value = '';
    try {
        const res = await fetch('/customer/ai/api-key', {
            method: 'POST',
            headers: { 'X-CSRF-TOKEN': csrfToken, Accept: 'application/json' },
        });
        const data = await res.json().catch(() => ({}));
        if (!res.ok || !data.api_key) {
            regenError.value = 'Gagal membuat API key. Coba lagi.';
            return;
        }
        apiKey.value = data.api_key;
        showKey.value = true;
        showRegenModal.value = false;
    } catch {
        regenError.value = 'Tidak bisa menghubungi server. Coba lagi.';
    } finally {
        regenerating.value = false;
    }
};
</script>


<template>
    <Head :title="`Order #${order.id}`" />

    <CustomerLayout :breadcrumbs="breadcrumbs">
        <div class="pixel-ui">
            <div class="mx-auto w-full max-w-5xl space-y-5 p-3 sm:space-y-6 sm:p-6 lg:p-8">
                <!-- Hero -->
                <section class="kcard relative overflow-hidden">
                    <PixelField class="absolute inset-0" :cell="8" :fps="2" />
                    <div class="relative flex flex-col gap-6 px-5 py-6 sm:px-8 sm:py-8 lg:flex-row lg:items-start lg:justify-between">
                        <div class="min-w-0">
                            <p class="font-mono text-[11px] uppercase tracking-[0.22em]" style="color: var(--kpub-muted);">
                                Area pelanggan · Detail pesanan
                            </p>
                            <div class="mt-3 flex items-start gap-2">
                                <Link
                                    href="/customer/orders"
                                    class="mt-1 inline-flex h-8 w-8 shrink-0 items-center justify-center border transition-colors hover:bg-[var(--kpub-green-soft)]"
                                    style="border-color: var(--kpub-line-strong); color: var(--kpub-muted);"
                                    aria-label="Kembali ke daftar pesanan"
                                    title="Kembali"
                                >
                                    <ChevronLeft class="h-4 w-4" />
                                </Link>
                                <div class="min-w-0">
                                    <h1 class="break-words text-2xl sm:text-4xl">Order <span class="font-mono">#{{ order.id }}</span></h1>
                                    <p class="mt-1 text-sm" style="color: var(--kpub-muted);">Dibuat {{ formatDate(order.created_at) }}</p>
                                </div>
                            </div>
                        </div>
                        <div class="grid w-full gap-2 sm:grid-cols-2 lg:w-auto lg:min-w-[260px] lg:grid-cols-1">
                            <div class="flex items-center justify-between gap-3">
                                <span
                                    class="inline-flex border px-2 py-0.5 font-mono text-[10px] uppercase tracking-[0.12em]"
                                    :style="statusStyle(order.status)"
                                >
                                    {{ getStatusText(order.status) }}
                                </span>
                                <span class="font-mono text-[10px] uppercase tracking-[0.12em]" style="color: var(--kpub-muted);">
                                    {{ order.billing_cycle.replace('_', ' ') }}
                                </span>
                            </div>
                            <div class="border px-4 py-3 text-right" style="border-color: var(--kpub-line);">
                                <template v-if="order.discount_amount && order.discount_amount > 0">
                                    <p class="knum text-xs line-through" style="color: var(--kpub-faint);">{{ formatPrice(subtotal) }}</p>
                                    <p class="knum text-xl font-medium" style="color: var(--kpub-green);">{{ formatPrice(payableAmount) }}</p>
                                    <p class="text-xs" style="color: var(--kpub-muted);">Diskon: {{ formatPrice(order.discount_amount) }}</p>
                                </template>
                                <template v-else>
                                    <p class="knum text-xl font-medium" style="color: var(--kpub-green);">{{ formatPrice(subtotal) }}</p>
                                </template>
                            </div>
                            <Link
                                href="/customer/invoices"
                                class="kbtn kbtn-outline w-full justify-between sm:col-span-2 lg:col-span-1"
                            >
                                <span class="inline-flex items-center gap-2">
                                    <ReceiptText class="h-4 w-4" />
                                    Lihat Tagihan
                                </span>
                                <ArrowRight class="h-4 w-4" />
                            </Link>
                        </div>
                    </div>
                </section>

                <div class="grid gap-4 lg:grid-cols-3 lg:gap-5">
                    <!-- Item pesanan -->
                    <section class="kcard overflow-hidden lg:col-span-2">
                        <div class="flex items-center gap-2 border-b px-5 py-4" style="border-color: var(--kpub-line);">
                            <ShoppingCart class="h-4 w-4" style="color: var(--kpub-green);" />
                            <div>
                                <p class="font-mono text-[10px] uppercase tracking-[0.18em]" style="color: var(--kpub-muted);">Rincian</p>
                                <h2 class="mt-0.5 text-lg">Item Pesanan</h2>
                                <p class="mt-0.5 text-xs" style="color: var(--kpub-muted);">Rincian item yang termasuk dalam order ini</p>
                            </div>
                        </div>

                        <div v-if="order.order_items.length > 0">
                            <div
                                v-for="item in order.order_items"
                                :key="item.id"
                                class="flex items-start justify-between gap-3 border-b px-5 py-4 last:border-0"
                                style="border-color: var(--kpub-line);"
                            >
                                <div class="min-w-0">
                                    <p class="truncate font-medium">
                                        {{ item.display_name || item.domain_name || order.domain_name || item.item_type }}
                                    </p>
                                    <p class="mt-0.5 flex flex-wrap items-center gap-x-2 gap-y-1 text-[11px] capitalize" style="color: var(--kpub-muted);">
                                        <span>{{ item.item_type }}</span>
                                        <span v-if="item.quantity > 1">• × {{ item.quantity }}</span>
                                        <span>• {{ (item.billing_cycle || order.billing_cycle).replace('_', ' ') }}</span>
                                        <span v-if="item.expires_at || order.expires_at">
                                            • Kadaluarsa {{ formatDate((item.expires_at || order.expires_at) as string) }}
                                        </span>
                                    </p>
                                </div>
                                <p class="knum shrink-0 text-right font-medium">{{ formatPrice(item.price) }}</p>
                            </div>
                        </div>
                        <div v-else class="px-5 py-12 text-center text-sm" style="color: var(--kpub-muted);">Tidak ada item pada order ini.</div>
                    </section>

                    <!-- Ringkasan -->
                    <section class="kcard overflow-hidden">
                        <div class="border-b px-5 py-4" style="border-color: var(--kpub-line);">
                            <p class="font-mono text-[10px] uppercase tracking-[0.18em]" style="color: var(--kpub-muted);">Ringkasan</p>
                            <h2 class="mt-0.5 text-lg">Pembayaran</h2>
                        </div>
                        <div class="space-y-3 px-5 py-5">
                            <div class="flex items-center justify-between gap-3">
                                <span class="text-sm" style="color: var(--kpub-muted);">Subtotal</span>
                                <span class="knum text-sm font-medium">{{ formatPrice(subtotal) }}</span>
                            </div>
                            <div v-if="order.discount_amount && order.discount_amount > 0" class="flex items-center justify-between gap-3">
                                <span class="text-sm" style="color: var(--kpub-muted);">Diskon</span>
                                <span class="knum text-sm font-medium" style="color: var(--kpub-green);">-{{ formatPrice(order.discount_amount) }}</span>
                            </div>
                            <div class="flex items-center justify-between gap-3 border-t pt-3" style="border-color: var(--kpub-line);">
                                <span class="text-sm font-medium">Total</span>
                                <span class="knum text-lg font-medium">{{ formatPrice(payableAmount) }}</span>
                            </div>

                            <div v-if="order.status === 'pending'" class="pt-1">
                                <button
                                    type="button"
                                    class="kbtn w-full"
                                    style="background-color: #a12b1f; color: #ffffff;"
                                    :disabled="deleting"
                                    @click="deleteOrder"
                                >
                                    <Trash2 class="h-4 w-4" />
                                    {{ deleting ? 'Menghapus...' : 'Hapus Order' }}
                                </button>
                            </div>
                        </div>
                    </section>
                </div>

                <!-- MCP Hosting untuk Agent AI -->
                <section v-if="showMcpCard" class="kcard overflow-hidden">
                    <div class="flex items-center gap-2 border-b px-5 py-4" style="border-color: var(--kpub-line);">
                        <Zap class="h-4 w-4" style="color: var(--kpub-green);" />
                        <div>
                            <p class="font-mono text-[10px] uppercase tracking-[0.18em]" style="color: var(--kpub-muted);">MCP Hosting</p>
                            <h2 class="mt-0.5 text-lg">Agent AI Pribadi</h2>
                            <p class="mt-0.5 text-xs" style="color: var(--kpub-muted);">
                                Hubungkan Hermes, Claude Code, atau klien MCP lain ke layanan hosting pada order ini
                            </p>
                        </div>
                    </div>

                    <div class="space-y-4 px-5 py-5">
                        <p class="text-sm" style="color: var(--kpub-muted);">
                            Gunakan endpoint MCP dan API key di bawah pada agent AI Anda. Akses bersifat hanya-baca dan dibatasi ke akun hosting milik Anda.
                        </p>

                        <div class="grid gap-4 lg:grid-cols-2">
                            <!-- Endpoint MCP -->
                            <div class="space-y-2">
                                <p class="font-mono text-[10px] uppercase tracking-[0.16em]" style="color: var(--kpub-muted);">Endpoint MCP</p>
                                <div class="flex items-center gap-2 border px-3 py-2" style="border-color: var(--kpub-line-strong); background-color: var(--kpub-surface);">
                                    <Server class="h-4 w-4 shrink-0" style="color: var(--kpub-muted);" />
                                    <code class="min-w-0 flex-1 break-all font-mono text-sm">{{ mcp_endpoint }}</code>
                                    <button
                                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 border px-2 py-1 font-mono text-[10px] uppercase tracking-[0.12em] hover:opacity-70"
                                        style="border-color: var(--kpub-line-strong); color: var(--kpub-muted);"
                                        title="Salin endpoint MCP"
                                        @click="copyMcpEndpoint"
                                    >
                                        <Check v-if="copiedMcpEndpoint" class="h-3.5 w-3.5" style="color: var(--kpub-green);" />
                                        <Copy v-else class="h-3.5 w-3.5" />
                                        {{ copiedMcpEndpoint ? 'Tersalin' : 'Salin' }}
                                    </button>
                                </div>
                            </div>

                            <!-- API Key -->
                            <div class="space-y-2">
                                <div class="flex items-center justify-between gap-3">
                                    <p class="font-mono text-[10px] uppercase tracking-[0.16em]" style="color: var(--kpub-muted);">API Key</p>
                                    <button
                                        v-if="apiKey"
                                        class="cursor-pointer font-mono text-[10px] uppercase tracking-[0.12em] hover:underline"
                                        style="color: var(--kpub-green);"
                                        @click="showKey = !showKey"
                                    >
                                        {{ showKey ? 'Sembunyikan' : 'Lihat' }}
                                    </button>
                                </div>
                                <div v-if="apiKey" class="flex items-center gap-2 border px-3 py-2" style="border-color: var(--kpub-line-strong); background-color: var(--kpub-surface);">
                                    <KeyRound class="h-4 w-4 shrink-0" style="color: var(--kpub-muted);" />
                                    <code class="min-w-0 flex-1 truncate font-mono text-sm">{{ showKey ? apiKey : maskKey(apiKey) }}</code>
                                    <button
                                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 border px-2 py-1 font-mono text-[10px] uppercase tracking-[0.12em] hover:opacity-70"
                                        style="border-color: var(--kpub-line-strong); color: var(--kpub-muted);"
                                        title="Salin API key"
                                        @click="copyMcpKey"
                                    >
                                        <Check v-if="copiedKey" class="h-3.5 w-3.5" style="color: var(--kpub-green);" />
                                        <Copy v-else class="h-3.5 w-3.5" />
                                        {{ copiedKey ? 'Tersalin' : 'Salin' }}
                                    </button>
                                </div>
                                <div v-else class="flex flex-wrap items-center gap-2 border px-3 py-2" style="border-color: var(--kpub-line-strong); background-color: var(--kpub-surface);">
                                    <KeyRound class="h-4 w-4 shrink-0" style="color: var(--kpub-muted);" />
                                    <span class="min-w-0 flex-1 text-sm" style="color: var(--kpub-muted);">Belum ada API key</span>
                                    <button class="kbtn kbtn-outline cursor-pointer text-xs" @click="openRegenModal">
                                        <Zap class="h-3.5 w-3.5" /> Generate API Key
                                    </button>
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button v-if="apiKey" class="kbtn kbtn-outline cursor-pointer text-xs" @click="openRegenModal">
                                <RefreshCw class="h-3.5 w-3.5" /> Generate / Ganti Key
                            </button>
                            <Link href="/customer/ai" class="kbtn kbtn-outline justify-between text-xs">
                                Kelola di Halaman Token AI
                                <ArrowRight class="h-3.5 w-3.5" />
                            </Link>
                        </div>

                        <div class="overflow-hidden border" style="border-color: var(--kpub-deep); background-color: var(--kpub-deep);">
                            <div class="border-b px-3 py-2 font-mono text-[10px] uppercase tracking-[0.16em]" style="border-color: #24483a; color: var(--kpub-deep-ink);">
                                Konfigurasi agent MCP
                            </div>
                            <pre class="overflow-x-auto p-4 font-mono text-xs leading-relaxed" style="color: var(--kpub-deep-ink);"><code>URL      : {{ mcp_endpoint }}
Transport: Streamable HTTP (POST JSON-RPC)
Header   : Authorization: Bearer &lt;API_KEY&gt;
Tools    : daftar_akun, detail_akun, daftar_paket</code></pre>
                        </div>

                        <p class="text-xs" style="color: var(--kpub-muted);">
                            API key ini sama dengan API key AI Anda. Mengganti key akan langsung mencabut akses agent yang memakai key lama.
                        </p>
                    </div>
                </section>
            </div>

            <!-- Modal konfirmasi -->
            <div v-if="showConfirm" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0" style="background-color: rgba(13, 18, 16, 0.5);" @click="showConfirm = false"></div>
                <div
                    class="kcard relative w-full max-w-md p-6"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="cancel-order-title"
                >
                    <div class="flex items-start gap-3">
                        <span
                            class="flex h-9 w-9 shrink-0 items-center justify-center border"
                            style="background-color: #fdf0ee; border-color: #f0cfc9; color: #a12b1f;"
                        >
                            <Trash2 class="h-4 w-4" />
                        </span>
                        <div class="min-w-0">
                            <p class="font-mono text-[10px] uppercase tracking-[0.16em]" style="color: #a12b1f;">Konfirmasi</p>
                            <h2 id="cancel-order-title" class="mt-1 text-lg">Hapus Order</h2>
                            <p class="mt-1 text-sm" style="color: var(--kpub-muted);">{{ confirmMessage }}</p>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-end">
                        <button ref="cancelConfirmButton" type="button" class="kbtn kbtn-outline" @click="showConfirm = false">
                            Batal
                        </button>
                        <button
                            type="button"
                            class="kbtn"
                            style="background-color: #a12b1f; color: #ffffff;"
                            :disabled="deleting"
                            @click="handleConfirm"
                        >
                            Hapus
                        </button>
                    </div>
                </div>
            </div>

            <!-- Modal generate API key untuk MCP -->
            <div v-if="showRegenModal" class="fixed inset-0 z-50 flex items-center justify-center p-4">
                <div class="fixed inset-0" style="background-color: rgba(13, 18, 16, 0.5);" @click="showRegenModal = false"></div>
                <div class="kcard relative w-full max-w-md p-6" role="dialog" aria-modal="true" aria-labelledby="regen-mcp-key-title">
                    <p class="font-mono text-[10px] uppercase tracking-[0.18em]" style="color: var(--kpub-muted);">API Key</p>
                    <h2 id="regen-mcp-key-title" class="mt-1 text-lg">Generate API Key Baru</h2>
                    <p class="mt-3 border-t pt-3 text-sm" style="border-color: var(--kpub-line); color: var(--kpub-muted);">
                        Key lama akan <strong style="color: var(--kpub-ink);">langsung tidak berlaku</strong> untuk AI dan MCP hosting. Perbarui key di semua agent yang memakainya.
                    </p>
                    <p v-if="regenError" class="mt-3 border px-3 py-2 text-xs" style="border-color: #f0cfc9; background-color: #fdf0ee; color: #a12b1f;">
                        {{ regenError }}
                    </p>
                    <div class="mt-5 flex flex-col gap-2 sm:flex-row sm:justify-end">
                        <button type="button" class="kbtn kbtn-outline" :disabled="regenerating" @click="showRegenModal = false">Batal</button>
                        <button type="button" class="kbtn kbtn-primary" :disabled="regenerating" @click="confirmRegenKey">
                            {{ regenerating ? 'Membuat...' : 'Generate Baru' }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </CustomerLayout>
</template>
