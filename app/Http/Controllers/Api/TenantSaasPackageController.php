<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SaasPackage;
use App\Models\SaasPackageCategory;
use App\Models\SaasPackageOrder;
use App\Models\Site;
use App\Services\ModuleAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use SaaSPlatform\CoreUtils\Contracts\SiteContextContract;

/**
 * Tenant-facing catalogue and order intake for the unified website-design
 * packages module. Every endpoint is deny-by-default: the calling site must
 * have an active `saas_packages` entitlement.
 */
class TenantSaasPackageController extends Controller
{
    public const MODULE_SLUG = 'saas_packages';

    public function __construct(
        protected SiteContextContract $siteContext,
        protected ModuleAssignmentService $assignments,
    ) {}

    /**
     * GET /api/tenant/saas-packages
     */
    public function index(): JsonResponse
    {
        $site = $this->siteOrFail();
        if (! $this->moduleEnabled($site)) {
            return $this->moduleDisabled();
        }

        $categories = SaasPackageCategory::query()
            ->active()
            ->with(['packages' => fn ($query) => $query->active()->orderBy('sort_order')->orderBy('id')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (SaasPackageCategory $category) => [
                'id' => $category->id,
                'title' => $category->title,
                'slug' => $category->slug,
                'icon' => $category->icon,
                'description' => $category->description,
                'packages' => $category->packages->map(fn (SaasPackage $package) => $this->packagePayload($package))->values()->all(),
            ])
            ->values();

        return response()->json([
            'allowed' => true,
            'generated_at' => now()->toIso8601String(),
            'categories' => $categories,
        ]);
    }

    /**
     * POST /api/tenant/saas-packages/orders
     */
    public function storeOrder(Request $request): JsonResponse
    {
        $site = $this->siteOrFail();
        if (! $this->moduleEnabled($site)) {
            return $this->moduleDisabled();
        }

        $data = $request->validate([
            'saas_package_id' => ['nullable', 'integer'],
            'package_slug' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['required', 'string', 'max:255'],
            'customer_phone' => ['required', 'string', 'max:32'],
            'customer_email' => ['nullable', 'email', 'max:255'],
            'domain_or_business' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'checkout_mode' => ['nullable', Rule::in([SaasPackage::CHECKOUT_DIRECT, SaasPackage::CHECKOUT_REQUEST])],
            'payment_status' => ['nullable', Rule::in([
                SaasPackageOrder::PAYMENT_UNPAID,
                SaasPackageOrder::PAYMENT_PAID,
                SaasPackageOrder::PAYMENT_FAILED,
            ])],
            'gateway_ref' => ['nullable', 'string', 'max:255'],
        ]);

        $package = $this->resolvePackage($data);
        if (! $package) {
            return response()->json([
                'allowed' => true,
                'error' => 'package_not_found',
                'message' => 'پکیج انتخاب‌شده موجود یا فعال نیست.',
            ], 422);
        }

        $checkoutMode = $package->checkout_mode === SaasPackage::CHECKOUT_DIRECT
            ? SaasPackage::CHECKOUT_DIRECT
            : SaasPackage::CHECKOUT_REQUEST;

        $paymentStatus = (string) ($data['payment_status'] ?? SaasPackageOrder::PAYMENT_UNPAID);

        if ($checkoutMode === SaasPackage::CHECKOUT_REQUEST) {
            // A pre-invoice request is never paid at intake; payment is
            // settled later by the platform owner.
            $paymentStatus = SaasPackageOrder::PAYMENT_UNPAID;
        } elseif ($paymentStatus === SaasPackageOrder::PAYMENT_PAID && empty($data['gateway_ref'])) {
            return response()->json([
                'allowed' => true,
                'error' => 'gateway_ref_required',
                'message' => 'برای سفارش پرداخت‌شده، کد رهگیری درگاه الزامی است.',
            ], 422);
        }

        $order = DB::transaction(function () use ($data, $package, $checkoutMode, $paymentStatus, $site) {
            return SaasPackageOrder::create([
                'order_number' => $this->generateOrderNumber(),
                'saas_package_id' => $package->id,
                'site_id' => $site->id,
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'customer_email' => $data['customer_email'] ?? null,
                'domain_or_business' => $data['domain_or_business'] ?? null,
                'notes' => $data['notes'] ?? null,
                'amount' => $package->effective_price,
                'checkout_mode' => $checkoutMode,
                'payment_status' => $paymentStatus,
                'gateway_ref' => $data['gateway_ref'] ?? null,
                'status' => SaasPackageOrder::STATUS_NEW,
            ]);
        });

        return response()->json([
            'allowed' => true,
            'order_id' => $order->id,
            'order_number' => $order->order_number,
            'amount' => $order->amount,
            'checkout_mode' => $order->checkout_mode,
            'payment_status' => $order->payment_status,
            'status' => $order->status,
        ], 201);
    }

    /**
     * GET /api/tenant/saas-packages/orders — orders belonging to this site.
     */
    public function orders(Request $request): JsonResponse
    {
        $site = $this->siteOrFail();
        if (! $this->moduleEnabled($site)) {
            return $this->moduleDisabled();
        }

        $orders = SaasPackageOrder::query()
            ->with('package')
            ->forSite($site->id)
            ->orderByDesc('id')
            ->limit(100)
            ->get()
            ->map(fn (SaasPackageOrder $order) => [
                'id' => $order->id,
                'order_number' => $order->order_number,
                'package_title' => $order->package?->title,
                'customer_name' => $order->customer_name,
                'customer_phone' => $order->customer_phone,
                'domain_or_business' => $order->domain_or_business,
                'amount' => $order->amount,
                'checkout_mode' => $order->checkout_mode,
                'checkout_mode_label' => $order->checkout_mode_label,
                'payment_status' => $order->payment_status,
                'payment_status_label' => $order->payment_status_label,
                'status' => $order->status,
                'status_label' => $order->status_label,
                'gateway_ref' => $order->gateway_ref,
                'created_at' => $order->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json([
            'allowed' => true,
            'orders' => $orders,
        ]);
    }

    private function siteOrFail(): Site
    {
        return Site::query()->findOrFail($this->siteContext->requireSiteId());
    }

    private function moduleEnabled(Site $site): bool
    {
        return $this->assignments->isModuleEnabledForSite($site, self::MODULE_SLUG);
    }

    private function moduleDisabled(): JsonResponse
    {
        return response()->json([
            'allowed' => false,
            'error' => 'module_disabled',
            'message' => 'ماژول پکیج‌ها و خدمات برای این سایت فعال نیست.',
        ], 403);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function resolvePackage(array $data): ?SaasPackage
    {
        $query = SaasPackage::query()->active();

        if (! empty($data['saas_package_id'])) {
            return $query->find((int) $data['saas_package_id']);
        }

        if (! empty($data['package_slug'])) {
            return $query->where('slug', (string) $data['package_slug'])->first();
        }

        return null;
    }

    private function generateOrderNumber(): string
    {
        do {
            $number = 'SP-' . now()->format('ymd') . '-' . Str::upper(Str::random(6));
        } while (SaasPackageOrder::where('order_number', $number)->exists());

        return $number;
    }

    /**
     * @return array<string, mixed>
     */
    private function packagePayload(SaasPackage $package): array
    {
        return [
            'id' => $package->id,
            'category_id' => $package->category_id,
            'title' => $package->title,
            'slug' => $package->slug,
            'subtitle' => $package->subtitle,
            'description' => $package->description,
            'price' => $package->price,
            'discount_price' => $package->discount_price,
            'effective_price' => $package->effective_price,
            'has_discount' => $package->has_discount,
            'discount_percent' => $package->discount_percent,
            'billing_cycle' => $package->billing_cycle,
            'billing_cycle_label' => $package->billing_cycle_label,
            'delivery_days' => $package->delivery_days,
            'features' => $package->feature_list,
            'badge_text' => $package->badge_text,
            'is_featured' => $package->is_featured,
            'checkout_mode' => $package->checkout_mode,
            'checkout_mode_label' => $package->checkout_mode_label,
        ];
    }
}
