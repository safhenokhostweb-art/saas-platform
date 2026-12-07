<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PaymentGatewayController extends Controller
{
    public function index()
    {
        $gateways = PaymentGateway::orderBy('sort_order')->orderBy('id')->get();
        return view('admin.payment-gateways.index', compact('gateways'));
    }

    public function create()
    {
        return view('admin.payment-gateways.create', [
            'drivers' => PaymentGateway::drivers(),
            'driverFields' => PaymentGateway::allDriverFields(),
        ]);
    }

    public function store(Request $request)
    {
        $payload = $this->validateAndBuildPayload($request);

        $gateway = DB::transaction(function () use ($payload) {
            if ($payload['is_default']) {
                PaymentGateway::where('is_default', true)->update(['is_default' => false]);
            }

            return PaymentGateway::create($payload);
        });

        return redirect()
            ->route('admin.payment-gateways.index')
            ->with('success', "درگاه «{$gateway->name}» با موفقیت ایجاد شد.");
    }

    public function edit(PaymentGateway $paymentGateway)
    {
        return view('admin.payment-gateways.edit', [
            'paymentGateway' => $paymentGateway,
            'drivers' => PaymentGateway::drivers(),
            'driverFields' => PaymentGateway::allDriverFields(),
        ]);
    }

    public function update(Request $request, PaymentGateway $paymentGateway)
    {
        $payload = $this->validateAndBuildPayload($request, $paymentGateway);

        DB::transaction(function () use ($paymentGateway, $payload) {
            if ($payload['is_default']) {
                PaymentGateway::where('is_default', true)
                    ->where('id', '!=', $paymentGateway->id)
                    ->update(['is_default' => false]);
            }

            $paymentGateway->update($payload);
        });

        return redirect()
            ->route('admin.payment-gateways.edit', $paymentGateway)
            ->with('success', "تنظیمات درگاه «{$paymentGateway->name}» با موفقیت ذخیره شد.");
    }

    public function destroy(PaymentGateway $paymentGateway)
    {
        if ($paymentGateway->invoices()->exists()) {
            return redirect()->route('admin.payment-gateways.index')
                ->with('error', 'این درگاه در فاکتورها استفاده شده و قابل حذف نیست.');
        }

        $name = $paymentGateway->name;
        $wasDefault = $paymentGateway->is_default;

        DB::transaction(function () use ($paymentGateway, $wasDefault) {
            $paymentGateway->sites()->update(['payment_gateway_id' => null]);
            $paymentGateway->delete();

            if ($wasDefault) {
                $first = PaymentGateway::where('is_active', true)
                    ->orderBy('sort_order')
                    ->orderBy('id')
                    ->first();
                if ($first) {
                    $first->update(['is_default' => true]);
                }
            }
        });

        return redirect()->route('admin.payment-gateways.index')
            ->with('success', "درگاه «{$name}» حذف شد.");
    }

    /**
     * اعتبارسنجی یکپارچه بر اساس اسکیما و ساخت payload تمیز بدون از دست رفتن یا تداخل کلیدها.
     */
    private function validateAndBuildPayload(Request $request, ?PaymentGateway $existing = null): array
    {
        $input = $request->all();
        $driver = (string) ($input['driver'] ?? '');
        $driverFields = PaymentGateway::configFields($driver);

        if (!isset($input['config']) || !is_array($input['config'])) {
            $input['config'] = [];
        }
        if (!isset($input['config'][$driver]) || !is_array($input['config'][$driver])) {
            $input['config'][$driver] = [];
        }

        foreach ($driverFields as $fieldKey => $meta) {
            $hasScoped = array_key_exists($fieldKey, $input['config'][$driver]);
            if (!$hasScoped && array_key_exists($fieldKey, $input)) {
                $input['config'][$driver][$fieldKey] = $input[$fieldKey];
                $hasScoped = true;
            }

            if (($meta['type'] ?? 'text') === 'boolean') {
                $raw = $hasScoped ? $input['config'][$driver][$fieldKey] : ($meta['default'] ?? false);
                $input['config'][$driver][$fieldKey] = filter_var($raw, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) ?? false;
            } elseif ($hasScoped && is_string($input['config'][$driver][$fieldKey])) {
                $input['config'][$driver][$fieldKey] = trim($input['config'][$driver][$fieldKey]);
            }
        }

        if (!array_key_exists('is_active', $input)) {
            $input['is_active'] = $existing ? (bool) $existing->is_active : true;
        } else {
            $input['is_active'] = filter_var($input['is_active'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        if (!array_key_exists('is_default', $input)) {
            $input['is_default'] = false;
        } else {
            $input['is_default'] = filter_var($input['is_default'], FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        }

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'driver' => ['required', Rule::in(array_keys(PaymentGateway::drivers()))],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['required', 'boolean'],
            'is_default' => ['required', 'boolean'],
        ];

        $attributes = [
            'name' => 'نام نمایشی درگاه',
            'driver' => 'نوع درگاه',
            'sort_order' => 'ترتیب نمایش',
            'is_active' => 'وضعیت فعال',
            'is_default' => 'درگاه پیش‌فرض',
        ];

        $messages = [
            'required' => 'وارد کردن :attribute الزامی است.',
            'string' => ':attribute باید متن معتبر باشد.',
            'integer' => ':attribute باید عدد صحیح باشد.',
            'max' => ':attribute نباید بیشتر از :max کاراکتر باشد.',
            'in' => ':attribute انتخاب‌شده معتبر نیست.',
        ];

        foreach ($driverFields as $fieldKey => $meta) {
            $fieldPath = "config.{$driver}.{$fieldKey}";
            $fieldRules = $meta['rules'] ?? ['string', 'max:255'];
            array_unshift($fieldRules, !empty($meta['required']) ? 'required' : 'nullable');
            $rules[$fieldPath] = $fieldRules;
            $attributes[$fieldPath] = $meta['label'] ?? $fieldKey;
        }

        $validator = Validator::make($input, $rules, $messages, $attributes);

        $validator->after(function ($validator) use ($input) {
            if (!empty($input['is_default']) && empty($input['is_active'])) {
                $validator->errors()->add('is_default', 'درگاه پیش‌فرض پلتفرم نمی‌تواند غیرفعال باشد.');
            }
        });

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $validated = $validator->validated();
        $rawConfig = $validated['config'][$driver] ?? [];
        $config = [];

        foreach ($driverFields as $fieldKey => $meta) {
            if (($meta['type'] ?? 'text') === 'boolean') {
                $config[$fieldKey] = (bool) ($rawConfig[$fieldKey] ?? ($meta['default'] ?? false));
            } else {
                $config[$fieldKey] = trim((string) ($rawConfig[$fieldKey] ?? ''));
            }
        }

        return [
            'name' => trim((string) $validated['name']),
            'driver' => $validated['driver'],
            'config' => $config,
            'is_active' => (bool) $validated['is_active'],
            'is_default' => (bool) $validated['is_default'],
            'sort_order' => (int) ($validated['sort_order'] ?? ($existing?->sort_order ?? 0)),
        ];
    }
}
