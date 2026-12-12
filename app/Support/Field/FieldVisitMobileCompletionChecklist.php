<?php

namespace App\Support\Field;

use App\Models\FieldFormSubmission;
use App\Models\FieldFormTemplate;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use Illuminate\Support\Collection;

final class FieldVisitMobileCompletionChecklist
{
    /**
     * @param  Collection<int, FieldFormTemplate>  $formTemplates
     * @return list<array{key: string, label: string, required: bool, done: bool}>
     */
    public static function build(FieldVisit $visit, Collection $formTemplates): array
    {
        $submittedTemplateIds = FieldFormSubmission::query()
            ->where('field_visit_id', $visit->id)
            ->pluck('field_form_template_id')
            ->unique()
            ->all();

        $pendingRequiredForms = $formTemplates
            ->filter(fn (FieldFormTemplate $template) => self::templateRequiresSubmission($template))
            ->filter(fn (FieldFormTemplate $template) => ! in_array($template->id, $submittedTemplateIds, true));

        $requiresForms = $formTemplates->contains(fn (FieldFormTemplate $template) => self::templateRequiresSubmission($template));
        $formsDone = $requiresForms
            ? $pendingRequiredForms->isEmpty()
            : $submittedTemplateIds !== [];

        $signed = filled($visit->customer_signature) || $visit->signed_at !== null;
        $photoCount = FieldVisitAttachment::query()->where('field_visit_id', $visit->id)->count();

        return [
            [
                'key' => 'signature',
                'label' => 'Assinatura do cliente',
                'required' => false,
                'done' => $signed,
            ],
            [
                'key' => 'forms',
                'label' => $requiresForms ? 'Formulários obrigatórios' : 'Formulários',
                'required' => $requiresForms,
                'done' => $formsDone,
            ],
            [
                'key' => 'photos',
                'label' => 'Fotos da visita',
                'required' => false,
                'done' => $photoCount > 0,
            ],
        ];
    }

    private static function templateRequiresSubmission(FieldFormTemplate $template): bool
    {
        foreach ($template->schema ?? [] as $field) {
            if (($field['required'] ?? false) === true) {
                return true;
            }
        }

        return false;
    }
}
