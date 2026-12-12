<?php

namespace App\Services\ProductLabels;

use App\Models\ProductLabel;
use App\Support\ProductLabels\PaperPresets;
use App\Support\ProductLabels\ProductLabelDesignMutator;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProductLabelService
{
    public function __construct(
        private readonly ProductLabelDesignMutator $designs,
    ) {}

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function mergePresetData(array $validated, ?ProductLabel $existing = null): array
    {
        $presetKey = $validated['paper_preset'] ?? $existing?->paper_preset ?? 'a4_2x5';
        $preset = PaperPresets::get($presetKey) ?? PaperPresets::get('a4_2x5');

        if ($presetKey !== 'custom' && $preset) {
            foreach ([
                'page_width_mm', 'page_height_mm', 'orientation', 'label_width_mm', 'label_height_mm',
                'columns', 'rows', 'gap_x_mm', 'gap_y_mm',
                'margin_top_mm', 'margin_right_mm', 'margin_bottom_mm', 'margin_left_mm',
            ] as $field) {
                if (! array_key_exists($field, $validated)) {
                    $validated[$field] = $preset[$field];
                }
            }
        }

        return $validated;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function create(array $payload): ProductLabel
    {
        $data = $this->mergePresetData($this->validateWrite($payload));
        $data['design'] = $this->designs->normalize(
            $payload['design'] ?? PaperPresets::defaultDesign(),
            (float) $data['label_width_mm'],
            (float) $data['label_height_mm'],
        );

        return ProductLabel::query()->create($data);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function update(ProductLabel $label, array $payload): ProductLabel
    {
        $data = $this->mergePresetData($this->validateWrite($payload, $label), $label);
        $label->update($data);

        if (isset($payload['design']) && is_array($payload['design'])) {
            $this->replaceDesign($label, $payload['design']);
        }

        return $label->fresh();
    }

    /**
     * @param  array<string, mixed>  $design
     */
    public function replaceDesign(ProductLabel $label, array $design): ProductLabel
    {
        $normalized = $this->designs->normalize(
            $design,
            (float) $label->label_width_mm,
            (float) $label->label_height_mm,
        );

        $this->assertDesign($normalized);
        $label->update(['design' => $normalized]);

        return $label->fresh();
    }

    /**
     * @param  array<string, mixed>  $baseDesign
     * @param  list<array<string, mixed>>  $operations
     * @return array{label: ProductLabel, applied: list<string>, errors: list<string>}
     */
    public function applyDesignOperations(ProductLabel $label, array $baseDesign, array $operations): array
    {
        $result = $this->designs->applyOperations(
            $baseDesign,
            $operations,
            (float) $label->label_width_mm,
            (float) $label->label_height_mm,
        );

        $this->assertDesign($result['design']);
        $label->update(['design' => $result['design']]);

        return [
            'label' => $label->fresh(),
            'applied' => $result['applied'],
            'errors' => $result['errors'],
        ];
    }

    public function duplicate(ProductLabel $label, ?string $name = null): ProductLabel
    {
        $base = $name ?: $label->name.' (cópia)';
        $candidate = $base;
        $suffix = 2;

        while (ProductLabel::query()->where('name', $candidate)->exists()) {
            $candidate = $base.' '.$suffix;
            $suffix++;
        }

        $copy = $label->replicate();
        $copy->name = $candidate;
        $copy->is_default = false;
        $copy->save();

        return $copy->fresh();
    }

    public function delete(ProductLabel $label): void
    {
        $label->delete();
    }

    /**
     * @return array<string, mixed>
     */
    public function serialize(ProductLabel $label): array
    {
        return [
            'id' => $label->id,
            'name' => $label->name,
            'active' => $label->active,
            'is_default' => $label->is_default,
            'paper_preset' => $label->paper_preset,
            ...$label->layoutArray(),
            'design' => $label->design,
            'preview_url' => route('settings.product-labels.preview', $label),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validateWrite(array $payload, ?ProductLabel $existing = null): array
    {
        $validator = Validator::make($payload, [
            'name' => [$existing ? 'sometimes' : 'required', 'string', 'max:255', Rule::unique('product_labels', 'name')->ignore($existing?->id)],
            'active' => ['sometimes', 'boolean'],
            'is_default' => ['sometimes', 'boolean'],
            'paper_preset' => [$existing ? 'sometimes' : 'required', 'string', Rule::in(PaperPresets::keys())],
            'page_width_mm' => ['nullable', 'numeric', 'min:10', 'max:500'],
            'page_height_mm' => ['nullable', 'numeric', 'min:10', 'max:500'],
            'orientation' => ['nullable', 'string', Rule::in(['portrait', 'landscape'])],
            'label_width_mm' => ['nullable', 'numeric', 'min:5', 'max:300'],
            'label_height_mm' => ['nullable', 'numeric', 'min:5', 'max:300'],
            'columns' => ['nullable', 'integer', 'min:1', 'max:10'],
            'rows' => ['nullable', 'integer', 'min:1', 'max:20'],
            'gap_x_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'gap_y_mm' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'margin_top_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_right_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_bottom_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'margin_left_mm' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, mixed>  $design
     */
    private function assertDesign(array $design): void
    {
        $validator = Validator::make(['design' => $design], [
            'design' => ['required', 'array'],
            'design.version' => ['required', 'integer', Rule::in([1])],
            'design.elements' => ['required', 'array', 'max:50'],
            'design.elements.*.id' => ['required', 'string', 'max:64'],
            'design.elements.*.type' => ['required', 'string', Rule::in(ProductLabelDesignMutator::ELEMENT_TYPES)],
            'design.elements.*.x' => ['required', 'numeric', 'min:0', 'max:300'],
            'design.elements.*.y' => ['required', 'numeric', 'min:0', 'max:300'],
            'design.elements.*.w' => ['required', 'numeric', 'min:1', 'max:300'],
            'design.elements.*.h' => ['required', 'numeric', 'min:0.5', 'max:300'],
            'design.elements.*.content' => ['nullable', 'string', 'max:500'],
            'design.elements.*.style' => ['nullable', 'array'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }
    }
}
