<script setup lang="ts">
import { Link, router, usePage } from '@inertiajs/vue3';
import { LayoutGrid, LogOut, Menu, X } from 'lucide-vue-next';
import { computed, ref, watch } from 'vue';

const page = usePage();
const isAdmin = page.props.auth?.user !== null; // User yang login melalui guard 'web' adalah admin
const isCustomer = page.props.auth?.customer !== null; // Customer yang login melalui guard 'customer'
const mobileMenuOpen = ref(false);

const brandingSettings = computed(() => page.props.brandingSettings || {});
const appName = computed(() => brandingSettings.value.app_name || 'WSCRM');
const appLogo = computed(() => brandingSettings.value.app_logo);
const appLogoDark = computed(() => brandingSettings.value.app_logo_dark || brandingSettings.value.app_logo);

const handleLogout = () => {
    if (isAdmin) {
        router.post('/logout');
    } else if (isCustomer) {
        router.post('/customer/logout');
    }
};

const navItems = [
    { href: '/hosting', label: 'Hosting & VPS' },
    { href: '/domains', label: 'Domain' },
    { href: '/demo-web', label: 'Demo Web' },
    { href: '/blog', label: 'Blog' },
];

const dashboardHref = computed(() => (isAdmin ? '/dashboard' : '/customer/dashboard'));

const currentPath = computed(() => page.url.split('?')[0]);
const isActive = (href: string) => currentPath.value === href || currentPath.value.startsWith(`${href}/`);

// Kunci scroll latar selama panel mobile terbuka.
watch(mobileMenuOpen, (open) => {
    document.body.style.overflow = open ? 'hidden' : '';
});
</script>

<template>
    <header class="sticky top-0 z-40 border-b" style="border-color: var(--kpub-line); background-color: rgba(255, 255, 255, 0.88); backdrop-filter: blur(10px);">
        <div class="kcontainer flex h-16 items-center justify-between gap-6">
            <Link href="/" class="flex shrink-0 items-center gap-2" aria-label="Beranda">
                <img v-if="appLogo" :src="appLogo" :alt="appName" width="32" height="32" class="h-8 w-8 object-contain dark:hidden" />
                <img v-if="appLogoDark" :src="appLogoDark" :alt="appName" width="32" height="32" class="hidden h-8 w-8 object-contain dark:block" />
            </Link>

            <nav class="hidden items-center gap-7 md:flex" aria-label="Navigasi utama">
                <Link
                    v-for="item in navItems"
                    :key="item.href"
                    :href="item.href"
                    class="text-sm transition-colors"
                    :style="isActive(item.href) ? 'color: var(--kpub-ink); font-weight: 500;' : 'color: var(--kpub-muted);'"
                    :aria-current="isActive(item.href) ? 'page' : undefined"
                    @mouseenter="($event.currentTarget as HTMLElement).style.color = 'var(--kpub-ink)'"
                    @mouseleave="($event.currentTarget as HTMLElement).style.color = isActive(item.href) ? 'var(--kpub-ink)' : 'var(--kpub-muted)'"
                >
                    {{ item.label }}
                </Link>
            </nav>

            <div class="hidden items-center gap-2 md:flex">
                <template v-if="isAdmin || isCustomer">
                    <Link :href="dashboardHref" class="kbtn kbtn-primary">
                        <LayoutGrid class="h-4 w-4" />
                        Dashboard
                    </Link>
                    <button
                        class="kbtn kbtn-outline"
                        style="background-color: var(--kpub-green-soft); color: var(--kpub-green); box-shadow: none;"
                        :data-logout-url="isAdmin ? '/logout' : '/customer/logout'"
                        @click="handleLogout"
                    >
                        <LogOut class="h-4 w-4" />
                        Keluar
                    </button>
                </template>
                <template v-else>
                    <Link href="/login" class="kbtn kbtn-outline">Masuk</Link>
                    <Link href="/customer/register" class="kbtn kbtn-primary">Daftar</Link>
                </template>
            </div>

            <button
                type="button"
                class="inline-flex h-10 w-10 items-center justify-center kbtn-pixel md:hidden"
                style="color: var(--kpub-ink);"
                :aria-expanded="mobileMenuOpen"
                :aria-label="mobileMenuOpen ? 'Tutup menu' : 'Buka menu'"
                aria-controls="kpub-mobile-menu"
                data-public-menu-toggle
                @click="mobileMenuOpen = !mobileMenuOpen"
            >
                <span data-public-menu-icon="open" class="inline-flex" :hidden="mobileMenuOpen"><Menu class="h-5 w-5" /></span>
                <span data-public-menu-icon="close" class="inline-flex" :hidden="!mobileMenuOpen"><X class="h-5 w-5" /></span>
            </button>
        </div>
    </header>


    <!-- Panel mobile: satu lembar penuh, bukan drawer bertumpuk. Di luar header agar position: fixed tidak terkurung backdrop-filter. -->
    <div :hidden="!mobileMenuOpen" id="kpub-mobile-menu" data-public-mobile-menu class="kpub fixed inset-x-0 top-16 bottom-0 z-50 overflow-y-auto md:hidden" style="background-color: var(--kpub-bg);">
            <nav class="kcontainer flex min-h-full flex-col gap-1 pt-4 pb-8" aria-label="Navigasi mobile">
                <Link
                    v-for="item in navItems"
                    :key="item.href"
                    :href="item.href"
                    class="border-b py-3.5 text-lg"
                    style="border-color: var(--kpub-line); font-family: var(--kpub-display);"
                    @click="mobileMenuOpen = false"
                >
                    {{ item.label }}
                </Link>

                <div class="mt-6 flex flex-col gap-2">
                    <template v-if="isAdmin || isCustomer">
                        <Link :href="dashboardHref" class="kbtn kbtn-primary w-full" @click="mobileMenuOpen = false">Dashboard</Link>
                        <button class="kbtn kbtn-outline w-full" :data-logout-url="isAdmin ? '/logout' : '/customer/logout'" @click="handleLogout(); mobileMenuOpen = false">Keluar</button>
                        <Link href="/customer/register" class="kbtn kbtn-primary w-full" @click="mobileMenuOpen = false">Daftar</Link>
                        <Link href="/login" class="kbtn kbtn-outline w-full" @click="mobileMenuOpen = false">Masuk</Link>
                    </template>
                </div>
            </nav>
        </div>
</template>

<style scoped>
#kpub-mobile-menu[hidden] {
    display: none !important;
}
[data-public-menu-icon][hidden] {
    display: none !important;
}
</style>


<style scoped>
/* Header publik: samakan tombol dengan bahasa pixel halaman. */
.kpub .kbtn {
    border-radius: 0;
    clip-path: polygon(
        0 8px, 4px 8px, 4px 4px, 8px 4px, 8px 0,
        calc(100% - 8px) 0, calc(100% - 8px) 4px, calc(100% - 4px) 4px, calc(100% - 4px) 8px, 100% 8px,
        100% calc(100% - 8px), calc(100% - 4px) calc(100% - 8px), calc(100% - 4px) calc(100% - 4px), calc(100% - 8px) calc(100% - 4px), calc(100% - 8px) 100%,
        8px 100%, 8px calc(100% - 4px), 4px calc(100% - 4px), 4px calc(100% - 8px), 0 calc(100% - 8px)
    );
}

.kpub .kbtn-outline {
    border-color: transparent;
    background-color: #ffffff;
    box-shadow: inset 0 0 0 1px var(--kpub-line-strong);
}

.kpub .kbtn-outline:hover {
    background-color: var(--kpub-green-soft);
}
</style>
