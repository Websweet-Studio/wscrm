<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Klien MCP backend untuk server hosting Sweet (mcp.sweet.web.id).
 *
 * Gateway pelanggan hanya memanggil alat baca yang diizinkan; kredensial admin
 * server tidak pernah dikirim ke klien.
 */
class SweetHostingMcpClient
{
    public const CALLABLE_TOOLS = ['daftar_akun', 'detail_akun', 'daftar_paket'];

    private const TOOLS_CACHE_KEY = 'sweet_hosting_mcp_tools_v1';

    private const ACCOUNTS_CACHE_KEY = 'sweet_hosting_mcp_accounts_v1';

    private const TOOL_DESCRIPTIONS = [
        'daftar_akun' => 'Lihat daftar akun hosting milik Anda di WebSweet Studio. Bisa difilter berdasarkan nama akun/domain/email, status, paket, atau tipe akun. Hasil hanya-baca.',
        'detail_akun' => 'Ambil detail satu akun hosting milik Anda: domain, paket, status, email, pemakaian disk/bandwidth, dan jumlah domain/email/FTP/database. Hanya-baca.',
        'daftar_paket' => 'Lihat daftar paket hosting yang tersedia, atau detail satu paket (kuota, bandwidth, batas fitur).',
    ];

    /**
     * Daftar alat MCP yang boleh dilihat pelanggan (skema dari server Sweet).
     *
     * @return array<int, array<string, mixed>>
     */
    public function allowedTools(): array
    {
        return Cache::remember(self::TOOLS_CACHE_KEY, 600, function () {
            $result = $this->rpc('tools/list');
            $tools = is_array($result['tools'] ?? null) ? $result['tools'] : [];

            $allowed = [];
            foreach ($tools as $tool) {
                $name = $tool['name'] ?? null;
                if (! is_string($name) || ! in_array($name, self::CALLABLE_TOOLS, true)) {
                    continue;
                }

                if (isset(self::TOOL_DESCRIPTIONS[$name])) {
                    $tool['description'] = self::TOOL_DESCRIPTIONS[$name];
                }
                $allowed[] = $tool;
            }

            return $allowed;
        });
    }

    /**
     * Semua akun DirectAdmin pada server Sweet (ter-cache singkat).
     *
     * @return array<int, array{username: string, domain: string, package: string, status: string, type: string, email: string, suspended: bool, raw: string}>
     */
    public function accounts(): array
    {
        return Cache::remember(self::ACCOUNTS_CACHE_KEY, 30, function () {
            $result = $this->callTool('daftar_akun', ['batas' => 1000]);
            $text = $this->textFromResult($result);

            $accounts = [];
            foreach (preg_split('/\r?\n/', $text) ?: [] as $line) {
                if (! str_starts_with($line, '- ')) {
                    continue;
                }

                $parts = explode(' | ', substr($line, 2), 6);
                if (count($parts) < 5) {
                    continue;
                }

                $package = trim($parts[2]);
                if (str_starts_with(strtolower($package), 'paket ')) {
                    $package = trim(substr($package, 6));
                }

                $status = strtolower(trim($parts[3]));
                $accounts[] = [
                    'username' => trim($parts[0]),
                    'domain' => strtolower(preg_replace('/^www\./i', '', trim($parts[1]))),
                    'package' => $package,
                    'status' => $status,
                    'type' => strtolower(trim($parts[4])),
                    'email' => trim($parts[5] ?? ''),
                    'suspended' => $status === 'suspend',
                    'raw' => $line,
                ];
            }

            return $accounts;
        });
    }

    /**
     * Teruskan panggilan alat MCP ke server Sweet.
     *
     * @return array<string, mixed> Hasil MCP (content, isError)
     */
    public function callTool(string $name, array $arguments): array
    {
        $result = $this->rpc('tools/call', [
            'name' => $name,
            'arguments' => $arguments,
        ]);

        if (! isset($result['content']) || ! is_array($result['content'])) {
            throw new RuntimeException('Balasan alat MCP tidak lengkap.');
        }

        return $result;
    }

    /**
     * @return string
     */
    public function textFromResult(array $result): string
    {
        $texts = [];
        foreach ($result['content'] ?? [] as $item) {
            if (is_array($item) && ($item['type'] ?? null) === 'text' && is_string($item['text'] ?? null)) {
                $texts[] = $item['text'];
            }
        }

        return implode("\n", $texts);
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    private function rpc(string $method, array $params = []): array
    {
        $payload = [
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
        ];
        if ($params !== []) {
            $payload['params'] = $params;
        }

        $data = $this->post($payload);

        if (isset($data['error'])) {
            $message = is_array($data['error']) ? ($data['error']['message'] ?? 'unknown') : 'unknown';
            throw new RuntimeException('MCP upstream error: '.$message);
        }

        $result = $data['result'] ?? null;
        if (! is_array($result)) {
            throw new RuntimeException('Balasan MCP upstream tidak dikenali.');
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function post(array $payload): array
    {
        $url = (string) config('services.sweet_mcp.url', '');
        $token = (string) config('services.sweet_mcp.token', '');
        if ($url === '' || $token === '') {
            throw new RuntimeException('MCP hosting belum dikonfigurasi.');
        }

        $response = Http::withToken($token)
            ->acceptJson()
            ->timeout((int) config('services.sweet_mcp.timeout', 45))
            ->post($url, $payload);

        if (! $response->successful()) {
            Log::warning('Sweet hosting MCP HTTP error', ['status' => $response->status()]);
            throw new RuntimeException('Layanan hosting menolak permintaan (HTTP '.$response->status().').');
        }

        $data = $response->json();
        if (! is_array($data)) {
            throw new RuntimeException('Balasan MCP upstream bukan JSON yang valid.');
        }

        return $data;
    }
}
