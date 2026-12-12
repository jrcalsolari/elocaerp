<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\EntityType;
use App\Enums\FieldVisitStatus;
use App\Events\Field\FieldVisitUpdated;
use App\Http\Controllers\Controller;
use App\Http\Requests\Field\TransitionFieldVisitRequest;
use App\Models\Comment;
use App\Models\FieldExpense;
use App\Models\FieldFormSubmission;
use App\Models\FieldFormTemplate;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use App\Services\Field\FieldFormService;
use App\Services\Field\FieldPushNotificationService;
use App\Services\Field\FieldSlaService;
use App\Services\Field\FieldTechnicianResolver;
use App\Services\Field\FieldVisitAgendaOrderService;
use App\Services\Field\FieldVisitCustomerNoticeService;
use App\Services\Field\FieldVisitService;
use App\Support\Field\FieldVisitMobileCompletionChecklist;
use App\Support\Field\FieldVisitMobilePresenter;
use App\Support\Field\FieldVisitTransitionCatalog;
use App\Support\Status\StatusDefinitionJoin;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

class FieldVisitApiController extends Controller
{
    /**
     * @return array<string, mixed>
     */
    private function technicianSelfService(Request $request): bool
    {
        $mode = strtolower((string) $request->header('X-LocERP-Field-App', 'technician'));

        return $mode !== 'manager';
    }

    /**
     * @return array<string, mixed>
     */
    private function mobileContext(Request $request): array
    {
        $technician = app(FieldTechnicianResolver::class)->forUser($request->user());

        return array_filter([
            'tenant_member_id' => $request->user()?->getKey(),
            'field_technician_id' => $technician?->id,
            'source' => $this->technicianSelfService($request) ? 'mobile_api' : 'manager_api',
        ]);
    }

    public function index(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $request->validate([
            'mine' => ['sometimes', 'boolean'],
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'tab' => ['sometimes', Rule::in(['scheduled', 'impeded', 'completed'])],
            'status' => ['sometimes', 'string', 'max:30'],
            'q' => ['sometimes', 'string', 'max:100'],
            'technician_id' => ['sometimes', 'uuid', 'exists:field_technicians,id'],
        ]);

        $mine = $request->boolean('mine');
        $technician = $technicians->forUser($request->user());

        $query = FieldVisit::query()
            ->with([
                'serviceOrder:id,number',
                'activityType:id,name,color',
                'address.partner:id,name',
                'responsibleTechnician.partner:id,name',
            ])
            ->whereNull('archived_at');

        $summaryQuery = FieldVisit::query()->whereNull('archived_at');
        FieldVisitMobilePresenter::applyDayScope($summaryQuery, $request);

        FieldVisitMobilePresenter::applyIndexFilters($query, $request);

        if ($mine) {
            if ($technician === null) {
                $query->whereRaw('0 = 1');
                $summaryQuery->whereRaw('0 = 1');
            } else {
                $query->where('responsible_technician_id', $technician->id);
                $summaryQuery->where('responsible_technician_id', $technician->id);
            }
        } elseif ($request->filled('technician_id')) {
            $technicianFilter = $request->input('technician_id');
            $query->where('responsible_technician_id', $technicianFilter);
            $summaryQuery->where('responsible_technician_id', $technicianFilter);
        }

        $visits = $query
            ->orderByRaw('CASE WHEN sequence IS NULL THEN 1 ELSE 0 END')
            ->orderBy('sequence')
            ->orderBy('scheduled_at')
            ->limit(100)
            ->get()
            ->map(fn (FieldVisit $visit) => FieldVisitMobilePresenter::listItem($visit))
            ->values();

        $effectiveDate = null;
        if ($request->filled('date') || $request->filled('tab')) {
            $effectiveDate = $request->input('date', now()->toDateString());
        }

        $meta = [
            'date' => $effectiveDate,
            'tab' => $request->input('tab'),
        ];

        if ($effectiveDate !== null) {
            $meta['summary'] = FieldVisitMobilePresenter::summarizeDay($summaryQuery);
        }

        return response()->json([
            'data' => $visits,
            'meta' => $meta,
        ]);
    }

