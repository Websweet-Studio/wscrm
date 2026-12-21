<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}"  @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {

                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        @php($seo = $seo ?? [])
        @if(!empty($seo['description']))
            <meta name="description" content="{{ $seo['description'] }}">
            <meta property="og:site_name" content="{{ $brandingSettings['app_name'] ?? config('app.name', 'WSCRM') }}">
            <meta property="og:title" content="{{ $seo['title'] ?? $brandingSettings['app_name'] ?? config('app.name', 'WSCRM') }}">
            <meta property="og:description" content="{{ $seo['description'] }}">
            <meta property="og:type" content="{{ $seo['ogType'] ?? 'website' }}">
            <meta property="og:url" content="{{ url()->current() }}">
            @if(!empty($seo['image']))
                <meta property="og:image" content="{{ $seo['image'] }}">
                <meta name="twitter:image" content="{{ $seo['image'] }}">
            @endif
            <meta name="twitter:card" content="summary_large_image">
            <link rel="canonical" href="{{ url()->current() }}">
        @endif
        @if(!empty($seo['robots']))
            <meta name="robots" content="{{ $seo['robots'] }}">
        @endif

        <?php
            // Structured data dasar: Organization di semua halaman, Article + BreadcrumbList
            // di artikel, WebSite di beranda. Digenerate server-side agar tidak bergantung JS.
            $__base = rtrim(config('app.url'), '/');
            $__brand = $brandingSettings['app_name'] ?? config('app.name', 'WSCRM');
            $__logo = !empty($brandingSettings['app_logo']) ? url($brandingSettings['app_logo']) : url('/1.png');
            $__canonical = url()->current();
            $__phone = preg_replace('/[^0-9+]/', '', (string) ($brandingSettings['company_phone'] ?? ''));
            if (str_starts_with($__phone, '0')) {
                $__phone = '+62'.substr($__phone, 1);
            }
            $__ld = [[
                '@context' => 'https://schema.org',
                '@type' => 'Organization',
                'name' => $__brand,
                'url' => $__base.'/',
                'logo' => $__logo,
                'contactPoint' => $__phone ? [
                    '@type' => 'ContactPoint',
                    'telephone' => $__phone,
                    'contactType' => 'customer service',
                    'areaServed' => 'ID',
                    'availableLanguage' => 'id',
                ] : null,
            ]];

            if (($seo['ogType'] ?? null) === 'article' && !empty($page['props']['post'])) {
                $__post = $page['props']['post'];
                $__ld[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'Article',
                    'headline' => $__post['title'] ?? ($seo['title'] ?? null),
                    'description' => $seo['description'] ?? null,
                    'image' => $__post['featured_image_url'] ?? ($seo['image'] ?? null),
                    'datePublished' => $__post['published_at'] ?? null,
                    'dateModified' => $__post['updated_at'] ?? ($__post['published_at'] ?? null),
                    'author' => [
                        '@type' => 'Person',
                        'name' => $__post['author']['name'] ?? $__brand,
                    ],
                    'publisher' => [
                        '@type' => 'Organization',
                        'name' => $__brand,
                        'logo' => ['@type' => 'ImageObject', 'url' => $__logo],
                    ],
                    'mainEntityOfPage' => ['@type' => 'WebPage', '@id' => $__canonical],
                    'articleSection' => $__post['category']['name'] ?? null,
                    'inLanguage' => 'id-ID',
                ];

                $__crumbs = [
                    ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => $__base.'/'],
                    ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $__base.'/blog'],
                ];
                if (!empty($__post['category']['slug'])) {
                    $__crumbs[] = [
                        '@type' => 'ListItem',
                        'position' => 3,
                        'name' => $__post['category']['name'] ?? null,
                        'item' => $__base.'/blog/category/'.$__post['category']['slug'],
                    ];
                }
                $__crumbs[] = [
                    '@type' => 'ListItem',
                    'position' => count($__crumbs) + 1,
                    'name' => $__post['title'] ?? ($seo['title'] ?? null),
                    'item' => $__canonical,
                ];
                $__ld[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => $__crumbs,
                ];
            } elseif (request()->routeIs('home')) {
                $__ld[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'WebSite',
                    'name' => $__brand,
                    'url' => $__base.'/',
                    'inLanguage' => 'id-ID',
                ];
            } elseif (request()->routeIs('blog.category') && !empty($page['props']['category'])) {
                $__cat = $page['props']['category'];
                $__ld[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'CollectionPage',
                    'name' => $__cat['name'] ?? ($seo['title'] ?? null),
                    'description' => $seo['description'] ?? null,
                    'url' => $__canonical,
                    'inLanguage' => 'id-ID',
                    'isPartOf' => [
                        '@type' => 'Blog',
                        'name' => 'Blog '.$__brand,
                        'url' => $__base.'/blog',
                    ],
                ];
                $__ld[] = [
                    '@context' => 'https://schema.org',
                    '@type' => 'BreadcrumbList',
                    'itemListElement' => [
                        ['@type' => 'ListItem', 'position' => 1, 'name' => 'Beranda', 'item' => $__base.'/'],
                        ['@type' => 'ListItem', 'position' => 2, 'name' => 'Blog', 'item' => $__base.'/blog'],
                        ['@type' => 'ListItem', 'position' => 3, 'name' => $__cat['name'] ?? null, 'item' => $__canonical],
                    ],
                ];
            }

            $__clean = function ($value) use (&$__clean) {
                if (!is_array($value)) {
                    return $value;
                }
                $out = [];
                foreach ($value as $key => $item) {
                    if ($item === null) {
                        continue;
                    }
                    $out[$key] = $__clean($item);
                }
                return $out;
            };
            $__ld = array_values(array_map($__clean, $__ld));
        ?>
        <script type="application/ld+json">@json($__ld, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG)</script>
        <link rel="alternate" type="application/rss+xml" title="RSS Blog" href="{{ url('/blog/feed') }}">

        {{-- Dispatched lebih awal agar judul dari head SSR tidak dobel dengan <title> fallback. --}}
        @php($__inertiaSsrDispatched = true)
        @php($__inertiaSsrResponse = app(\Inertia\Ssr\Gateway::class)->dispatch($page))
        @if (!$__inertiaSsrResponse)
            <title inertia>{{ $seo['title'] ?? $brandingSettings['app_name'] ?? config('app.name', 'WSCRM') }}</title>
        @endif

        <script>
            window.brandingSettings = @json($brandingSettings ?? []);
        </script>

        {{-- Favicon from branding settings with fallback to default --}}
        <link rel="icon" href="{{ $brandingSettings['app_favicon'] ?? '/1.png' }}" sizes="any">
        <link rel="icon" href="{{ $brandingSettings['app_favicon'] ?? '/1.png' }}" type="image/png">
        <link rel="apple-touch-icon" href="{{ $brandingSettings['app_favicon'] ?? '/1.png' }}">
        <meta name="google-site-verification" content="EmlY0KJCr2wujPIPSTbzkJ1oOSbAnhpsNLj3lumHuOw">
        <meta name="google-site-verification" content="arAUBm8-1lero-eKbXzU-oNIGpSpvuEWEOqHiaCw2bs">

        <?php
            // Halaman publik murni (informasional) tidak perlu hidrasi Vue/Inertia.
            // HTML sudah di-SSR; cukup CSS inline + skrip kecil resources/js/public.ts.
            $__staticPublic = $__inertiaSsrResponse && in_array($page['component'] ?? '', [
                'CustomerWelcome',
                'Public/Hosting/Index',
                'Public/Domains/Index',
                'Public/Domains/Search',
                'Blog/Index',
                'Blog/Category',
                'Blog/Show',
            ], true);
        ?>
        @if ($__staticPublic)
            {{-- Font publik (Instrument Sans + Funnel Display) di-host sendiri, swap. --}}
            <link rel="preload" href="/fonts/instrument-sans-latin.woff2" as="font" type="font/woff2" crossorigin>
            <link rel="preload" href="/fonts/funnel-display-latin.woff2" as="font" type="font/woff2" crossorigin>
            <?php
                $__cssFiles = [];
                $__manifestPath = public_path('build/manifest.json');
                if (is_file($__manifestPath)) {
                    $__manifest = json_decode(file_get_contents($__manifestPath), true) ?: [];
                    $__addCss = function (string $file) use (&$__cssFiles): void {
                        if ($file !== '' && is_file(public_path('build/'.$file))) {
                            $__cssFiles[$file] = true;
                        }
                    };
                    $__collectCss = function (string $key) use (&$__collectCss, &$__addCss, $__manifest): void {
                        if ($key === 'resources/js/app.ts' || empty($__manifest[$key])) {
                            return;
                        }
                        $entry = $__manifest[$key];
                        if (!empty($entry['file']) && str_ends_with($entry['file'], '.css')) {
                            $__addCss($entry['file']);
                        }
                        foreach (($entry['css'] ?? []) as $css) {
                            $__addCss($css);
                        }
                        foreach (($entry['imports'] ?? []) as $import) {
                            $__collectCss($import);
                        }
                    };
                    $__collectCss('resources/css/public.css');
                    $__collectCss("resources/js/pages/{$page['component']}.vue");
                }
            ?>
            @foreach (array_keys($__cssFiles) as $__cssFile)
                <style>{!! file_get_contents(public_path('build/'.$__cssFile)) !!}</style>
            @endforeach
            @vite('resources/js/public.ts')
        @else
            <link rel="preconnect" href="https://fonts.googleapis.com">
            <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
            <link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@300..700&display=swap" rel="stylesheet">
            <link href="https://fonts.googleapis.com/css2?family=Inter:opsz,wght@14..32,400..700&display=swap" rel="stylesheet">
            @vite(['resources/js/app.ts', "resources/js/pages/{$page['component']}.vue"])
        @endif
        @inertiaHead

        {{-- Dynamic CSS variables from branding settings — overrides hardcoded colors in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        {{-- Tipografi konten artikel dari editor (v-html).
             Aturan .prose di komponen Vue (Blog/Show.vue, Admin/Blog/Show.vue) memakai
             <style scoped>, sehingga TIDAK berlaku untuk elemen hasil v-html karena
             elemen tersebut tidak punya atribut data-v-*. Tipografi efektif didefinisikan
             di sini supaya berlaku di pratinjau admin maupun halaman publik.
             Ruang lingkup dibatasi ke wadah .prose-lg (blog publik) & .prose-gray (admin). --}}
        <style>
            .prose-lg h1, .prose-gray h1,
            .prose-lg h2, .prose-gray h2,
            .prose-lg h3, .prose-gray h3 {
                font-weight: 700;
                line-height: 1.3;
                margin: 1.75rem 0 0.75rem;
            }
            .prose-lg h1, .prose-gray h1 { font-size: 1.875rem; }
            .prose-lg h2, .prose-gray h2 { font-size: 1.5rem; }
            .prose-lg h3, .prose-gray h3 { font-size: 1.25rem; }
            .prose-lg p, .prose-gray p { margin: 0 0 1rem; line-height: 1.75; }
            .prose-lg ul, .prose-gray ul { list-style: disc; margin: 0 0 1.25rem; padding-left: 1.5rem; }
            .prose-lg ol, .prose-gray ol { list-style: decimal; margin: 0 0 1.25rem; padding-left: 1.5rem; }
            .prose-lg li, .prose-gray li { margin-bottom: 0.5rem; line-height: 1.7; }
            .prose-lg li::marker, .prose-gray li::marker { color: var(--primary, #c96442); }
            .prose-lg strong, .prose-gray strong { font-weight: 700; }
            .prose-lg a, .prose-gray a {
                color: var(--primary, #c96442);
                font-weight: 500;
                text-decoration: underline;
                text-underline-offset: 2px;
            }
            .prose-lg a:hover, .prose-gray a:hover { opacity: 0.85; }
            .prose-lg blockquote, .prose-gray blockquote {
                border-left: 4px solid var(--primary, #c96442);
                margin: 1.5rem 0;
                padding-left: 1rem;
                font-style: italic;
                color: #4b5563;
            }
            .prose-lg code, .prose-gray code {
                background: #f3f4f6;
                border-radius: 0.25rem;
                padding: 0.125rem 0.35rem;
                font-size: 0.875em;
            }
            .prose-lg pre, .prose-gray pre {
                background: #1f2937;
                color: #f9fafb;
                border-radius: 0.5rem;
                margin: 0 0 1.25rem;
                padding: 1rem;
                overflow-x: auto;
            }
            .prose-lg pre code, .prose-gray pre code { background: transparent; color: inherit; padding: 0; }
            .prose-lg img, .prose-gray img { max-width: 100%; height: auto; border-radius: 0.75rem; margin: 1.5rem 0; }
            .prose-lg hr, .prose-gray hr { border: 0; border-top: 1px solid #e5e7eb; margin: 2rem 0; }
            .dark .prose-lg blockquote, .dark .prose-gray blockquote { border-color: #6b7280; color: #d1d5db; }
            .dark .prose-lg code, .dark .prose-gray code { background: #374151; color: #f3f4f6; }

            /* Polesan tipografi halaman artikel publik (.prose-lg) — 19 Sep 2026.
               Ukuran baca lebih besar, jarak antar-seksi lebih lega, aksen warna brand
               untuk marker/kutipan. (Admin tetap memakai .prose-gray apa adanya.) */
            .prose-lg { font-size: 1.0625rem; line-height: 1.8; color: var(--foreground, #141413); }
            .prose-lg h1:first-child, .prose-lg h2:first-child, .prose-lg h3:first-child { margin-top: 0; }
            .prose-lg h2 { margin: 2.5rem 0 0.85rem; font-size: 1.5rem; letter-spacing: -0.01em; }
            .prose-lg h3 { margin: 2rem 0 0.6rem; font-size: 1.2rem; letter-spacing: -0.01em; }
            .prose-lg p { margin: 0 0 1.25rem; line-height: 1.8; }
            .prose-lg ul, .prose-lg ol { margin: 0 0 1.4rem; padding-left: 1.35rem; }
            .prose-lg li { margin-bottom: 0.6rem; line-height: 1.75; }
            .prose-lg strong { font-weight: 600; color: var(--foreground, #141413); }
            .prose-lg a { text-underline-offset: 3px; text-decoration-thickness: 1px; }
            .prose-lg a:hover { opacity: 1; text-decoration-thickness: 2px; }
            .prose-lg blockquote {
                border-left-width: 3px;
                border-radius: 0 0.75rem 0.75rem 0;
                background: rgba(201, 100, 66, 0.06);
                margin: 1.75rem 0;
                padding: 0.9rem 1.25rem;
                color: var(--muted-foreground, #5e5d59);
            }
            .prose-lg img { border-radius: 1rem; margin: 2rem 0; }
            .prose-lg hr { border-top-color: var(--border, #f0eee6); margin: 2.5rem 0; }
            .prose-lg > :last-child { margin-bottom: 0; }
        </style>

        <script>
            (function() {
                var vars = @json(\App\Models\BrandingSetting::getCssVariableMap());
                var root = document.documentElement;
                for (var key in vars) {
                    if (vars.hasOwnProperty(key)) {
                        root.style.setProperty(key, vars[key]);
                    }
                }
            })();
        </script>
    </head>
    <body class="font-sans antialiased">
        @inertia
    </body>
</html>
