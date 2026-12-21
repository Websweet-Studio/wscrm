<?php

namespace App\Observers;

use App\Models\BlogCategory;
use App\Models\BlogPost;
use App\Services\AstroPublisher;
use Illuminate\Support\Facades\DB;

/**
 * Setiap artikel/kategori blog berubah, halaman static Astro dibangun ulang
 * di latar belakang. Dijalankan setelah commit agar build membaca data final.
 */
class BlogContentObserver
{
    public function saved(BlogPost|BlogCategory $model): void
    {
        $this->publish();
    }

    public function deleted(BlogPost|BlogCategory $model): void
    {
        $this->publish();
    }

    private function publish(): void
    {
        $publish = static function (): void {
            AstroPublisher::request();
        };

        if (DB::transactionLevel() > 0) {
            DB::afterCommit($publish);

            return;
        }

        $publish();
    }
}