    public function updateDispatch(Request $request, FieldVisit $fieldVisit, FieldSlaService $sla): JsonResponse
    {
        $this->authorize('field.dispatch.view');

        $data = $request->validate([
            'responsible_technician_id' => ['sometimes', 'nullable', 'uuid', 'exists:field_technicians,id'],
            'scheduled_at' => ['sometimes', 'nullable', 'date'],
        ]);

        if ($data === []) {
            return response()->json(['data' => $fieldVisit]);
        }

        $previousTechnicianId = $fieldVisit->responsible_technician_id;

        if (array_key_exists('responsible_technician_id', $data)) {
            $fieldVisit->responsible_technician_id = $data['responsible_technician_id'];
        }

        if (array_key_exists('scheduled_at', $data)) {
            $fieldVisit->scheduled_at = $data['scheduled_at'];
        }

        $fieldVisit->save();
        $fresh = $fieldVisit->fresh(['responsibleTechnician.partner', 'serviceOrder']);
        $sla->applyToVisit($fresh);

        if (tenancy()->initialized) {
            FieldVisitUpdated::dispatch($fresh, (string) tenant('id'));
        }

        $push = app(FieldPushNotificationService::class);
        $reassigned = array_key_exists('responsible_technician_id', $data)
            && $fresh->responsible_technician_id !== null
            && $fresh->responsible_technician_id !== $previousTechnicianId;

        if ($reassigned && $fresh->responsibleTechnician !== null) {
            $push->notifyTechnician(
                $fresh->responsibleTechnician,
                'Nova visita atribuída',
                'O.S. '.($fresh->serviceOrder?->number ?? '—'),
                [
                    'type' => 'field.visit.assigned',
                    'visit_id' => $fresh->id,
                    'commercial_document_id' => $fresh->commercial_document_id,
                ],
            );
        } else {
            $push->notifyVisitUpdated($fresh);
        }

        return response()->json(['data' => $fresh]);
    }

    public function show(Request $request, FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $fieldVisit->load([
            'serviceOrder.parties.partner:id,name,email',
            'activityType',
            'address.partner:id,name,email',
            'responsibleTechnician.partner:id,name',
            'statusEvents' => fn ($query) => $query->orderBy('created_at'),
        ]);

        $catalog = FieldVisitTransitionCatalog::forVisit($fieldVisit, mobile: $this->technicianSelfService($request));
        $registeredLabels = StatusDefinitionJoin::labelsFor(EntityType::FieldVisit, $catalog['transitions']);
        $catalog['labels'] = collect($catalog['labels'])
            ->map(fn (string $label, string $key) => ($registeredLabels[$key] ?? $key) !== $key ? $registeredLabels[$key] : $label)
            ->all();

        $formTemplates = FieldFormTemplate::query()
            ->whereNull('archived_at')
            ->orderBy('name')
            ->get(['id', 'name', 'schema']);

        $latestAnswers = FieldFormSubmission::query()
            ->where('field_visit_id', $fieldVisit->id)
            ->orderByDesc('created_at')
            ->get()
            ->unique('field_form_template_id')
            ->keyBy('field_form_template_id');

        $agenda = app(FieldVisitAgendaOrderService::class);

        $payload = [
            'data' => array_merge(FieldVisitMobilePresenter::detail($fieldVisit), [
                'is_next_in_agenda' => $agenda->isNextOpenVisit($fieldVisit),
            ]),
            'transition_statuses' => $catalog['transitions'],
            'transition_labels' => $catalog['labels'],
            'form_templates' => $formTemplates->map(fn (FieldFormTemplate $template) => [
                'id' => $template->id,
                'name' => $template->name,
                'schema' => $template->schema,
                'answers' => $latestAnswers->get($template->id)?->answers,
            ])->values(),
            'completion_checklist' => FieldVisitMobileCompletionChecklist::build($fieldVisit, $formTemplates),
        ];

        if (! $this->technicianSelfService($request)) {
            $payload['execution'] = FieldMobileExecutionApiController::executionPayload($fieldVisit);
        }

        return response()->json($payload);
    }

    public function transition(TransitionFieldVisitRequest $request, FieldVisit $fieldVisit, FieldVisitService $service, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.transition');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $to = FieldVisitStatus::from($request->validated('status'));

        $context = array_merge($request->validated(), $this->mobileContext($request));

        try {
            $service->transition(
                $fieldVisit,
                $to,
                $request->user(),
                $this->technicianSelfService($request),
                $context,
            );
        } catch (InvalidArgumentException $exception) {
            throw ValidationException::withMessages(['status' => [$exception->getMessage()]]);
        }

        return response()->json(['data' => $fieldVisit->fresh(['statusEvents'])]);
    }

