<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Models\ProductCategory;
use App\Support\Http\FlashesRelationSaved;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class ProductCategoryController extends Controller
{
    use FlashesRelationSaved;

    public function store(Request $request): RedirectResponse
    {
        $parentId = $request->input('parent_id');

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'name')->where(
                    fn ($query) => $parentId === null
                        ? $query->whereNull('parent_id')
                        : $query->where('parent_id', $parentId),
                ),
            ],
            'parent_id' => ['nullable', 'exists:product_categories,id'],
            'active' => ['boolean'],
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        $validated['active'] = $validated['active'] ?? true;

        $record = ProductCategory::query()->create($validated);

        return $this->backWithRelationSaved($request, 'productCategory', $record, 'Categoria criada.');
    }

    public function update(Request $request, ProductCategory $productCategory): RedirectResponse
    {
        $parentId = $request->input('parent_id', $productCategory->parent_id);

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
                Rule::unique('product_categories', 'name')
                    ->where(
                        fn ($query) => $parentId === null
                            ? $query->whereNull('parent_id')
                            : $query->where('parent_id', $parentId),
                    )
                    ->ignore($productCategory),
            ],
            'parent_id' => ['nullable', 'exists:product_categories,id'],
            'active' => ['boolean'],
        ]);

        if (isset($validated['name'])) {
            $validated['slug'] = Str::slug($validated['name']);
        }

        $productCategory->update($validated);

        return $this->backWithRelationSaved($request, 'productCategory', $productCategory->fresh(), 'Categoria atualizada.');
    }
}
