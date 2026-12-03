<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SaasPackageCategory;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class SaasPackageCategoryController extends Controller
{
    public function index()
    {
        $categories = SaasPackageCategory::withCount('packages')
            ->orderBy('sort_order')
            ->orderBy('title')
            ->get();

        return view('admin.saas-packages.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.saas-packages.categories.create');
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title']);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active', true);

        SaasPackageCategory::create($data);

        return redirect()
            ->route('admin.saas-packages.categories.index')
            ->with('success', 'دسته‌بندی پکیج‌ها ذخیره شد.');
    }

    public function edit(SaasPackageCategory $category)
    {
        return view('admin.saas-packages.categories.edit', compact('category'));
    }

    public function update(Request $request, SaasPackageCategory $category)
    {
        $data = $this->validated($request, $category);
        $data['slug'] = $this->uniqueSlug($data['slug'] ?: $data['title'], $category->id);
        $data['sort_order'] = (int) ($data['sort_order'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        $category->update($data);

        return redirect()
            ->route('admin.saas-packages.categories.index')
            ->with('success', 'دسته‌بندی پکیج‌ها به‌روزرسانی شد.');
    }

    public function destroy(SaasPackageCategory $category)
    {
        $category->delete();

        return redirect()
            ->route('admin.saas-packages.categories.index')
            ->with('success', 'دسته‌بندی حذف شد. پکیج‌های آن بدون دسته‌بندی باقی می‌مانند.');
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?SaasPackageCategory $category = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => [
                'nullable', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('saas_package_categories', 'slug')->ignore($category?->id),
            ],
            'icon' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:100000'],
        ]);
    }

    private function uniqueSlug(string $source, ?int $ignoreId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'category-' . Str::lower(Str::random(6));
        }

        $slug = $base;
        $i = 1;
        while (SaasPackageCategory::where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = $base . '-' . $i++;
        }

        return $slug;
    }
}
