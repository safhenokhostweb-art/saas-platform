<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SaasPackageOrder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SaasPackageOrderController extends Controller
{
    public function index(Request $request)
    {
        $orders = SaasPackageOrder::with(['package', 'site'])
            ->when($request->filled('status'), fn ($q) => $q->where('status', (string) $request->status))
            ->when($request->filled('payment_status'), fn ($q) => $q->where('payment_status', (string) $request->payment_status))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($inner) use ($term) {
                    $inner->where('order_number', 'like', "%{$term}%")
                        ->orWhere('customer_name', 'like', "%{$term}%")
                        ->orWhere('customer_phone', 'like', "%{$term}%")
                        ->orWhere('domain_or_business', 'like', "%{$term}%");
                });
            })
            ->orderByDesc('id')
            ->paginate(25)
            ->withQueryString();

        return view('admin.saas-packages.orders.index', compact('orders'));
    }

    public function show(SaasPackageOrder $order)
    {
        $order->load(['package.category', 'site']);

        return view('admin.saas-packages.orders.show', compact('order'));
    }

    public function update(Request $request, SaasPackageOrder $order)
    {
        $data = $request->validate([
            'status' => ['required', Rule::in([
                SaasPackageOrder::STATUS_NEW,
                SaasPackageOrder::STATUS_IN_REVIEW,
                SaasPackageOrder::STATUS_IN_PROGRESS,
                SaasPackageOrder::STATUS_COMPLETED,
                SaasPackageOrder::STATUS_CANCELLED,
            ])],
            'payment_status' => ['required', Rule::in([
                SaasPackageOrder::PAYMENT_UNPAID,
                SaasPackageOrder::PAYMENT_PAID,
                SaasPackageOrder::PAYMENT_FAILED,
            ])],
            'admin_notes' => ['nullable', 'string', 'max:10000'],
        ]);

        $order->update($data);

        return redirect()
            ->route('admin.saas-packages.orders.show', $order)
            ->with('success', 'سفارش به‌روزرسانی شد.');
    }
}
