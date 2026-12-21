<?php

use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Illuminate\Http\Request;

Route::get('/', function () {
    $domainPrices = \App\Models\DomainPrice::active()->orderBy('selling_price')->get();
    $hostingPlans = \App\Models\HostingPlan::active()->orderBy('selling_price')->get();
    $servicePlans = \App\Models\ServicePlan::where('is_active', true)
        ->orderBy('price')
        ->get();

    $companyWhatsapp = \App\Models\BrandingSetting::getValue('company_whatsapp');

    $demoKategori = \App\Models\DemoCategory::active()
        ->ordered()
        ->get()
        ->map(fn ($cat) => [
            'name' => $cat->name,
            'slug' => $cat->slug,
            'jumlah' => \App\Models\DemoWebsite::active()
                ->where('demo_category_id', $cat->id)
                ->count(),
        ])
        ->filter(fn ($cat) => $cat['jumlah'] > 0)
        ->sortByDesc('jumlah')
        ->take(4)
        ->values();

    return Inertia::render('CustomerWelcome', [
        'domainPrices' => $domainPrices,
        'hostingPlans' => $hostingPlans,
        'servicePlans' => $servicePlans,
        'companyWhatsapp' => $companyWhatsapp,
        'demoKategori' => $demoKategori,
    ]);
})->name('home');

// Public hosting and domain pages (accessible without login)
Route::get('/hosting', [App\Http\Controllers\HostingPlanController::class, 'publicIndex'])->name('public.hosting.index');
Route::get('/domains', [App\Http\Controllers\DomainPriceController::class, 'publicIndex'])->name('public.domains.index');
Route::get('/domains/search', [App\Http\Controllers\DomainPriceController::class, 'publicSearch'])->name('public.domains.search');
Route::get('/api/public/domains/search', [App\Http\Controllers\DomainPriceController::class, 'publicSearchApi'])
    ->middleware('throttle:30,1')
    ->name('api.public.domains.search');
Route::get('/demo-web', [App\Http\Controllers\DemoWebsiteController::class, 'publicPage'])->name('public.demos.index');
Route::get('/demo-web/embed', [App\Http\Controllers\DemoWebsiteController::class, 'embedListing'])->name('public.demos.embed');
Route::get('/demo-web/embed.js', [App\Http\Controllers\DemoWebsiteController::class, 'embedJs'])->name('public.demos.embedJs');
Route::get('/demo-web/embed/{id}', [App\Http\Controllers\DemoWebsiteController::class, 'embed'])->name('public.demos.embed-single');

// Public demo website API
Route::get('/api/demos', [App\Http\Controllers\DemoWebsiteController::class, 'publicIndex'])->name('api.demos.index');
Route::get('/api/demos/{demoWebsite}', [App\Http\Controllers\DemoWebsiteController::class, 'publicShow'])->name('api.demos.show');
Route::get('/api/oembed', [App\Http\Controllers\DemoWebsiteController::class, 'oembed'])->name('api.oembed');

// Public blog pages (accessible without login)
Route::get('/blog', [App\Http\Controllers\BlogController::class, 'index'])->name('blog.index');
Route::get('/blog/feed', function () {
    $base = rtrim(config('app.url'), '/');
    $posts = \App\Models\BlogPost::published()
        ->with('author')
        ->orderByDesc('published_at')
        ->limit(20)
        ->get(['title', 'slug', 'excerpt', 'published_at', 'user_id']);

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n"
        .'<rss version="2.0"><channel>'
        .'<title>'.htmlspecialchars(config('app.name').' — Blog', ENT_XML1).'</title>'
        .'<link>'.$base.'/blog</link>'
        .'<description>Panduan hosting, domain, dan website dari WebSweetStudio</description>';
    foreach ($posts as $post) {
        $xml .= '<item>'
            .'<title>'.htmlspecialchars($post->title, ENT_XML1).'</title>'
            .'<link>'.$base.'/blog/'.$post->slug.'</link>'
            .'<guid>'.$base.'/blog/'.$post->slug.'</guid>'
            .'<pubDate>'.$post->published_at->toRfc2822String().'</pubDate>'
            .'<description>'.htmlspecialchars($post->excerpt ?? '', ENT_XML1).'</description>'
            .'</item>';
    }
    $xml .= '</channel></rss>';

    return response($xml, 200, ['Content-Type' => 'application/rss+xml']);
})->name('blog.feed');

