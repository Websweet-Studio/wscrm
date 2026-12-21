<?php

namespace App\Console\Commands;

use App\Services\AstroPublisher;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class PublishAstro extends Command
{
    protected $signature = 'astro:publish {--force : Paksa build walau tidak ada perubahan tertunda}';

    protected $description = 'Ekspor data publik, build Astro, lalu deploy halaman static ke web root';

    public function handle(): int
    {
        $lockPath = storage_path(AstroPublisher::LOCK_FILE);
        File::ensureDirectoryExists(dirname($lockPath));

        $lock = fopen($lockPath, 'c');
        if ($lock === false) {
            $this->error('Tidak dapat membuka lock build Astro: '.$lockPath);

            return self::FAILURE;
        }

        if (! flock($lock, LOCK_EX)) {
            fclose($lock);
            $this->error('Gagal mengunci build Astro.');

            return self::FAILURE;
        }

        try {
            if ($this->option('force')) {
                AstroPublisher::markPending();
            }

            while (true) {
                $pending = AstroPublisher::pendingToken();
                $built = AstroPublisher::builtToken();

                if ($pending === '' || $pending === $built) {
                    $this->info('Tidak ada perubahan konten publik; build dilewati.');

                    return self::SUCCESS;
                }

                $this->info('Membangun halaman publik Astro...');

                if ($this->call('astro:export') !== self::SUCCESS) {
                    throw new RuntimeException('astro:export gagal.');
                }

                $this->buildAstro();
                $this->deployStatic();
                AstroPublisher::markBuilt($pending);

                $this->info('Build dan deploy Astro selesai.');

                // Perubahan bisa masuk saat build berlangsung; build ulang agar
                // artikel/kategori terbaru tidak tertinggal dari hasil deploy.
                if (AstroPublisher::pendingToken() === $pending) {
                    return self::SUCCESS;
                }

                $this->info('Ada perubahan baru saat build; membangun ulang...');
            }
        } catch (Throwable $e) {
            $this->error('Build Astro gagal: '.$e->getMessage());

            return self::FAILURE;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    private function buildAstro(): void
    {
        $astroRoot = base_path('astro');
        $entry = base_path('node_modules/astro/bin/astro.mjs');

        if (! is_dir($astroRoot) || ! is_file($entry)) {
            throw new RuntimeException('Sumber Astro atau binary Astro tidak ditemukan.');
        }

        $node = is_executable('/usr/bin/node') ? '/usr/bin/node' : 'node';
        $process = new Process([$node, $entry, 'build'], $astroRoot, ['HOME' => '/tmp'], null, 300);
        $process->run();

        if (! $process->isSuccessful()) {
            $detail = trim($process->getErrorOutput()."\n".$process->getOutput());

            throw new RuntimeException(
                'astro build exit '.$process->getExitCode().': '.mb_substr($detail, -1500)
            );
        }
    }

    private function deployStatic(): void
    {
        $dist = base_path('astro/dist');
        $webRoot = rtrim(dirname(base_path()), '/');

        if (! is_file($dist.'/index.html') || ! is_file($webRoot.'/index.php') || ! is_dir($webRoot.'/wscrm')) {
            throw new RuntimeException('Lokasi hasil build atau web root deploy tidak valid.');
        }

        $dirs = ['_astro', 'blog', 'domains', 'demo-web', 'hosting'];

        foreach ($dirs as $dir) {
            if (! is_dir($dist.'/'.$dir)) {
                throw new RuntimeException('Direktori hasil build tidak lengkap: '.$dir);
            }

            File::ensureDirectoryExists($webRoot.'/'.$dir);
        }

        // Salin aset baru lebih dulu tanpa menghapus aset lama, supaya halaman
        // lama yang masih memuat aset lama tidak 404 selama deploy.
        $this->runRsync($dist.'/_astro/', $webRoot.'/_astro/', false);

        foreach (['blog', 'domains', 'demo-web', 'hosting'] as $dir) {
            $this->runRsync($dist.'/'.$dir.'/', $webRoot.'/'.$dir.'/', true);
        }

        $tmpIndex = $webRoot.'/.index.html.tmp-'.getmypid();
        if (! @copy($dist.'/index.html', $tmpIndex)) {
            throw new RuntimeException('Gagal menyalin index.html Astro.');
        }

        @chmod($tmpIndex, 0644);

        if (! @rename($tmpIndex, $webRoot.'/index.html')) {
            @unlink($tmpIndex);

            throw new RuntimeException('Gagal memasang index.html Astro.');
        }

        // Bersihkan aset lama setelah semua HTML menunjuk aset baru.
        $this->runRsync($dist.'/_astro/', $webRoot.'/_astro/', true);
    }

    private function runRsync(string $source, string $target, bool $delete): void
    {
        $rsync = is_executable('/usr/bin/rsync') ? '/usr/bin/rsync' : 'rsync';
        $command = [$rsync, '-a', '--chmod=D755,F644'];

        if ($delete) {
            $command[] = '--delete';
        }

        $command[] = $source;
        $command[] = $target;

        $process = new Process($command, null, null, null, 120);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new RuntimeException(
                'rsync gagal (exit '.$process->getExitCode().'): '.trim($process->getErrorOutput())
            );
        }
    }
}
