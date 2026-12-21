<?php

namespace App\Http\Middleware;

use App\Models\BrandingSetting;
use App\Models\Employee;
use App\Models\Task;
use Illuminate\Foundation\Inspiring;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        [$message, $author] = str(Inspiring::quotes()->random())->explode('-');

        $customerBadges = [];
        if ($customer = $request->user('customer')) {
            $customerBadges = Cache::remember('badges:customer:'.$customer->id, now()->addSeconds(30), function () use ($customer) {
                return [
                    'unpaid_invoices' => $customer->invoices()
                        ->whereIn('status', ['pending', 'sent', 'overdue'])
                        ->count(),
                    'pending_orders' => $customer->orders()
                        ->whereIn('status', ['pending', 'processing'])
                        ->count(),
                ];
            });
        }

        $adminBadges = [];
        if ($user = $request->user()) {
            $adminBadges = Cache::remember('badges:admin:'.$user->id, now()->addSeconds(30), function () use ($user) {
                $department = Employee::where('user_id', $user->id)->value('department');
                $pendingTasksCount = Task::query()
                    ->where('status', '!=', 'done')
                    ->where(function ($q) use ($user, $department) {
                        $q->where('assigned_user_id', $user->id);
                        if ($department) {
                            $q->orWhere('assigned_department', $department);
                        }
                    })
                    ->count();
                $unassignedTodoCount = Task::query()
                    ->where('status', 'todo')
                    ->whereNull('assigned_user_id')
                    ->where('created_by_user_id', $user->id)
                    ->count();
                $inProgressCount = Task::query()
                    ->where('status', 'in_progress')
                    ->where(function ($q) use ($user) {
                        $q->where('assigned_user_id', $user->id)
                            ->orWhere('created_by_user_id', $user->id);
                    })
                    ->count();
                $todoAssignedToMeCount = Task::query()
                    ->where('status', 'todo')
                    ->where('assigned_user_id', $user->id)
                    ->count();

                return [
                    'pending_tasks' => $pendingTasksCount,
                    'tasks_unassigned_todo' => $unassignedTodoCount,
                    'tasks_in_progress' => $inProgressCount,
                    'tasks_todo_assigned' => $todoAssignedToMeCount,
                    'unread_notifications' => $user->unreadNotifications()->count(),
                ];
            });
        }

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'brandingSettings' => BrandingSetting::getAllActive()->pluck('value', 'key'),
            'app_url' => rtrim(config('app.url'), '/'),
            // Meta server-side untuk crawler yang tidak menjalankan JS (OG/WhatsApp).
            // View::share supaya variabel $seo juga tersedia di app.blade.php.
            'seo' => tap($this->seoFor($request), fn ($seo) => \Illuminate\Support\Facades\View::share('seo', $seo)),
            'auth' => [
                'user' => $request->user(), // Admin user (web guard)
                'customer' => $request->user('customer'), // Customer user (customer guard)
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'customerBadges' => $customerBadges,
            'adminBadges' => $adminBadges,
            'csrf_token' => csrf_token(),
            'flash' => [
                'toast' => $request->session()->get('toast'),
                'error' => $request->session()->get('error'),
                'success' => $request->session()->get('success'),
                'tool_result' => $request->session()->get('tool_result'),
            ],
        ];
    }

    /**
     * Meta deskriptif untuk tag head server-side pada halaman publik.
     *
     * Panjang dijaga: judul final (dengan " - {brand}") maks 60 karakter,
     * deskripsi maks 160 karakter. Artikel memakai meta_title/meta_description
     * dari admin bila diisi.
     *
     * @return array<string, string|null>
     */
    private function seoFor(Request $request): array
    {
        $brand = BrandingSetting::getValue('app_name') ?: config('app.name');
        $defaultImage = url('/og-default.png');

        $seo = ['title' => null, 'description' => null, 'ogType' => 'website', 'image' => $defaultImage, 'robots' => null];

        switch ($request->route()?->getName()) {
            case 'home':
                $seo['title'] = 'Hosting, Domain & Website untuk Bisnis Anda';
                $seo['description'] = 'Hosting dan domain dengan harga tertera di muka, plus jasa pembuatan website sampai online. Semua bisa dipesan lewat WhatsApp.';
                break;
            case 'public.hosting.index':
                $seo['title'] = 'Paket Shared Hosting & VPS Profesional';
                $seo['description'] = 'Harga hosting dan VPS per tahun dengan SSL, backup harian, dan panel kontrol. Naik kelas kapan saja tanpa pindah server.';
                break;
            case 'public.domains.index':
                $seo['title'] = 'Registrasi Domain & Cek Harga';
                $seo['description'] = 'Harga registrasi, transfer, dan perpanjangan domain per tahun, transparan. Cek ketersediaan nama domain Anda langsung di sini.';
                break;
            case 'public.demos.index':
                $seo['title'] = 'Demo Website & Template';
                $seo['description'] = 'Contoh website yang sudah jadi untuk UMKM, sekolah, properti, dan lainnya. Bisa dibuka langsung di browser, bukan tangkapan layar.';
                break;
            case 'blog.index':
                $seo['title'] = 'Blog Hosting, Domain & Website untuk Pemilik Usaha';
                $seo['description'] = 'Panduan teknis hosting, domain, dan website untuk pemilik usaha: cara memilih layanan, harga wajar, dan tips praktis dari tim WebSweetStudio.';
                break;
            case 'blog.show':
                $post = $request->route('blogPost');
                if ($post) {
                    $meta = is_array($post->meta_data ?? null) ? $post->meta_data : [];
                    $seo['title'] = trim((string) ($meta['meta_title'] ?? '')) ?: $post->title;
                    $seo['description'] = trim((string) ($meta['meta_description'] ?? '')) ?: ($post->excerpt ?: $post->title);
                    $seo['ogType'] = 'article';
                    $seo['image'] = $post->featured_image_url ?: $defaultImage;
                }
                break;
            case 'blog.category':
                $category = $request->route('category');
                if ($category) {
                    $seo['title'] = $category->name.' - Blog';
                    $description = trim((string) $category->description);
                    if (mb_strlen($description) < 120) {
                        $description = ($description === '' ? '' : rtrim($description, '.').'. ')
                            .'Kumpulan artikel praktis seputar '.mb_strtolower($category->name)
                            .' untuk pemilik usaha yang ingin website-nya online dan terawat.';
                    }
                    $seo['description'] = $description;
                }
                break;
        }

        // Judul final = judul halaman + " - {brand}" (ditambahkan titleCallback Inertia).
        if ($seo['title']) {
            $max = max(20, 60 - mb_strlen(' - '.$brand));
            $seo['title'] = Str::limit($seo['title'], $max, '', true);
        }
        if ($seo['description']) {
            $seo['description'] = Str::limit($seo['description'], 160, '', true);
        }

        // Halaman auth/form internal tidak perlu masuk indeks: tipis dan duplikatif.
        if (in_array($request->route()?->getName(), [
            'login',
            'register',
            'customer.register',
            'password.request',
            'password.reset',
            'password.confirm',
            'verification.notice',
        ], true)) {
            $seo['robots'] = 'noindex, follow';
        }

        return $seo;
    }
}
