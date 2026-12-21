<?php

namespace App\Http\Controllers;

use App\Models\DomainPrice;
use App\Services\DomainAvailabilityService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DomainPriceController extends Controller
{
    public function index(): Response
    {
        $domainPrices = DomainPrice::active()
            ->orderBy('selling_price')
            ->get();

        return Inertia::render('Domains/Index', [
            'domainPrices' => $domainPrices,
        ]);
    }

    public function search(Request $request): Response
    {
        $domain = $request->input('domain');
        $extension = $request->input('extension', '.com');

        $domainPrice = DomainPrice::byExtension($extension)->active()->first();

        // Cek ketersediaan domain via RNA API (DomainAvailabilityService sudah ada,
        // dulunya hardcoded true). Punya fallback sendiri bila API mati.
        $fullDomain = trim((string) $domain);
        $available = false;
        if ($fullDomain !== '') {
            if ($extension && ! str_contains($fullDomain, '.')) {
                $fullDomain .= ltrim((string) $extension, '.');
            }
            $available = app(DomainAvailabilityService::class)->checkAvailability($fullDomain)['available'] ?? false;
        }

        return Inertia::render('Domains/Search', [
            'domain' => $domain,
            'extension' => $extension,
            'domainPrice' => $domainPrice,
            'available' => $available,
        ]);
    }

    public function publicIndex(): Response
    {
        $domainPrices = DomainPrice::where('is_active', true)
            ->when(request('search'), function ($query, $search) {
                $query->where('extension', 'like', "%{$search}%");
            })
            ->orderBy('selling_price')
            ->get();

        return Inertia::render('Public/Domains/Index', [
            'domainPrices' => $domainPrices,
            'filters' => request()->only(['search']),
        ]);
    }

    public function publicSearch(Request $request, DomainAvailabilityService $domainService)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
        ]);

        return Inertia::render('Public/Domains/Search', $this->buildPublicSearchData($request->domain, $domainService));
    }

    /**
     * Endpoint JSON untuk pencarian domain pada halaman statis /domains/search.
     */
    public function publicSearchApi(Request $request, DomainAvailabilityService $domainService)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
        ]);

        return response()->json($this->buildPublicSearchData($request->domain, $domainService));
    }

    private function buildPublicSearchData(string $inputDomain, DomainAvailabilityService $domainService): array
    {
        $extension = '';
        $baseDomain = $inputDomain;

        if (str_contains($inputDomain, '.')) {
            $parts = explode('.', $inputDomain);
            $extension = end($parts);
            $baseDomain = implode('.', array_slice($parts, 0, -1));
        }

        $availableExtensions = DomainPrice::where('is_active', true)
            ->orderBy('selling_price')
            ->get();

        $availabilityResults = [];

        try {
            if ($extension) {
                $availabilityResults[$inputDomain] = $domainService->checkAvailability($inputDomain);
            } else {
                $popularExtensions = ['com', 'net', 'org', 'id', 'co.id'];
                $availabilityResults = $domainService->checkWithSuggestions($baseDomain, $popularExtensions);
            }
        } catch (\Exception $e) {
            \Log::error('Domain availability check failed', [
                'domain' => $inputDomain,
                'error' => $e->getMessage(),
            ]);
        }

        return [
            'domain' => $baseDomain,
            'requestedDomain' => $inputDomain,
            'requestedExtension' => $extension,
            'domainPrices' => $availableExtensions,
            'availabilityResults' => $availabilityResults,
        ];
    }

    /**
     * API endpoint for checking domain availability
     */
    public function checkAvailability(Request $request, DomainAvailabilityService $domainService)
    {
        $request->validate([
            'domain' => 'required|string|max:255',
        ]);

        $result = $domainService->checkAvailability($request->domain);

        return response()->json($result);
    }
}
