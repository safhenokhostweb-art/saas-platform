<?php
namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Module;
use App\Models\PaymentGateway;
use App\Models\Site;
use App\Models\User;
use App\Services\Payment\PaymentGatewayResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class PaymentGatewayModuleTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::create([
            'mobile' => '09121111111',
            'password' => Hash::make('password'),
            'is_admin' => true,
            'is_active' => true,
        ]);
    }

    public function test_admin_can_create_payment_gateway(): void
    {
        $this->actingAs($this->admin);

        $response = $this->post(route('admin.payment-gateways.store'), [
            'name' => 'زرین‌پال تست',
            'driver' => PaymentGateway::DRIVER_ZARINPAL,
            'merchant_id' => 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx',
            'sandbox' => true,
            'is_active' => true,
            'is_default' => true,
        ]);

        $response->assertRedirect(route('admin.payment-gateways.index'));

        $gw = PaymentGateway::where('name', 'زرین‌پال تست')->first();
        $this->assertNotNull($gw);
        $this->assertSame(PaymentGateway::DRIVER_ZARINPAL, $gw->driver);
        $this->assertSame('xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', $gw->config['merchant_id']);
        $this->assertTrue($gw->config['sandbox']);
        $this->assertTrue($gw->is_default);
    }

    public function test_admin_can_assign_gateway_to_site(): void
    {
        $gateway = PaymentGateway::create([
            'name' => 'درگاه اصلی',
            'driver' => PaymentGateway::DRIVER_ZARINPAL,
            'config' => ['merchant_id' => 'test', 'sandbox' => true],
            'is_active' => true,
            'is_default' => true,
        ]);

        $bankGatewayModule = Module::firstOrCreate(
            ['slug' => 'bank_gateway'],
            ['title' => 'درگاه بانکی', 'description' => null, 'is_active' => true]
        );

        $customer = Customer::create([
            'name' => 'مشتری',
            'email' => 'c@test.local',
            'mobile' => '09122222222',
        ]);

        $site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت تست',
            'domain' => 'site.test',
            'is_active' => true,
        ]);
        $site->modules()->sync([$bankGatewayModule->id => ['is_active' => true]]);

        $this->assertNull($site->payment_gateway_id);

        $this->actingAs($this->admin);
        $response = $this->put(route('admin.sites.update', $site), [
            'customer_id' => $customer->id,
            'title' => $site->title,
            'domain' => $site->domain,
            'is_active' => true,
            'payment_gateway_id' => $gateway->id,
            'modules' => [$bankGatewayModule->id],
        ]);

        $response->assertRedirect(route('admin.sites.index'));

        $site->refresh();
        $this->assertSame($gateway->id, $site->payment_gateway_id);
    }

    public function test_resolver_returns_site_gateway_when_assigned(): void
    {
        $gateway = PaymentGateway::create([
            'name' => 'درگاه سایت',
            'driver' => PaymentGateway::DRIVER_ZARINPAL,
            'config' => ['merchant_id' => 'site-merchant', 'sandbox' => true],
            'is_active' => true,
            'is_default' => false,
        ]);

        $customer = Customer::create([
            'name' => 'مشتری',
            'email' => 'c@test.local',
            'mobile' => '09123333333',
        ]);

        $site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت با درگاه',
            'domain' => 'gw.test',
            'is_active' => true,
            'payment_gateway_id' => $gateway->id,
        ]);

        $resolver = app(PaymentGatewayResolver::class);
        $resolved = $resolver->resolveForSite($site->id);

        $this->assertSame('zarinpal', $resolved->name());
    }

    public function test_resolver_returns_default_when_site_has_no_gateway(): void
    {
        $defaultGw = PaymentGateway::create([
            'name' => 'پیش‌فرض',
            'driver' => PaymentGateway::DRIVER_ZARINPAL,
            'config' => ['merchant_id' => 'default', 'sandbox' => true],
            'is_active' => true,
            'is_default' => true,
        ]);

        $customer = Customer::create([
            'name' => 'مشتری',
            'email' => 'c2@test.local',
            'mobile' => '09124444444',
        ]);

        $site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت بدون درگاه',
            'domain' => 'no-gw.test',
            'is_active' => true,
            'payment_gateway_id' => null,
        ]);

        $resolver = app(PaymentGatewayResolver::class);
        $resolved = $resolver->resolveForSite($site->id);

        $this->assertSame('zarinpal', $resolved->name());
    }

    public function test_admin_can_create_idpay_gateway(): void
    {
        $this->actingAs($this->admin);

        $response = $this->post(route('admin.payment-gateways.store'), [
            'name' => 'آی‌دی‌پی تست',
            'driver' => PaymentGateway::DRIVER_IDPAY,
            'api_key' => 'test-api-key-36-chars-long-xxxx',
            'sandbox' => true,
            'is_active' => true,
            'is_default' => false,
        ]);

        $response->assertRedirect(route('admin.payment-gateways.index'));

        $gw = PaymentGateway::where('name', 'آی‌دی‌پی تست')->first();
        $this->assertNotNull($gw);
        $this->assertSame(PaymentGateway::DRIVER_IDPAY, $gw->driver);
        $this->assertSame('test-api-key-36-chars-long-xxxx', $gw->config['api_key']);
        $this->assertTrue($gw->config['sandbox']);
    }

    public function test_site_has_bank_gateway_module(): void
    {
        $bankGatewayModule = \App\Models\Module::where('slug', 'bank_gateway')->first();
        $this->assertNotNull($bankGatewayModule, 'ماژول bank_gateway باید از مایگریشن seed شده باشد');

        $customer = Customer::create([
            'name' => 'مشتری',
            'email' => 'bg@test.local',
            'mobile' => '09125555555',
        ]);

        $site = Site::create([
            'customer_id' => $customer->id,
            'title' => 'سایت با ماژول',
            'domain' => 'bg.test',
            'is_active' => true,
        ]);

        $this->assertFalse($site->hasBankGatewayModule());

        $site->modules()->attach($bankGatewayModule->id, ['is_active' => true]);

        $site->refresh();
        $this->assertTrue($site->hasBankGatewayModule());
    }

    public function test_admin_can_create_and_update_melli_gateway_with_scoped_config(): void
    {
        $this->actingAs($this->admin);

        $key = base64_encode(str_repeat('A', 24));
        $response = $this->post(route('admin.payment-gateways.store'), [
            'name' => 'بانک ملی سداد',
            'driver' => PaymentGateway::DRIVER_MELLI,
            'sort_order' => 3,
            'config' => [
                'melli' => [
                    'merchant_id' => '000000140224193',
                    'terminal_id' => '24001234',
                    'transaction_key' => $key,
                    'sandbox' => '1',
                ],
            ],
            'is_active' => '1',
            'is_default' => '1',
        ]);

        $response->assertRedirect(route('admin.payment-gateways.index'));
        $response->assertSessionHas('success');

        $gw = PaymentGateway::where('driver', PaymentGateway::DRIVER_MELLI)->first();
        $this->assertNotNull($gw);
        $this->assertSame('بانک ملی سداد', $gw->name);
        $this->assertSame(3, $gw->sort_order);
        $this->assertTrue($gw->is_active);
        $this->assertTrue($gw->is_default);
        $this->assertSame('000000140224193', $gw->config['merchant_id']);
        $this->assertSame('24001234', $gw->config['terminal_id']);
        $this->assertSame($key, $gw->config['transaction_key']);
        $this->assertTrue($gw->config['sandbox']);

        $resolved = app(\App\Services\Payment\PaymentGatewayFactory::class)->fromModel($gw);
        $this->assertInstanceOf(\App\Services\Payment\MelliGateway::class, $resolved);
        $this->assertSame('melli', $resolved->name());

        // Update: uncheck sandbox and is_default and is_active
        $updateResponse = $this->put(route('admin.payment-gateways.update', $gw), [
            'name' => 'بانک ملی اصلی',
            'driver' => PaymentGateway::DRIVER_MELLI,
            'sort_order' => 1,
            'config' => [
                'melli' => [
                    'merchant_id' => '000000140224193',
                    'terminal_id' => '24009999',
                    'transaction_key' => $key,
                    'sandbox' => '0',
                ],
            ],
            'is_active' => '0',
            'is_default' => '0',
        ]);

        $updateResponse->assertRedirect(route('admin.payment-gateways.edit', $gw));
        $updateResponse->assertSessionHas('success');

        $gw->refresh();
        $this->assertSame('بانک ملی اصلی', $gw->name);
        $this->assertSame(1, $gw->sort_order);
        $this->assertSame('24009999', $gw->config['terminal_id']);
        $this->assertFalse($gw->config['sandbox']);
        $this->assertFalse($gw->is_active);
        $this->assertFalse($gw->is_default);
    }

    public function test_melli_gateway_validation_requires_credentials_and_blocks_inactive_default(): void
    {
        $this->actingAs($this->admin);

        $response = $this->post(route('admin.payment-gateways.store'), [
            'name' => 'بانک ملی ناقص',
            'driver' => PaymentGateway::DRIVER_MELLI,
            'config' => [
                'melli' => [
                    'merchant_id' => '',
                    'terminal_id' => '',
                    'transaction_key' => '',
                ],
            ],
            'is_active' => '0',
            'is_default' => '1',
        ]);

        $response->assertSessionHasErrors([
            'config.melli.merchant_id',
            'config.melli.terminal_id',
            'config.melli.transaction_key',
            'is_default',
        ]);
    }

    public function test_melli_gateway_request_and_verify_with_http_fake(): void
    {
        $key = base64_encode(str_repeat('K', 24));
        $gateway = new \App\Services\Payment\MelliGateway([
            'merchant_id' => '000000140224193',
            'terminal_id' => '24001234',
            'transaction_key' => $key,
            'sandbox' => false,
        ]);

        \Illuminate\Support\Facades\Http::fake([
            'https://sadad.shaparak.ir/vpg/api/v0/Request/PaymentRequest' => \Illuminate\Support\Facades\Http::response([
                'ResCode' => 0,
                'Token' => 'SADAD_TOKEN_12345',
                'Description' => 'موفق',
            ], 200),
            'https://sadad.shaparak.ir/vpg/api/v0/Advice/Verify' => \Illuminate\Support\Facades\Http::response([
                'ResCode' => 0,
                'Amount' => 150000,
                'RetrivalRefNo' => '9876543210',
                'SystemTraceNo' => '112233',
            ], 200),
        ]);

        $req = $gateway->request(150000, 'https://panel.safhenokhost.ir/callback', 'خرید تست', '501');
        $this->assertTrue($req['success']);
        $this->assertSame('SADAD_TOKEN_12345', $req['authority']);
        $this->assertStringContainsString('SADAD_TOKEN_12345', $req['redirect_url']);

        $ver = $gateway->verify('SADAD_TOKEN_12345', 150000, '501');
        $this->assertTrue($ver['verified']);
        $this->assertSame('9876543210', $ver['ref']);

        // Amount mismatch must fail closed
        $mismatch = $gateway->verify('SADAD_TOKEN_12345', 999999, '501');
        $this->assertFalse($mismatch['verified']);
    }

    public function test_payment_callback_parser_handles_zarinpal_idpay_and_melli(): void
    {
        $melliReq = \Illuminate\Http\Request::create('/callback', 'POST', [
            'ResCode' => '0',
            'Token' => 'TOK-99',
            'OrderId' => '42',
        ]);
        $melliParsed = \App\Services\Payment\PaymentCallbackParser::parse($melliReq, 'melli');
        $this->assertTrue($melliParsed['ok']);
        $this->assertSame('TOK-99', $melliParsed['authority']);
        $this->assertSame('42', $melliParsed['order_id']);

        $idpayReq = \Illuminate\Http\Request::create('/callback', 'GET', [
            'status' => '100',
            'id' => 'IDP-77',
            'order_id' => '12',
        ]);
        $idpayParsed = \App\Services\Payment\PaymentCallbackParser::parse($idpayReq, 'idpay');
        $this->assertTrue($idpayParsed['ok']);
        $this->assertSame('IDP-77', $idpayParsed['authority']);

        $zarinReq = \Illuminate\Http\Request::create('/callback', 'GET', [
            'Status' => 'OK',
            'Authority' => 'A000123',
        ]);
        $zarinParsed = \App\Services\Payment\PaymentCallbackParser::parse($zarinReq, 'zarinpal');
        $this->assertTrue($zarinParsed['ok']);
        $this->assertSame('A000123', $zarinParsed['authority']);
    }

    public function test_admin_payment_gateway_views_render_melli_and_secret_toggles(): void
    {
        $this->actingAs($this->admin);

        $createRes = $this->get(route('admin.payment-gateways.create'));
        $createRes->assertOk();
        $createRes->assertSee('بانک ملی (سداد)');
        $createRes->assertSee('config[melli][merchant_id]', false);
        $createRes->assertSee('config[melli][terminal_id]', false);
        $createRes->assertSee('config[melli][transaction_key]', false);
        $createRes->assertSee('pg-toggle-secret', false);

        $gw = PaymentGateway::create([
            'name' => 'ملی نمایش',
            'driver' => PaymentGateway::DRIVER_MELLI,
            'config' => [
                'merchant_id' => '000000140224193',
                'terminal_id' => '24001234',
                'transaction_key' => base64_encode(str_repeat('B', 24)),
                'sandbox' => false,
            ],
            'is_active' => true,
            'is_default' => false,
            'sort_order' => 2,
        ]);

        $indexRes = $this->get(route('admin.payment-gateways.index'));
        $indexRes->assertOk();
        $indexRes->assertSee('ملی نمایش');
        $indexRes->assertSee('بانک ملی (سداد)');

        $editRes = $this->get(route('admin.payment-gateways.edit', $gw));
        $editRes->assertOk();
        $editRes->assertSee('000000140224193');
        $editRes->assertSee('24001234');
    }
}
