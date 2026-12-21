<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AiCredit;
use App\Models\Order;
use App\Services\SweetHostingMcpClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Gateway MCP hosting untuk pelanggan WebSweet Studio.
 *
 * Autentikasi memakai API key AI pelanggan (Authorization: Bearer <key>).
 * Cakupan data ditentukan dari domain pada order aktif pelanggan; hanya akun
 * DirectAdmin milik pelanggan yang bisa dilihat. Semua alat hanya-baca.
 */
class HostingMcpController extends Controller
{
    private const PROTOCOL_VERSIONS = ['2025-11-25', '2025-06-18', '2025-03-26', '2024-11-05'];

    private const MAX_BODY = 1048576;

    public function __construct(private SweetHostingMcpClient $mcp) {}

    /**
     * Info publik koneksi MCP hosting.
     */
    public function info(): JsonResponse
    {
        return response()->json([
            'name' => 'WebSweet Hosting MCP',
            'endpoint' => url('/api/mcp/hosting'),
            'transport' => 'streamable-http (stateless JSON-RPC POST)',
            'auth' => 'Authorization: Bearer <API key customer; sama dengan API key AI>',
            'read_only' => true,
            'tools' => SweetHostingMcpClient::CALLABLE_TOOLS,
            'scope' => 'Hanya akun hosting milik customer yang terdaftar di order (active/suspended/expired).',
        ]);
    }

    /**
     * Endpoint Streamable HTTP untuk agent MCP (Hermes, Claude Code, dsb).
     */
    public function handle(Request $request): JsonResponse|Response
    {
        $credit = $this->authenticate($request);
        if (! $credit) {
            return response()
                ->json(['error' => 'unauthorized'], 401)
                ->header('WWW-Authenticate', 'Bearer realm="websweet-hosting-mcp"')
                ->header('Cache-Control', 'no-store');
        }

        if (! $credit->customer || ! $credit->customer->isActive()) {
            return response()
                ->json(['error' => 'customer_inactive'], 403)
                ->header('Cache-Control', 'no-store');
        }

        if ($request->isMethod('delete')) {
            return response('', 204)->header('Cache-Control', 'no-store');
        }

        if (! $request->isMethod('post')) {
            return $this->methodNotAllowed();
        }

        $raw = $request->getContent();
        if (strlen($raw) > self::MAX_BODY) {
            return response()
                ->json(['error' => 'payload_too_large'], 413)
                ->header('Cache-Control', 'no-store');
        }

        $trimmed = ltrim($raw);
        $isBatch = str_starts_with($trimmed, '[');
        $decoded = json_decode($raw, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return response()
                ->json($this->rpcError(null, -32700, 'Parse error'), 400)
                ->header('Cache-Control', 'no-store');
        }

        $messages = $isBatch && is_array($decoded) ? $decoded : [$decoded];
        $responses = [];
        foreach ($messages as $message) {
            $response = $this->processRpc($message, $credit);
            if ($response !== null) {
                $responses[] = $response;
            }
        }

        if ($responses === []) {
            return response('', 202)->header('Cache-Control', 'no-store');
        }

        return response()
            ->json($isBatch ? $responses : $responses[0], 200)
            ->header('Cache-Control', 'no-store');
    }

    public function methodNotAllowed(): JsonResponse
    {
        return response()
            ->json(['error' => 'method_not_allowed'], 405)
            ->header('Allow', 'POST, DELETE, OPTIONS')
            ->header('Cache-Control', 'no-store');
    }

    public function preflight(): Response
    {
        return response('', 204)
            ->header('Allow', 'POST, DELETE, OPTIONS')
            ->header('Access-Control-Allow-Origin', '*')
            ->header('Access-Control-Allow-Methods', 'POST, DELETE, OPTIONS')
            ->header('Access-Control-Allow-Headers', 'Authorization, Content-Type, Accept, Mcp-Session-Id, MCP-Protocol-Version');
    }

    private function authenticate(Request $request): ?AiCredit
    {
        $header = $request->header('Authorization', '');
        if (! preg_match('/^Bearer\s+(.+)$/i', $header, $matches)) {
            return null;
        }

        return AiCredit::findByApiKey(trim($matches[1]));
    }

