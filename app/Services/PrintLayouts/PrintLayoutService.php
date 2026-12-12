<?php

namespace App\Services\PrintLayouts;

use App\Enums\PrintDocumentType;
use App\Models\PrintLayout;
use App\Support\PrintLayouts\PrintLayoutDesignNormalizer;
use App\Support\PrintLayouts\PrintLayoutPresets;
use App\Support\PrintLayouts\PrintLayoutStyleMap;
use Illuminate\Database\Eloquent\ModelNotFoundException;

class PrintLayoutService
{
    public function ensureDefaults(): void
    {
        foreach (PrintDocumentType::seedable() as $type) {
            $exists = PrintLayout::query()
                ->where('document_type', $type)
                ->exists();

            if ($exists) {
                continue;
            }

            $presetKey = $type === PrintDocumentType::PdvReceipt ? 'thermal_80' : 'a4';
            $preset = PrintLayoutStyleMap::paperPresets()[$presetKey];
            $design = PrintLayoutPresets::for($type);

            PrintLayout::query()->create([
                'name' => 'Padrão — '.$type->label(),
                'document_type' => $type,
                'paper_preset' => $presetKey,
                'page_width_mm' => $preset['widthMm'],
                'page_height_mm' => $preset['heightMm'],
                'orientation' => 'portrait',
                'active' => true,
                'is_default' => true,
                'is_system' => true,
                'design' => $design,
            ]);
        }
    }

    public function defaultFor(PrintDocumentType $type, ?string $layoutId = null): PrintLayout
    {
        $this->ensureDefaults();

        if ($layoutId) {
            $layout = PrintLayout::query()
                ->where('id', $layoutId)
                ->where('document_type', $type)
                ->where('active', true)
                ->first();

            if ($layout) {
                return $layout;
            }
        }

        $layout = PrintLayout::query()
            ->where('document_type', $type)
            ->where('is_default', true)
            ->where('active', true)
            ->first();

        if (! $layout) {
            throw new ModelNotFoundException('Layout padrão não encontrado para '.$type->value);
        }

        return $layout;
    }

    public function restorePreset(PrintLayout $layout): void
    {
        $design = PrintLayoutPresets::for($layout->document_type);
        $layout->update(['design' => $design]);
        $layout->syncPageFromDesign();
        $layout->save();
    }

    public function duplicate(PrintLayout $layout): PrintLayout
    {
        return PrintLayout::query()->create([
            'name' => $layout->name.' (cópia)',
            'document_type' => $layout->document_type,
            'paper_preset' => $layout->paper_preset,
            'page_width_mm' => $layout->page_width_mm,
            'page_height_mm' => $layout->page_height_mm,
            'orientation' => $layout->orientation,
            'active' => true,
            'is_default' => false,
            'is_system' => false,
            'design' => $layout->normalizedDesign(),
        ]);
    }

    public function setDefault(PrintLayout $layout): void
    {
        $layout->update(['is_default' => true, 'active' => true]);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    public function updateDesign(PrintLayout $layout, array $validated): void
    {
        $design = PrintLayoutDesignNormalizer::normalize($validated['design'] ?? []);
        $json = json_encode($design);

        if ($json !== false && strlen($json) > 2 * 1024 * 1024) {
            abort(422, 'O layout excede o tamanho máximo permitido (2 MB).');
        }

        $layout->design = $design;
        $layout->syncPageFromDesign();

        if (isset($validated['paper_preset'])) {
            $layout->paper_preset = $validated['paper_preset'];
        }

        $layout->save();
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    public function mergePresetData(array $validated, ?PrintLayout $existing = null): array
    {
        $presetKey = $validated['paper_preset'] ?? $existing?->paper_preset ?? 'a4';
        $presets = PrintLayoutStyleMap::paperPresets();

        if ($presetKey !== 'custom' && isset($presets[$presetKey])) {
            $preset = $presets[$presetKey];
            $validated['page_width_mm'] ??= $preset['widthMm'];
            $validated['page_height_mm'] ??= $preset['heightMm'];
        }

        $validated['orientation'] ??= $existing?->orientation ?? 'portrait';

        return $validated;
    }

    public function canDelete(PrintLayout $layout): bool
    {
        if ($layout->is_system) {
            $count = PrintLayout::query()
                ->where('document_type', $layout->document_type)
                ->count();

            if ($count <= 1) {
                return false;
            }
        }

        return true;
    }
}