Route::get('/blog/{blogPost:slug}', [App\Http\Controllers\BlogController::class, 'show'])->name('blog.show');
Route::get('/blog/category/{category:slug}', [App\Http\Controllers\BlogController::class, 'category'])->name('blog.category');

// Sitemap & RSS untuk mesin pencari
Route::get('/sitemap.xml', function () {
    $base = rtrim(config('app.url'), '/');
    $urls = [
        ['loc' => $base.'/', 'priority' => '1.0'],
        ['loc' => $base.'/hosting', 'priority' => '0.9'],
        ['loc' => $base.'/domains', 'priority' => '0.9'],
        ['loc' => $base.'/demo-web', 'priority' => '0.8'],
        ['loc' => $base.'/blog', 'priority' => '0.8'],
    ];

    $posts = \App\Models\BlogPost::published()
        ->orderByDesc('published_at')
        ->get(['slug', 'updated_at']);
    foreach ($posts as $post) {
        $urls[] = ['loc' => $base.'/blog/'.$post->slug, 'lastmod' => $post->updated_at->toAtomString(), 'priority' => '0.7'];
    }

    $categories = \App\Models\BlogCategory::query()
        ->whereHas('publishedPosts')
        ->get(['slug']);
    foreach ($categories as $category) {
        $urls[] = ['loc' => $base.'/blog/category/'.$category->slug, 'priority' => '0.6'];
    }

    $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
    foreach ($urls as $url) {
        $xml .= '<url><loc>'.htmlspecialchars($url['loc'], ENT_XML1).'</loc>'
            .(isset($url['lastmod']) ? '<lastmod>'.$url['lastmod'].'</lastmod>' : '')
            .'<priority>'.$url['priority'].'</priority></url>';
    }
    $xml .= '</urlset>';

    return response($xml, 200, ['Content-Type' => 'application/xml']);
})->name('sitemap');


// Agent AI endpoint — insert blog post via Bearer token
Route::post('/api/agent/blog', [App\Http\Controllers\Api\AgentBlogController::class, 'store'])
    ->middleware('agent.auth');

// API data klien untuk mitra (app.digitalkonsultan.com) — Bearer DK_DATA_TOKEN, hanya baca.
Route::middleware(['dk.auth', 'throttle:120,1'])->prefix('api/dk')->group(function () {
    Route::get('/ping', [App\Http\Controllers\Api\DkCustomerController::class, 'ping']);
    Route::get('/ringkasan', [App\Http\Controllers\Api\DkCustomerController::class, 'ringkasan']);
    Route::get('/klien', [App\Http\Controllers\Api\DkCustomerController::class, 'klien']);
    Route::get('/klien/{customer}', [App\Http\Controllers\Api\DkCustomerController::class, 'klienDetail']);
    Route::get('/layanan/jatuh-tempo', [App\Http\Controllers\Api\DkCustomerController::class, 'jatuhTempo']);
    Route::get('/domains', [App\Http\Controllers\Api\DkCustomerController::class, 'domains']);
});

// Chatbot AI publik untuk pengunjung (customer service)
Route::post('/api/public/ai-chat', [App\Http\Controllers\Api\PublicAiChatController::class, 'chat'])
    ->middleware('throttle:30,1');

// Services catalog (require authentication)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/services', [App\Http\Controllers\ServicePlanController::class, 'index'])->name('services.index');
    Route::get('/services/{servicePlan}', [App\Http\Controllers\ServicePlanController::class, 'show'])->name('service-plans.show');
});

// API endpoints
Route::post('/api/domains/availability', [App\Http\Controllers\DomainPriceController::class, 'checkAvailability'])
    ->middleware('throttle:30,1')
    ->name('api.domains.availability');

Route::get('/api/username/check', [App\Http\Controllers\Api\UsernameController::class, 'checkAvailability'])
    ->middleware('throttle:60,1')
    ->name('api.username.check');

Route::get('/api/customer/username/check', [App\Http\Controllers\Api\CustomerUsernameController::class, 'checkAvailability'])
    ->middleware('throttle:60,1')
    ->name('api.customer.username.check');

Route::get('dashboard', [App\Http\Controllers\DashboardController::class, 'index'])
    ->middleware(['auth'])
    ->name('dashboard');

Route::get('admin', function () {
    return redirect('/dashboard');
})->middleware(['auth', 'verified']);

Route::post('/_boost/browser-logs', function (Request $request) {
    return response()->noContent();
});

require __DIR__ . '/settings.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/orders.php';
require __DIR__ . '/customer.php';
require __DIR__ . '/admin.php';
