export function truncateText(value: string, max: number): string {
    const chars = Array.from(value);
    if (chars.length <= max) return value;
    let cut = chars.slice(0, max).join('');
    // Potong di batas kata seperti Str::limit(..., preserveWords: true).
    if (!/\s/.test(chars[max] || '') && /\S/.test(chars[max - 1] || '')) {
        const lastSpace = cut.lastIndexOf(' ');
        if (lastSpace > 0) cut = cut.slice(0, lastSpace);
    }
    return cut.trimEnd();
}

/** Judul halaman tanpa suffix brand (dipakai og:title, sama seperti middleware). */
export function seoMetaTitle(rawTitle: string, brand: string): string {
    const max = Math.max(20, 60 - ` - ${brand}`.length);
    return truncateText(rawTitle, max);
}

/** Judul final <title>: dipotong agar total dengan " - {brand}" maks 60 karakter. */
export function fullDocumentTitle(rawTitle: string, brand: string): string {
    const title = seoMetaTitle(rawTitle, brand);
    return title ? `${title} - ${brand}` : brand;
}

export function seoMetaDescription(description: string): string {
    return truncateText(description, 160);
}

export function absoluteUrl(pathOrUrl: string, appUrl: string): string {
    if (!pathOrUrl) return appUrl;
    if (/^https?:\/\//i.test(pathOrUrl)) return pathOrUrl;
    return `${appUrl.replace(/\/$/, '')}/${pathOrUrl.replace(/^\//, '')}`;
}

export function brandName(branding: Record<string, any>): string {
    return branding.app_name || 'WSCRM';
}

export function organizationSchema(branding: Record<string, any>, appUrl: string): Record<string, any> {
    const brand = brandName(branding);
    const logo = absoluteUrl(branding.app_logo || '/1.png', appUrl);
    let phone = String(branding.company_phone || '').replace(/[^0-9+]/g, '');
    if (phone.startsWith('0')) phone = `+62${phone.slice(1)}`;

    return {
        '@context': 'https://schema.org',
        '@type': 'Organization',
        name: brand,
        url: `${appUrl}/`,
        logo,
        contactPoint: phone
            ? {
                  '@type': 'ContactPoint',
                  telephone: phone,
                  contactType: 'customer service',
                  areaServed: 'ID',
                  availableLanguage: 'id',
              }
            : null,
    };
}

export function cleanSchema(value: any): any {
    if (Array.isArray(value)) {
        return value.map(cleanSchema);
    }
    if (value && typeof value === 'object') {
        const out: Record<string, any> = {};
        for (const [key, item] of Object.entries(value)) {
            if (item === null || item === undefined) continue;
            out[key] = cleanSchema(item);
        }
        return out;
    }
    return value;
}