    public function submitForm(
        Request $request,
        FieldVisit $fieldVisit,
        FieldFormService $forms,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.update');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $data = $request->validate([
            'field_form_template_id' => ['required', 'uuid', 'exists:field_form_templates,id'],
            'context' => ['required', 'string', 'max:30'],
            'answers' => ['nullable', 'array'],
        ]);

        $template = FieldFormTemplate::query()->findOrFail($data['field_form_template_id']);
        $submission = $forms->submit($fieldVisit, $template, $data['context'], $data['answers'] ?? []);

        return response()->json(['data' => $submission], 201);
    }

    public function sign(
        Request $request,
        FieldVisit $fieldVisit,
        FieldVisitService $service,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.update');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $data = $request->validate([
            'signature' => ['required', 'string', 'max:500000'],
        ]);

        $visit = $service->sign($fieldVisit, $data['signature']);

        return response()->json(['data' => $visit]);
    }

    public function attachmentsIndex(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $items = $fieldVisit->attachments()
            ->orderByDesc('created_at')
            ->get(['id', 'caption', 'mime', 'image_data', 'created_at'])
            ->map(fn (FieldVisitAttachment $row) => [
                'id' => $row->id,
                'caption' => $row->caption,
                'mime' => $row->mime,
                'image_data' => $row->image_data,
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function expensesIndex(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $items = FieldExpense::query()
            ->where('field_visit_id', $fieldVisit->id)
            ->orderByDesc('created_at')
            ->get(['id', 'amount', 'description', 'status', 'receipt_image', 'created_at'])
            ->map(fn (FieldExpense $row) => [
                'id' => $row->id,
                'amount' => (float) $row->amount,
                'description' => $row->description,
                'status' => $row->status,
                'receipt_image' => $row->receipt_image,
                'has_receipt' => filled($row->receipt_image),
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function attachmentsStore(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
    ): JsonResponse {
        $this->authorize('field.visits.update');

        $data = $request->validate([
            'image_data' => ['required', 'string', 'max:800000'],
            'caption' => ['nullable', 'string', 'max:255'],
            'mime' => ['nullable', 'string', 'max:80'],
        ]);

        if ($this->technicianSelfService($request)) {
            $technician = $technicians->forUser($request->user());
            if ($technician === null || $fieldVisit->responsible_technician_id !== $technician->id) {
                throw ValidationException::withMessages([
                    'field_visit_id' => ['Visita não pertence ao colaborador logado.'],
                ]);
            }
        }

        $mime = $data['mime'] ?? 'image/jpeg';
        if (str_starts_with($data['image_data'], 'data:')) {
            if (preg_match('/^data:([^;]+);base64,/', $data['image_data'], $matches)) {
                $mime = $matches[1];
            }
        }

        $technician = $technicians->forUser($request->user());

        $attachment = FieldVisitAttachment::query()->create([
            'field_visit_id' => $fieldVisit->id,
            'caption' => $data['caption'] ?? null,
            'mime' => $mime,
            'image_data' => $data['image_data'],
            'field_technician_id' => $technician?->id,
        ]);

        return response()->json([
            'data' => [
                'id' => $attachment->id,
                'caption' => $attachment->caption,
                'mime' => $attachment->mime,
                'created_at' => $attachment->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    public function trackingLink(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
        FieldVisitCustomerNoticeService $notices,
    ): JsonResponse {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        return response()->json($notices->trackingLink($fieldVisit));
    }

    public function enRouteShare(
        Request $request,
        FieldVisit $fieldVisit,
        FieldTechnicianResolver $technicians,
        FieldVisitCustomerNoticeService $notices,
    ): JsonResponse {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        return response()->json($notices->notifyDisplacement($fieldVisit));
    }

    public function commentsIndex(Request $request, FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $items = $fieldVisit->comments()
            ->limit(50)
            ->get(['id', 'body', 'user_name', 'created_at'])
            ->map(fn (Comment $row) => [
                'id' => $row->id,
                'body' => $row->body,
                'user_name' => $row->user_name,
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values();

        return response()->json(['data' => $items]);
    }

    public function commentsStore(Request $request, FieldVisit $fieldVisit, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.update');
        $this->assertMobileVisitAccess($request, $technicians, $fieldVisit);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:5000'],
        ]);

        $comment = $fieldVisit->comments()->create([
            'body' => $data['body'],
            'user_id' => $request->user()?->id,
            'user_name' => $request->user()?->name,
        ]);

        return response()->json([
            'data' => [
                'id' => $comment->id,
                'body' => $comment->body,
                'user_name' => $comment->user_name,
                'created_at' => $comment->created_at?->toIso8601String(),
            ],
        ], 201);
    }

    private function assertMobileVisitAccess(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldVisit $visit,
    ): void {
        if (! $this->technicianSelfService($request)) {
            return;
        }

        $technician = $technicians->forUser($request->user());
        if ($technician === null || $visit->responsible_technician_id !== $technician->id) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Visita não pertence ao colaborador logado.'],
            ]);
        }
    }
}
