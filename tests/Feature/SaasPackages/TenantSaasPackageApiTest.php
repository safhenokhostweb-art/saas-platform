<?php

namespace Tests\Feature\SaasPackages;

use App\Http\Middleware\AuthenticateTenantApi;
use App\Models\Customer;
use App\Models\Module;
use App\Models\SaasPackage;
use App\Models\SaasPackageCategory;
use App\Models\SaasPackageOrder;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use SaaSPlatform\CoreUtils\Contracts\SiteContextContract;
use Tests\TestCase;

class TenantSaasPackageApiTest extends TestCase
{
    use RefreshDatabase;

    private Site $site;
    private SaasPackage $package;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutMiddleware(AuthenticateTenantApi::class);

        $customer = Customer::create([
            'name' => 'مشتری تست',
            'mobile' => '09120000000',
        ]);

        $this->site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت تست',
            'domain' => 'test.safhenokhost.ir',
            'is_active' => true,
        ]);

        $this->app->instance(SiteContextContract::class, new class($this->site->id) implements SiteContextContract {
            public function __construct(private int $id) {}

            public function siteId(): ?int { return $this->id; }
            public function hasSite(): bool { return true; }
            public function requireSiteId(): int { return $this->id; }
            public function setSiteId(int $siteId): void { $this->id = $siteId; }
            public function clear(): void {}
            public function snapshot(): ?array { return ['site_id' => $this->id]; }
        });

        $module = Module::firstOrCreate(
            ['slug' => 'saas_packages'],
            [
                'title' => 'پکیج‌ها و خدمات طراحی سایت',
                'is_active' => true,
                'type' => Module::TYPE_CORE,
                'free_assignable' => true,
            ]
        );

        DB::table('site_modules')->insert([
            'site_id' => $this->site->id,
            'module_id' => $module->id,
            'is_active' => true,
            'deployment_status' => 'installed',
            'activated_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $category = SaasPackageCategory::create([
            'title' => 'طراحی سایت',
            'slug' => 'web-design',
            'sort_order' => 1,
            'is_active' => true,
        ]);

        $this->package = SaasPackage::create([
            'category_id' => $category->id,
            'title' => 'سایت شرکتی',
            'slug' => 'corporate-site',
            'price' => 2_000_000,
            'discount_price' => 1_500_000,
            'billing_cycle' => SaasPackage::CYCLE_ONE_TIME,
            'features' => ['طراحی واکنش‌گرا'],
            'checkout_mode' => SaasPackage::CHECKOUT_REQUEST,
            'is_active' => true,
        ]);
    }

    public function test_catalogue_returns_active_categories_and_packages(): void
    {
        $response = $this->getJson('/api/tenant/saas-packages');

        $response->assertOk()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('categories.0.slug', 'web-design')
            ->assertJsonPath('categories.0.packages.0.slug', 'corporate-site')
            ->assertJsonPath('categories.0.packages.0.effective_price', 1_500_000);
    }

    public function test_order_request_is_stored_for_the_authenticated_site(): void
    {
        $response = $this->postJson('/api/tenant/saas-packages/orders', [
            'package_slug' => 'corporate-site',
            'customer_name' => 'علی رضایی',
            'customer_phone' => '09121234567',
            'domain_or_business' => 'ali.ir',
            'notes' => 'لطفاً تماس بگیرید.',
        ]);

        $response->assertCreated()
            ->assertJsonPath('allowed', true)
            ->assertJsonPath('payment_status', SaasPackageOrder::PAYMENT_UNPAID)
            ->assertJsonPath('amount', 1_500_000);

        $order = SaasPackageOrder::firstOrFail();
        $this->assertSame($this->site->id, $order->site_id);
        $this->assertSame($this->package->id, $order->saas_package_id);
        $this->assertSame('علی رضایی', $order->customer_name);
        $this->assertNotEmpty($order->order_number);
    }

    public function test_paid_order_requires_a_gateway_reference(): void
    {
        $this->package->update(['checkout_mode' => SaasPackage::CHECKOUT_DIRECT]);

        $response = $this->postJson('/api/tenant/saas-packages/orders', [
            'package_slug' => 'corporate-site',
            'customer_name' => 'علی رضایی',
            'customer_phone' => '09121234567',
            'payment_status' => 'paid',
        ]);

        $response->assertStatus(422)->assertJsonPath('error', 'gateway_ref_required');
        $this->assertSame(0, SaasPackageOrder::count());
    }
}
