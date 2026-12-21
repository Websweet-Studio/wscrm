<?php

namespace App\Http\Controllers\Customer;

use App\Http\Controllers\Controller;
use App\Models\AiCombo;
use App\Models\AiCredit;
use App\Models\AiModel;
use App\Models\AiPackage;
use App\Models\AiProvider;
use App\Models\AiSetting;
use App\Models\AiTransaction;
use App\Models\Invoice;
use App\Services\InvoiceGeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AiController extends CustomerBaseController
{
    /**
     * Dashboard token & usage: sisa kredit, API key, harga per model, endpoint, riwayat usage.
     */
    public function index(): Response
    {
        $customer = $this->customer();

        $credit = AiCredit::firstOrCreate(['customer_id' => $customer->id]);

        $apiKey = null;
        if ($credit->api_key) {
            try {
                $apiKey = Crypt::decryptString($credit->api_key);
            } catch (\Throwable $e) {
                $apiKey = null;
            }
        }

        $models = AiModel::with('provider:id,name')
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Harga referensi 1 kredit (Rp) = paket aktif termurah per kredit.
        $creditPrice = AiPackage::active()
            ->where('credits', '>', 0)
            ->get()
            ->map(fn($p) => (float) $p->final_price / (int) $p->credits)
            ->min();

        $transactions = $this->filteredTransactions($customer->id, null, null)
            ->paginate(15);

        // Total kredit yang pernah masuk (pembelian + penyesuaian manual), patokan 100%.
        $totalCredits = (int) AiTransaction::where('customer_id', $customer->id)
            ->where('type', 'in')
            ->sum('credits');

        // Tanggal kedaluwarsa terdekat dari kredit yang masih tersisa.
        $creditExpiresAt = AiTransaction::where('customer_id', $customer->id)
            ->where('type', 'in')
            ->where('remaining', '>', 0)
            ->whereNotNull('expires_at')
            ->orderBy('expires_at')
            ->value('expires_at');

        // Ringkasan pemakaian token (input+output) dari transaksi usage.
        $tokenSum = function (?string $since) use ($customer) {
            $q = AiTransaction::where('customer_id', $customer->id)->where('type', 'out');
            if ($since !== null) {
                $q->where('created_at', '>=', $since);
            }

            return (int) $q->selectRaw('COALESCE(SUM(COALESCE(tokens_input,0)+COALESCE(tokens_output,0)),0) as total')->value('total');
        };

        $tokensToday = $tokenSum(now()->startOfDay()->toDateTimeString());
        $tokens30d = $tokenSum(now()->subDays(29)->startOfDay()->toDateTimeString());
        $tokensTotal = $tokenSum(null);

        // Pemakaian harian 30 hari terakhir: kredit terpakai + jumlah request.
        $daily = [];
        for ($i = 29; $i >= 0; $i--) {
            $day = now()->subDays($i);
            $daily[$day->format('Y-m-d')] = [
                'date' => $day->format('Y-m-d'),
                'label' => $day->format('d M'),
                'credits' => 0,
                'runs' => 0,
            ];
        }

        AiTransaction::where('customer_id', $customer->id)
            ->where('type', 'out')
            ->where('created_at', '>=', now()->subDays(29)->startOfDay())
            ->get(['created_at', 'credits'])
            ->each(function ($t) use (&$daily) {
                $key = Carbon::parse($t->created_at)->format('Y-m-d');
                if (isset($daily[$key])) {
                    $daily[$key]['credits'] += abs((int) $t->credits);
                    $daily[$key]['runs']++;
                }
            });

        $customerNotice = AiSetting::getValue('customer_notice', '');

        $combos = AiCombo::active()
            ->with(['models' => function ($q) {
                $q->with('provider:id,name')->orderByPivot('priority');
            }])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Customer/Ai/Index', [
            'balance' => (int) $credit->balance,
            'total_credits' => $totalCredits,
            'credit_expires_at' => $creditExpiresAt ? Carbon::parse($creditExpiresAt)->toIso8601String() : null,
            'api_key' => $apiKey,
            'endpoint' => url('/api/v1'),
            'mcp_endpoint' => url('/api/mcp/hosting'),
            'models' => $models,
            'combos' => $combos,
            'credit_price' => $creditPrice !== null ? round($creditPrice, 2) : null,
            'transactions' => $transactions,
            'usage_daily' => array_values($daily),
            'tokens_today' => $tokensToday,
            'tokens_30d' => $tokens30d,
            'tokens_total' => $tokensTotal,
            'customer_notice' => $customerNotice,
        ]);
    }

    /**
     * Query transaksi AI customer dengan filter opsional (type, model_id).
     */
    private function filteredTransactions(int $customerId, ?string $type, ?int $modelId)
    {
        return AiTransaction::with(['model:id,model_key', 'package:id,name'])
            ->where('customer_id', $customerId)
            ->when($type !== null && $type !== '', fn($q) => $q->where('type', $type))
            ->when($modelId !== null && $modelId > 0, fn($q) => $q->where('ai_model_id', $modelId))
            ->latest('created_at');
    }

    /**
     * API JSON riwayat transaksi (paginasi + filter) untuk tab Riwayat Usage.
     */
    public function history(Request $request): JsonResponse
    {
        $customer = $this->customer();

        $type = $request->input('type');
        $modelId = (int) $request->input('model_id', 0);

        $transactions = $this->filteredTransactions($customer->id, $type, $modelId)
            ->paginate(15)
            ->withQueryString();

        return response()->json([
            'data' => $transactions->items(),
            'current_page' => $transactions->currentPage(),
            'last_page' => $transactions->lastPage(),
            'total' => $transactions->total(),
            'per_page' => $transactions->perPage(),
        ]);
    }

    /**
     * Export riwayat transaksi ke CSV.
     */
    public function exportCsv(Request $request): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $customer = $this->customer();

        $type = $request->input('type');
        $modelId = (int) $request->input('model_id', 0);

        $transactions = $this->filteredTransactions($customer->id, $type, $modelId)->get();

        $filename = 'ai-transactions-' . now()->format('Ymd-His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($transactions) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // BOM utk Excel
            fputcsv($out, ['Waktu', 'Tipe', 'Kredit', 'Token In', 'Token Out', 'Model', 'Detail']);

            foreach ($transactions as $t) {
                fputcsv($out, [
                    Carbon::parse($t->created_at)->format('Y-m-d H:i'),
                    $t->type === 'in' ? ($t->source === 'purchase' ? 'Pembelian' : 'Penyesuaian') : 'Pemakaian',
                    (int) $t->credits,
                    (int) ($t->tokens_input ?? 0),
                    (int) ($t->tokens_output ?? 0),
                    $t->model?->model_key ?? '',
                    (string) $t->description,
                ]);
            }

            fclose($out);
        }, 200, $headers);
    }

    /**
     * Generate / regenerate API key customer.
     */
    public function apiKey(): JsonResponse
    {
        $customer = $this->customer();

        $credit = AiCredit::firstOrCreate(['customer_id' => $customer->id]);

        $key = 'wsk-' . Str::random(48);

        $credit->update([
            'api_key' => Crypt::encryptString($key),
            'api_key_hash' => hash('sha256', $key),
        ]);

        return response()->json(['api_key' => $key]);
    }

    /**
     * Uji cepat API key customer ke gateway AI.
     *
     * Tidak memotong saldo: prompt dan max_tokens dikunci di server, jadi endpoint
     * ini tidak bisa dipakai untuk mengambil token gratis.
     */
    public function test(): JsonResponse
    {
        $customer = $this->customer();

        $credit = AiCredit::where('customer_id', $customer->id)->first();

        $apiKey = null;
        if ($credit?->api_key) {
            try {
                $apiKey = Crypt::decryptString($credit->api_key);
            } catch (\Throwable $e) {
                $apiKey = null;
            }
        }

        if (! $credit || ! $apiKey) {
            return response()->json([
                'ok' => false,
                'message' => 'Belum ada API key. Buat dulu lewat tombol Generate / Ganti Key.',
            ], 422);
        }

        if ($credit->api_key_hash && ! hash_equals($credit->api_key_hash, hash('sha256', $apiKey))) {
            return response()->json([
                'ok' => false,
                'message' => 'API key tersimpan tidak cocok. Generate ulang key lalu coba lagi.',
            ], 422);
        }

        $provider = AiProvider::active()->orderBy('sort_order')->orderBy('id')->first();
        if (! $provider || ! $provider->endpoint) {
            return response()->json([
                'ok' => false,
                'message' => 'Gateway AI belum dikonfigurasi. Hubungi admin.',
            ], 422);
        }

        $upstreamKey = null;
        if ($provider->api_key) {
            try {
                $upstreamKey = Crypt::decryptString($provider->api_key);
            } catch (\Throwable $e) {
                $upstreamKey = $provider->api_key;
            }
        }
        $upstreamKey = $upstreamKey ?: (string) (config('services.ai.api_key') ?? env('AI_API_KEY', ''));

        // Model gratis dulu supaya uji tidak menimbulkan biaya upstream; kalau tidak ada, yang termurah.
        $model = AiModel::where('provider_id', $provider->id)
            ->where('is_active', true)
            ->orderByRaw('CASE WHEN input_rate = 0 AND output_rate = 0 THEN 0 ELSE 1 END')
            ->orderBy('input_rate')
            ->orderBy('sort_order')
            ->first()
            ?? AiModel::where('is_active', true)->orderBy('input_rate')->first();

        if (! $model) {
            return response()->json([
                'ok' => false,
                'message' => 'Belum ada model aktif di gateway. Hubungi admin.',
            ], 422);
        }

        $started = microtime(true);

        try {
            $response = Http::withToken($upstreamKey)
                ->acceptJson()
                ->timeout(30)
                ->post(rtrim($provider->endpoint, '/') . '/chat/completions', [
                    'model' => $model->model_key,
                    'messages' => [['role' => 'user', 'content' => 'ping']],
                    'max_tokens' => 16,
                    'stream' => false,
                ]);
        } catch (\Throwable $e) {
            Log::warning('AI key test failed', ['customer_id' => $customer->id, 'error' => $e->getMessage()]);

            return response()->json([
                'ok' => false,
                'message' => 'Tidak bisa menghubungi gateway AI: ' . $e->getMessage(),
                'model' => $model->model_key,
            ], 502);
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        if ($response->failed()) {
            $error = data_get($response->json(), 'error.message') ?: Str::limit($response->body(), 200);

            return response()->json([
                'ok' => false,
                'message' => "Gateway menolak permintaan (HTTP {$response->status()}): {$error}",
                'latency_ms' => $latency,
                'model' => $model->model_key,
            ]);
        }

        $reply = trim((string) data_get($response->json(), 'choices.0.message.content', ''));

        return response()->json([
            'ok' => true,
            'message' => $reply !== '' ? Str::limit($reply, 160) : 'Gateway merespons normal.',
            'latency_ms' => $latency,
            'model' => $model->model_key,
            'balance' => AiCredit::currentBalance($customer->id),
        ]);
    }

    public function packages(): Response
    {
        $customer = $this->customer();

        $packages = AiPackage::active()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        return Inertia::render('Customer/Ai/Packages', [
            'balance' => AiCredit::currentBalance($customer->id),
            'packages' => $packages,
        ]);
    }

    /**
     * Beli paket kredit → buat invoice topup → arahkan ke halaman pembayaran existing.
     */
    public function buy(AiPackage $package, InvoiceGeneratorService $generator)
    {
        abort_unless($package->is_active, 404, 'Paket tidak tersedia.');

        $customer = $this->customer();

        // Cegah invoice topup ganda (pending/sent) utk paket yang sama.
        $existing = Invoice::where('customer_id', $customer->id)
            ->where('ai_package_id', $package->id)
            ->where('invoice_type', 'topup')
            ->whereIn('status', ['pending', 'sent'])
            ->first();

        if ($existing) {
            return redirect()->route('customer.invoices.payment', $existing)
                ->with('info', 'Anda sudah memiliki invoice aktif untuk paket ini.');
        }

        $invoice = Invoice::create([
            'customer_id' => $customer->id,
            'invoice_number' => $generator->generateInvoiceNumber(),
            'invoice_type' => 'topup',
            'amount' => $package->price,
            'discount' => $package->discount_amount ?? 0,
            'ai_package_id' => $package->id,
            'status' => 'pending',
            'issue_date' => now(),
            'due_date' => now()->addDays(7),
        ]);

        return redirect()->route('customer.invoices.payment', $invoice)
            ->with('success', 'Invoice pembelian kredit AI dibuat. Silakan selesaikan pembayaran.');
    }
}