    /**
     * @param  mixed  $msg
     * @return array<string, mixed>|null
     */
    private function processRpc($msg, AiCredit $credit): ?array
    {
        if (
            ! is_array($msg)
            || array_is_list($msg)
            || ($msg['jsonrpc'] ?? null) !== '2.0'
            || ! is_string($msg['method'] ?? null)
        ) {
            if (is_array($msg) && array_key_exists('id', $msg)) {
                return $this->rpcError($msg['id'] ?? null, -32600, 'Invalid Request');
            }

            return null;
        }

        $hasId = array_key_exists('id', $msg);
        $id = $msg['id'] ?? null;
        $reply = fn (array $result): array => ['jsonrpc' => '2.0', 'id' => $id, 'result' => $result];

        try {
            switch ($msg['method']) {
                case 'initialize':
                    if (! $hasId) {
                        return null;
                    }
                    $requested = $msg['params']['protocolVersion'] ?? null;
                    $requested = is_string($requested) ? $requested : null;
                    $version = in_array($requested, self::PROTOCOL_VERSIONS, true)
                        ? $requested
                        : ($requested ?: self::PROTOCOL_VERSIONS[3]);

                    return $reply([
                        'protocolVersion' => $version,
                        'capabilities' => ['tools' => ['listChanged' => false]],
                        'serverInfo' => ['name' => 'websweet-hosting', 'version' => '1.0.0'],
                        'instructions' => 'MCP untuk akun hosting milik Anda di WebSweet Studio. Gunakan daftar_akun / detail_akun / daftar_paket (hanya-baca). Hanya akun hosting milik Anda yang dapat diakses.',
                    ]);

                case 'notifications/initialized':
                case 'notifications/cancelled':
                    return null;

                case 'ping':
                    return $hasId ? $reply([]) : null;

                case 'tools/list':
                    if (! $hasId) {
                        return null;
                    }

                    return $reply(['tools' => $this->mcp->allowedTools()]);

                case 'tools/call':
                    if (! $hasId) {
                        return null;
                    }
                    $params = is_array($msg['params'] ?? null) ? $msg['params'] : [];
                    $name = $params['name'] ?? null;
                    if (! is_string($name)) {
                        return $this->rpcError($id, -32602, 'params.name wajib diisi');
                    }
                    $arguments = $params['arguments'] ?? [];
                    $arguments = is_array($arguments) ? $arguments : [];

                    return $reply($this->callTool($name, $arguments, $credit));

                case 'resources/list':
                    return $hasId ? $reply(['resources' => []]) : null;

                case 'prompts/list':
                    return $hasId ? $reply(['prompts' => []]) : null;

                default:
                    if (! $hasId) {
                        return null;
                    }

                    return $this->rpcError($id, -32601, 'Method not found: '.$msg['method']);
            }
        } catch (Throwable $e) {
            Log::error('Hosting MCP request failed', [
                'method' => $msg['method'],
                'customer_id' => $credit->customer_id,
                'error' => $e->getMessage(),
            ]);

            if (! $hasId) {
                return null;
            }

            $message = $e instanceof RuntimeException
                ? 'Layanan hosting sedang tidak dapat dihubungi. Coba lagi sebentar lagi.'
                : 'Terjadi kesalahan pada server.';

            return $this->rpcError($id, -32603, $message);
        }
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @return array<string, mixed>
     */
    private function callTool(string $name, array $arguments, AiCredit $credit): array
    {
        if (! in_array($name, SweetHostingMcpClient::CALLABLE_TOOLS, true)) {
            return $this->toolResult("Alat \"{$name}\" tidak tersedia untuk akun pelanggan.", true);
        }

        $context = $this->accountContext($credit);

        if ($name === 'daftar_akun') {
            return $this->listAccounts($arguments, $context['accounts']);
        }

        if ($name === 'detail_akun') {
            $akun = trim((string) ($arguments['akun'] ?? ''));
            if ($akun === '') {
                return $this->toolResult('Parameter akun wajib diisi.', true);
            }
            if (! isset($context['usernames'][$akun])) {
                return $this->toolResult("Akun \"{$akun}\" tidak ditemukan atau bukan milik Anda.", true);
            }

            return $this->mcp->callTool('detail_akun', ['akun' => $akun]);
        }

        // daftar_paket: data paket publik server.
        $paket = $arguments['paket'] ?? null;
        $toolArgs = is_string($paket) && trim($paket) !== '' ? ['paket' => trim($paket)] : [];

        return $this->mcp->callTool('daftar_paket', $toolArgs);
    }

    /**
     * Akun DirectAdmin yang boleh diakses customer berdasarkan domain di order.
     *
     * @return array{domains: array<int, string>, accounts: array<int, array<string, mixed>>, usernames: array<string, bool>}
     */
    private function accountContext(AiCredit $credit): array
    {
        $domains = Order::where('customer_id', $credit->customer_id)
            ->whereIn('status', ['active', 'suspended', 'expired'])
            ->whereNotNull('domain_name')
            ->pluck('domain_name')
            ->map(fn ($domain) => strtolower(preg_replace('/^www\./i', '', trim((string) $domain))))
            ->filter()
            ->unique()
            ->values()
            ->all();

        $domainSet = array_fill_keys($domains, true);
        $accounts = array_values(array_filter(
            $this->mcp->accounts(),
            fn (array $account) => $account['type'] === 'user' && isset($domainSet[$account['domain']])
        ));

        usort($accounts, fn (array $a, array $b) => strcmp($a['username'], $b['username']));
        $usernames = array_fill_keys(array_column($accounts, 'username'), true);

        return [
            'domains' => $domains,
            'accounts' => $accounts,
            'usernames' => $usernames,
        ];
    }

    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<int, array<string, mixed>>  $accounts
     * @return array<string, mixed>
     */
    private function listAccounts(array $arguments, array $accounts): array
    {
        $cari = trim((string) ($arguments['cari'] ?? ''));
        $status = strtolower(trim((string) ($arguments['status'] ?? 'semua')));
        $paket = trim((string) ($arguments['paket'] ?? ''));
        $tipe = strtolower(trim((string) ($arguments['tipe'] ?? 'semua')));
        $batas = (int) ($arguments['batas'] ?? 200);
        if ($batas === 0) {
            $batas = 200;
        }
        $batas = min(max($batas, 1), 1000);

        // Pelanggan hanya boleh melihat akun bertipe user.
        $tipeDiizinkan = $tipe === 'semua' || $tipe === '' || $tipe === 'user';
        if (! $tipeDiizinkan) {
            $accounts = [];
        }

        $needle = strtolower($cari);
        $filtered = [];
        foreach ($accounts as $account) {
            if ($status === 'aktif' && $account['suspended']) {
                continue;
            }
            if ($status === 'suspend' && ! $account['suspended']) {
                continue;
            }
            if ($paket !== '' && $account['package'] !== $paket) {
                continue;
            }
            if ($needle !== '') {
                $haystack = strtolower(implode(' ', [
                    $account['username'],
                    $account['domain'],
                    $account['email'],
                    $account['package'],
                    $account['type'],
                ]));
                if (! str_contains($haystack, $needle)) {
                    continue;
                }
            }
            $filtered[] = $account;
        }

        $total = count($filtered);
        $shown = array_slice($filtered, 0, $batas);
        $ket = $total > count($shown) ? ' (ditampilkan '.count($shown).')' : '';
        if ($total === 0) {
            $suffix = $cari !== '' ? " dengan pencarian \"{$cari}\"" : '';

            return $this->toolResult("Tidak ada akun yang cocok{$suffix}.");
        }

        $lines = array_map(fn (array $account) => $account['raw'], $shown);

        return $this->toolResult("{$total} akun{$ket}:\n".implode("\n", $lines));
    }

    /**
     * @return array<string, mixed>
     */
    private function toolResult(string $text, bool $isError = false): array
    {
        return [
            'content' => [['type' => 'text', 'text' => $text]],
            'isError' => $isError,
        ];
    }

    /**
     * @param  mixed  $id
     * @return array<string, mixed>
     */
    private function rpcError($id, int $code, string $message): array
    {
        return [
            'jsonrpc' => '2.0',
            'id' => $id,
            'error' => ['code' => $code, 'message' => $message],
        ];
    }
}
