<?php

namespace App\Providers;

use App\Models\BrandingSetting;
use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Models\Invoice;
use App\Observers\InvoiceObserver;
use Illuminate\Support\ServiceProvider;
use App\Observers\BlogContentObserver;
use Inertia\Inertia;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Kredit AI otomatis saat invoice topup lunas
        Invoice::observe(InvoiceObserver::class);

        // Build ulang halaman publik static saat artikel/kategori blog berubah.
        BlogPost::observe(BlogContentObserver::class);
        BlogCategory::observe(BlogContentObserver::class);

        // Share branding settings with all Inertia views
        Inertia::share('brandingSettings', function () {
            $brandingSettings = [];

            try {
                // Check if branding_settings table exists before querying
                if (\Schema::hasTable('branding_settings')) {
                    // Use fresh query to ensure we get the latest data
                    $settings = BrandingSetting::where('is_active', true)->orderBy('key')->get();

                    foreach ($settings as $setting) {
                        $brandingSettings[$setting->key] = $setting->value;
                    }
                }
            } catch (\Exception $e) {
                // Database connection failed, return empty settings
                // This prevents errors during deployment or when database is not available
                $brandingSettings = [];
            }

            return $brandingSettings;
        });

        // Share branding settings with all Blade views
        $brandingSettings = [];

        try {
            // Check if branding_settings table exists before querying
            if (\Schema::hasTable('branding_settings')) {
                // Use fresh query to ensure we get the latest data
                $settings = BrandingSetting::where('is_active', true)->orderBy('key')->get();

                foreach ($settings as $setting) {
                    $brandingSettings[$setting->key] = $setting->value;
                }
            }
        } catch (\Exception $e) {
            // Database connection failed, return empty settings
            // This prevents errors during deployment or when database is not available
            $brandingSettings = [];
        }

        view()->share('brandingSettings', $brandingSettings);
    }
}
