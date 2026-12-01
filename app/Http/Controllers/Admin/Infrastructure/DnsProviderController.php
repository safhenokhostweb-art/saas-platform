<?php

namespace App\Http\Controllers\Admin\Infrastructure;

use App\Http\Controllers\Controller;
use App\Models\Infrastructure\DnsProviderSetting;
use App\Services\Dns\ArvanDnsProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DnsProviderController extends Controller
{
    public function index()
    {
        $setting = DnsProviderSetting::first();
        $hasEnvToken = DnsProviderSetting::resolveFallbackToken() !== null;
        $effectiveRootDomain = $setting?->root_domain ?: (string) config('services.arvancloud.root_domain', '');

        return view('admin.infrastructure.dns-provider.index', compact('setting', 'hasEnvToken', 'effectiveRootDomain'));
    }

    public function save(Request $request)
    {
        $request->validate([
            'provider'     => 'required|in:arvan',
            'root_domain'  => 'required|string|max:253',
            'api_token'    => 'nullable|string|max:500',
            'api_base_url' => 'nullable|url|max:500',
            'cloud_proxy'  => 'nullable|boolean',
            'default_ttl'  => 'nullable|integer|min:60|max:86400',
            'is_active'    => 'nullable|boolean',
        ]);

        $setting = DnsProviderSetting::firstOrNew([]);

        $setting->provider     = $request->input('provider', 'arvan');
        $setting->root_domain  = strtolower(trim((string) $request->input('root_domain'), '. '));
        $setting->api_base_url = $request->filled('api_base_url') ? $request->input('api_base_url') : null;
        $setting->cloud_proxy  = $request->boolean('cloud_proxy');
        $setting->default_ttl  = (int) ($request->input('default_ttl') ?: 120);
        $setting->is_active    = $request->boolean('is_active');

        if ($request->filled('api_token')) {
            $setting->setToken((string) $request->input('api_token'));
        }

        $setting->save();

        return redirect()
            ->route('admin.infrastructure.dns-provider.index')
            ->with('success', 'تنظیمات DNS Provider ذخیره شد.');
    }

    public function healthCheck(): JsonResponse
    {
        $setting = $this->resolveSetting();

        if (!$setting->hasToken()) {
            return response()->json([
                'ok'      => false,
                'message' => 'کلید API آروان (ARVANCLOUD_API_KEY یا توکن پنل) تنظیم نشده است.',
            ]);
        }

        try {
            $provider = new ArvanDnsProvider($setting);
            $result   = $provider->healthCheck();

            if ($setting->exists) {
                $setting->health_status     = $result['ok'] ? 'ok' : 'error';
                $setting->health_message    = $result['message'];
                $setting->health_checked_at = now();
                $setting->saveQuietly();
            }

            return response()->json($result);
        } catch (\Throwable $e) {
            if ($setting->exists) {
                $setting->health_status     = 'error';
                $setting->health_message    = $e->getMessage();
                $setting->health_checked_at = now();
                $setting->saveQuietly();
            }

            return response()->json(['ok' => false, 'message' => $e->getMessage()]);
        }
    }

    public function listDomains(): JsonResponse
    {
        $setting = $this->resolveSetting();

        if (!$setting->hasToken()) {
            return response()->json([
                'ok'      => false,
                'domains' => [],
                'message' => 'کلید API آروان در تنظیمات پنل یا .env (ARVANCLOUD_API_KEY) پیکربندی نشده است.',
            ], 422);
        }

        try {
            $provider = new ArvanDnsProvider($setting);
            $result = $provider->listDomains();

            return response()->json($result, !empty($result['ok']) ? 200 : 422);
        } catch (\Throwable $e) {
            return response()->json(['ok' => false, 'domains' => [], 'message' => $e->getMessage()], 500);
        }
    }

    public function listRecords(Request $request): JsonResponse
    {
        $setting = $this->resolveSetting();

        if (!$setting->hasToken()) {
            return response()->json([
                'ok'      => false,
                'records' => [],
                'domains' => [],
                'message' => 'کلید API آروان در تنظیمات پنل یا .env (ARVANCLOUD_API_KEY) پیکربندی نشده است.',
            ], 422);
        }

        try {
            $provider = new ArvanDnsProvider($setting);
            $domainsResult = $provider->listDomains();
            $domains = $domainsResult['domains'] ?? [];

            $requestedDomain = trim((string) $request->query('domain', ''), '. ');
            $targetDomain = $requestedDomain !== ''
                ? $requestedDomain
                : ($setting->root_domain ?: (string) ($domains[0]['domain'] ?? ''));

            if ($targetDomain === '') {
                return response()->json([
                    'ok'      => false,
                    'records' => [],
                    'domains' => $domains,
                    'message' => $domainsResult['ok']
                        ? 'هیچ دامنه‌ای در حساب آروان یافت نشد و دامنه ریشه نیز تنظیم نشده است.'
                        : $domainsResult['message'],
                ], $domainsResult['ok'] ? 200 : 422);
            }

            $recordsResult = $provider->listRecords($targetDomain);
            $recordsResult['domains'] = $domains;

            return response()->json($recordsResult, $recordsResult['ok'] ? 200 : 422);
        } catch (\Throwable $e) {
            return response()->json([
                'ok'      => false,
                'records' => [],
                'domains' => [],
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function storeRecord(Request $request): JsonResponse
    {
        $data = $request->validate([
            'domain'   => 'nullable|string|max:253',
            'type'     => 'required|in:A,AAAA,CNAME,MX,TXT,NS',
            'name'     => 'required|string|max:253',
            'value'    => 'required|string|max:2000',
            'ttl'      => 'nullable|integer|min:60|max:86400',
            'cloud'    => 'nullable|boolean',
            'priority' => 'nullable|integer|min:0|max:65535',
        ]);

        $setting = $this->resolveSetting();
        if (!$setting->hasToken()) {
            return response()->json(['ok' => false, 'message' => 'کلید API آروان تنظیم نشده است.'], 422);
        }

        $domain = trim((string) ($data['domain'] ?: $setting->root_domain), '. ');
        if ($domain === '') {
            return response()->json(['ok' => false, 'message' => 'دامنه هدف مشخص نشده است.'], 422);
        }

        $provider = new ArvanDnsProvider($setting);
        $result = $provider->createRecord($domain, $data);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function updateRecord(Request $request, string $recordId): JsonResponse
    {
        $data = $request->validate([
            'domain'   => 'nullable|string|max:253',
            'type'     => 'required|in:A,AAAA,CNAME,MX,TXT,NS',
            'name'     => 'required|string|max:253',
            'value'    => 'required|string|max:2000',
            'ttl'      => 'nullable|integer|min:60|max:86400',
            'cloud'    => 'nullable|boolean',
            'priority' => 'nullable|integer|min:0|max:65535',
        ]);

        $setting = $this->resolveSetting();
        if (!$setting->hasToken()) {
            return response()->json(['ok' => false, 'message' => 'کلید API آروان تنظیم نشده است.'], 422);
        }

        $domain = trim((string) ($data['domain'] ?: $setting->root_domain), '. ');
        if ($domain === '') {
            return response()->json(['ok' => false, 'message' => 'دامنه هدف مشخص نشده است.'], 422);
        }

        $provider = new ArvanDnsProvider($setting);
        $result = $provider->updateRecord($domain, $recordId, $data);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    public function destroyRecord(Request $request, string $recordId): JsonResponse
    {
        $setting = $this->resolveSetting();
        if (!$setting->hasToken()) {
            return response()->json(['ok' => false, 'message' => 'کلید API آروان تنظیم نشده است.'], 422);
        }

        $domain = trim((string) ($request->input('domain') ?: $request->query('domain') ?: $setting->root_domain), '. ');
        if ($domain === '') {
            return response()->json(['ok' => false, 'message' => 'دامنه هدف مشخص نشده است.'], 422);
        }

        $provider = new ArvanDnsProvider($setting);
        $result = $provider->deleteRecordForDomain($domain, $recordId);

        return response()->json($result, $result['ok'] ? 200 : 422);
    }

    private function resolveSetting(): DnsProviderSetting
    {
        $setting = DnsProviderSetting::first();
        if ($setting) {
            return $setting;
        }

        return new DnsProviderSetting([
            'provider'    => 'arvan',
            'root_domain' => trim((string) config('services.arvancloud.root_domain', ''), '. '),
            'is_active'   => true,
            'cloud_proxy' => false,
            'default_ttl' => 120,
        ]);
    }
}
