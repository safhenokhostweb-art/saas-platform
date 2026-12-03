<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SaasPackage;
use App\Models\SaasPackageCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaasPackageController extends Controller
{
    public function index(Request $request)
    {
        $packages = SaasPackage::with('category')
            ->when($request->filled('category'), fn ($q) => $q->where('category_id', (int) $request->category))
            ->when($request->filled('q'), function ($q) use ($request) {
                $term = trim((string) $request->q);
                $q->where(function ($inner) use ($term) {
                    $inner->where('title', 'like', "%{$term}%")
                        ->orWhere('slug', 'like', "%{$term}%")
                        ->orWhere('subtitle', 'like', "%{$term}%");
                });
            })
            ->orderBy('sort_order')
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $categories = SaasPackageCategory::orderBy('sort_order')->orderBy('title')->get();

        return view('admin.saas-packages.packages.index', compact('packages', 'categories'));
    }

    public function create()
    {
        $categories = SaasPackageCategory::orderBy('sort_order')->orderBy('title')->get();

        return view('admin.saas-packages.packages.create', compact('categories'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title']);
        $this->normalize($request, $data);

        SaasPackage::create($data);

        return redirect()
            ->route('admin.saas-packages.packages.index')
            ->with('success', 'پکیج / محصول ذخیره شد.');
    }

    public function edit(SaasPackage $package)
    {
        $categories = SaasPackageCategory::orderBy('sort_order')->orderBy('title')->get();

        return view('admin.saas-packages.packages.edit', compact('package', 'categories'));
    }

    public function update(Request $request, SaasPackage $package)
    {
        $data = $this->validated($request, $package);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title'], $package->id);
        $this->normalize($request, $data);

        $package->update($data);

        return redirect()
            ->route('admin.saas-packages.packages.index')
            ->with('success', 'پکیج / محصول به‌روزرسانی شد.');
    }

    public function destroy(SaasPackage $package)
    {
        $package->delete();

        return redirect()
            ->route('admin.saas-packages.packages.index')
            ->with('success', 'پکیج / محصول حذف شد.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SaasPackage $package = null): array
    {
        return $request->validate([
            'category_id' => ['nullable', 'exists:saas_package_categories,id'],
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('saas_packages', 'slug')->ignore($package?->id),
            ],
            'subtitle' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:20000'],
            'price' => ['required', 'integer', 'min:0'],
            'discount_price' => ['nullable', 'integer', 'min:0'],
            'billing_cycle' => ['required', Rule::in([
                SaasPackage::CYCLE_ONE_TIME,
                SaasPackage::CYCLE_MONTHLY,
                SaasPackage::CYCLE_YEARLY,
            ])],
            'delivery_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'features' => ['nullable', 'array'],
            'features.*' => ['nullable', 'string', 'max:500'],
            'badge_text' => ['nullable', 'string', 'max:100'],
            'checkout_mode' => ['required', Rule::in([
                SaasPackage::CHECKOUT_DIRECT,
                SaasPackage::CHECKOUT_REQUEST,
            ])],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function normalize(Request $request, array &$data): void
    {
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['features'] = array_values(array_filter(array_map(
            static fn ($item) => is_string($item) ? trim($item) : '',
            (array) ($data['features'] ?? [])
        ), static fn ($item) => $item !== ''));

        $discount = $data['discount_price'] ?? null;
        if ($discount === '' || ($discount !== null && (int) $discount >= (int) $data['price'])) {
            $data['discount_price'] = null;
        }

        $data['is_featured'] = $request->boolean('is_featured');
        $data['is_active'] = $request->boolean('is_active', true);
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'package-' . Str::lower(Str::random(6));
        }

        $slug = $base;
        $i = 1;
        while (SaasPackage::where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
