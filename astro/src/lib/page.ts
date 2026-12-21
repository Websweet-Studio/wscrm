import data from '../data/public.json';
import { seoMetaTitle, brandName } from './seo';

export function makePage(url: string, rawTitle?: string): Record<string, any> {
    const brand = brandName(data.branding as Record<string, any>);
    return {
        url,
        props: {
            brandingSettings: data.branding,
            app_url: data.app_url,
            auth: { user: null, customer: null },
            seo: rawTitle ? { title: seoMetaTitle(rawTitle, brand) } : {},
        },
    };
}

export function withoutContent<T extends Record<string, any>>(post: T): Omit<T, 'content'> {
    const { content: _content, ...rest } = post;
    return rest;
}
