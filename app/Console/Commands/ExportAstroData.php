<?php

namespace App\Console\Commands;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\BrandingSetting;
use App\Models\DemoCategory;
use App\Models\DemoPackage;
use App\Models\DemoWebsite;
use App\Models\DomainPrice;
use App\Models\HostingPlan;
use App\Models\ServicePlan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;

class ExportAstroData extends Command
{
    protected $signature = 'astro:export {--output= : Path file JSON tujuan}';

    protected $description = 'Ekspor data halaman publik dari database untuk build Astro statis';

    public function handle(): int
    {
        $branding = BrandingSetting::getAllActive()->pluck('value', 'key')->toArray();

        $domainPrices = DomainPrice::active()
            ->orderBy('selling_price')
            ->get()
            ->toArray();

        $hostingPlans = HostingPlan::active()
            ->orderBy('selling_price')
            ->get()
            ->toArray();

        $servicePlans = ServicePlan::where('is_active', true)
            ->orderBy('price')
            ->get()
            ->toArray();

        $demoKategori = DemoCategory::active()
            ->ordered()
            ->get()
            ->map(fn (DemoCategory $cat) => [
                'name' => $cat->name,
                'slug' => $cat->slug,
                'jumlah' => DemoWebsite::active()
                    ->where('demo_category_id', $cat->id)
                    ->count(),
            ])
            ->filter(fn (array $cat) => $cat['jumlah'] > 0)
            ->sortByDesc('jumlah')
            ->take(4)
            ->values()
            ->all();

        $demoCategories = DemoCategory::active()
            ->ordered()
            ->get()
            ->map(fn (DemoCategory $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'slug' => $cat->slug,
            ])
            ->values()
            ->all();

        $demoPackages = DemoPackage::active()
            ->ordered()
            ->get()
            ->map(fn (DemoPackage $pkg) => [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'slug' => $pkg->slug,
            ])
            ->values()
            ->all();

        $demos = DemoWebsite::active()
            ->with(['demoCategory', 'demoPackages'])
            ->ordered()
            ->get()
            ->map(fn (DemoWebsite $demo) => [
                'id' => $demo->id,
                'title' => $demo->title,
                'url' => $demo->url,
                'category' => $demo->demoCategory?->name,
                'category_slug' => $demo->demoCategory?->slug,
                'packages' => $demo->demoPackages->map(fn (DemoPackage $pkg) => [
                    'id' => $pkg->id,
                    'name' => $pkg->name,
                    'slug' => $pkg->slug,
                ])->values()->all(),
                'featured_image' => $demo->featured_image_url,
                'description' => $demo->description,
            ])
            ->values()
            ->all();

        $blogCategories = BlogCategory::active()
            ->ordered()
            ->withCount(['publishedPosts'])
            ->get()
            ->map(fn (BlogCategory $category) => array_merge($category->toArray(), [
                'published_posts_count' => (int) $category->published_posts_count,
            ]))
            ->values()
            ->all();

        $blogPosts = BlogPost::with(['category', 'author'])
            ->published()
            ->latest('published_at')
            ->get()
            ->map(function (BlogPost $post) {
                $data = $post->toArray();
                unset($data['user_id'], $data['meta_data']);

                $meta = is_array($post->meta_data) ? $post->meta_data : [];
                $data['seo_title'] = trim((string) ($meta['meta_title'] ?? '')) ?: $post->title;
                $data['seo_description'] = trim((string) ($meta['meta_description'] ?? '')) ?: ($post->excerpt ?: $post->title);
                $data['category'] = $post->category?->toArray();
                $data['author'] = ['name' => $post->author?->name ?? (BrandingSetting::getValue('app_name') ?: config('app.name'))];

                return $data;
            })
            ->values()
            ->all();

        $payload = [
            'generated_at' => now()->toIso8601String(),
            'app_url' => rtrim((string) config('app.url'), '/'),
            'branding' => $branding,
            'css_variables' => BrandingSetting::getCssVariableMap(),
            'company_whatsapp' => BrandingSetting::getValue('company_whatsapp'),
            'home' => [
                'domainPrices' => $domainPrices,
                'hostingPlans' => $hostingPlans,
                'servicePlans' => $servicePlans,
                'companyWhatsapp' => BrandingSetting::getValue('company_whatsapp'),
                'demoKategori' => $demoKategori,
            ],
            'hosting' => [
                'hostingPlans' => $hostingPlans,
            ],
            'domains' => [
                'domainPrices' => $domainPrices,
            ],
            'demos' => [
                'demos' => $demos,
                'categories' => $demoCategories,
                'packages' => $demoPackages,
            ],
            'blog' => [
                'categories' => $blogCategories,
                'posts' => $blogPosts,
            ],
        ];

        $path = $this->option('output') ?: base_path('astro/src/data/public.json');
        File::ensureDirectoryExists(dirname($path));
        File::put(
            $path,
            json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)
        );

        $this->info("Data publik diekspor ke {$path}");
        $this->line(sprintf(
            'Ringkasan: %d domain, %d hosting, %d demo, %d artikel, %d kategori blog',
            count($domainPrices),
            count($hostingPlans),
            count($demos),
            count($blogPosts),
            count($blogCategories),
        ));

        return self::SUCCESS;
    }
}
