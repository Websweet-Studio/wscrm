<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Antrian build Astro untuk halaman publik.
 *
 * Perubahan blog menulis token ke file pending lalu menjalankan `astro:publish`
 * sebagai proses latar belakang. Perintah tersebut memakai lock dan token yang
 * sama, sehingga beberapa perubahan beruntun cukup menghasilkan satu build
 * final (dan build ulang jika ada perubahan saat build sedang berjalan).
 */
class AstroPublisher
{
    public const PENDING_FILE = 'framework/astro-build.pending';

    public const BUILT_FILE = 'framework/astro-build.built';

    public const LOCK_FILE = 'framework/astro-build.lock';

    public static function request(): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        try {
            self::markPending();
            self::spawn();
        } catch (Throwable $e) {
            Log::warning('Gagal memicu build Astro otomatis', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    public static function markPending(): string
    {
        $token = (string) Str::uuid();
        File::ensureDirectoryExists(storage_path('framework'));
        File::put(storage_path(self::PENDING_FILE), $token);

        return $token;
    }

    public static function pendingToken(): string
    {
        return trim((string) @file_get_contents(storage_path(self::PENDING_FILE)));
    }

    public static function builtToken(): string
    {
        return trim((string) @file_get_contents(storage_path(self::BUILT_FILE)));
    }

    public static function markBuilt(string $token): void
    {
        File::ensureDirectoryExists(storage_path('framework'));
        File::put(storage_path(self::BUILT_FILE), $token);
    }

    public static function logPath(): string
    {
        return storage_path('logs/astro-publish.log');
    }

    private static function spawn(): void
    {
        $php = is_executable(PHP_BINDIR.'/php') ? PHP_BINDIR.'/php' : '/usr/bin/php';
        $nohup = is_executable('/usr/bin/nohup') ? '/usr/bin/nohup' : 'nohup';
        $artisan = base_path('artisan');
        $log = self::logPath();

        File::ensureDirectoryExists(dirname($log));

        // 9>&- menutup fd lock milik wrapper cron agar build latar belakang
        // tidak menahan lock job cron yang memicunya.
        $command = sprintf(
            '%s %s %s astro:publish >> %s 2>&1 < /dev/null 9>&- &',
            escapeshellarg($nohup),
            escapeshellarg($php),
            escapeshellarg($artisan),
            escapeshellarg($log),
        );

        if (function_exists('exec')) {
            @exec($command);

            return;
        }

        // Fallback bila exec dimatikan: tetap build setelah response selesai.
        app()->terminating(static function (): void {
            \Illuminate\Support\Facades\Artisan::call('astro:publish');
        });
    }
}
