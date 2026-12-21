import { createInertiaApp } from '@inertiajs/vue3';
import createServer from '@inertiajs/vue3/server';
import { resolvePageComponent } from 'laravel-vite-plugin/inertia-helpers';
import { createSSRApp, DefineComponent, h, type App as VueApp } from 'vue';
import { renderToString } from 'vue/server-renderer';

const appName = import.meta.env.VITE_APP_NAME || 'Laravel';

type PageWithBranding = { props: { brandingSettings?: { app_name?: string } } };

// @inertiajs/vue3@2.3.29 memanggil opsi `render` secara sinkron saat membangun
// wrapper (`innerHTML: render(vueApp)`), padahal renderToString() milik Vue async,
// sehingga body SSR berisi "[object Promise]". Pre-render app halaman di dalam
// setup() (yang di-await oleh createInertiaApp) lalu kembalikan HTML-nya secara
// sinkron saat createInertiaApp meminta app halaman. Wrapper tetap memakai
// renderToString async. WeakMap menjaga tiap request tetap terisolasi.
const preRendered = new WeakMap<object, string>();

// Tipe upstream menjanjikan Promise<string>, tetapi kontrak runtime untuk panggilan
// dalam (innerHTML) adalah string sinkron; cast disengaja untuk batas library ini.
const render = ((app: VueApp) => {
    const html = preRendered.get(app);
    return html !== undefined ? html : renderToString(app);
}) as unknown as (app: VueApp) => Promise<string>;

createServer(
    (page) =>
        createInertiaApp({
            page,
            render,
            title: (title) => {
                const name = (page as PageWithBranding).props.brandingSettings?.app_name || appName;
                return title ? `${title} - ${name}` : name;
            },
            resolve: (name) => resolvePageComponent(`./pages/${name}.vue`, import.meta.glob<DefineComponent>('./pages/**/*.vue')),
            setup: ({ App, props, plugin }) => {
                const app = createSSRApp({ render: () => h(App, props) }).use(plugin);
                return renderToString(app).then((html) => {
                    preRendered.set(app, html);
                    return app;
                });
            },
        }),
    { cluster: true },
);
