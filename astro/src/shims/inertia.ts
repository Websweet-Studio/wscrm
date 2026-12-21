import { defineComponent, h, inject } from 'vue';

export const PAGE_KEY: symbol = Symbol('inertia-page');

export function usePage(): any {
    return inject(PAGE_KEY, {
        url: '/',
        props: {
            brandingSettings: {},
            auth: { user: null, customer: null },
        },
    });
}

export const Head = defineComponent({
    name: 'Head',
    props: {
        title: { type: String, required: false },
    },
    setup() {
        return () => null;
    },
});

export const Link = defineComponent({
    name: 'Link',
    props: {
        href: { type: [String, Object], required: true },
    },
    setup(props, { slots, attrs }) {
        return () => {
            const raw = props.href as string | { url?: string } | null;
            const href = typeof raw === 'string' ? raw : (raw?.url ?? '#');
            return h('a', { ...attrs, href }, slots.default ? slots.default() : []);
        };
    },
});

function withQuery(url: string, params?: Record<string, unknown>): string {
    if (!params) return url;
    const query = new URLSearchParams();
    for (const [key, value] of Object.entries(params)) {
        if (value !== undefined && value !== null && value !== '') {
            query.set(key, String(value));
        }
    }
    const qs = query.toString();
    return qs ? `${url}?${qs}` : url;
}

export const router = {
    get(url: string, params?: Record<string, unknown>) {
        if (typeof window !== 'undefined') {
            window.location.href = withQuery(url, params);
        }
    },
    visit(url: string) {
        if (typeof window !== 'undefined') {
            window.location.href = url;
        }
    },
    post(url: string) {
        if (typeof window !== 'undefined') {
            window.location.href = url;
        }
    },
};
