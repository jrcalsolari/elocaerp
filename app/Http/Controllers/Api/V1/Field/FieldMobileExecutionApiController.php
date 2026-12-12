<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\FieldVisitStatus;
use App\Http\Controllers\Controller;
use App\Models\Comment;
use App\Models\FieldExpense;
use App\Models\FieldFormSubmission;
use App\Models\FieldPending;
use App\Models\FieldVisit;
use App\Models\FieldVisitAttachment;
use App\Models\FieldVisitStatusEvent;
use App\Services\Field\FieldExpenseService;
use App\Services\Field\FieldTechnicianResolver;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FieldMobileExecutionApiController extends Controller
{
    private function isTechnicianApp(Request $request): bool
    {
        return strtolower((string) $request->header('X-LocERP-Field-App', 'technician')) !== 'manager';
    }

    /**
     * @return array<string, mixed>
     */
    public static function executionPayload(FieldVisit $visit): array
    {
        $submissions = FieldFormSubmission::query()
            ->where('field_visit_id', $visit->id)
            ->with('template:id,name')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (FieldFormSubmission $row) => [
                'id' => $row->id,
                'template_name' => $row->template?->name,
                'context' => $row->context,
                'answers' => $row->answers,
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $pendings = FieldPending::query()
            ->where('field_visit_id', $visit->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'title', 'description', 'status', 'due_at', 'resolved_at'])
            ->map(fn (FieldPending $row) => [
                'id' => $row->id,
                'title' => $row->title,
                'description' => $row->description,
                'status' => $row->status,
                'due_at' => $row->due_at?->toIso8601String(),
                'resolved_at' => $row->resolved_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $attachments = FieldVisitAttachment::query()
            ->where('field_visit_id', $visit->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'caption', 'mime', 'created_at'])
            ->map(fn (FieldVisitAttachment $row) => [
                'id' => $row->id,
                'caption' => $row->caption,
                'mime' => $row->mime,
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $comments = Comment::query()
            ->where('commentable_type', FieldVisit::class)
            ->where('commentable_id', $visit->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'body', 'user_name', 'created_at'])
            ->map(fn (Comment $row) => [
                'id' => $row->id,
                'body' => $row->body,
                'user_name' => $row->user_name,
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        $expenses = FieldExpense::query()
            ->where('field_visit_id', $visit->id)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get(['id', 'amount', 'description', 'status', 'receipt_image', 'created_at'])
            ->map(fn (FieldExpense $row) => [
                'id' => $row->id,
                'amount' => (float) $row->amount,
                'description' => $row->description,
                'status' => $row->status,
                'has_receipt' => filled($row->receipt_image),
                'created_at' => $row->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();

        return [
            'form_submissions' => $submissions,
            'pendings' => $pendings,
            'attachments' => $attachments,
            'comments' => $comments,
            'expenses' => $expenses,
        ];
    }

    public function pendingsIndex(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.pendings.view');

        $query = FieldPending::query()
            ->with(['visit:id,sequence,commercial_document_id', 'serviceOrder:id,number'])
            ->orderByDesc('created_at')
            ->limit(100);

        if ($this->isTechnicianApp($request) || $request->boolean('mine')) {
            $technician = $technicians->forUser($request->user());
            if ($technician === null) {
                $query->whereRaw('0 = 1');
            } else {
                $query->whereHas('visit', fn ($q) => $q->where('responsible_technician_id', $technician->id));
            }
        }

        if ($request->filled('field_visit_id')) {
            $query->where('field_visit_id', $request->input('field_visit_id'));
        }

        $items = $query->get()->map(fn (FieldPending $row) => [
            'id' => $row->id,
            'title' => $row->title,
            'description' => $row->description,
            'status' => $row->status,
            'due_at' => $row->due_at?->toIso8601String(),
            'resolved_at' => $row->resolved_at?->toIso8601String(),
            'field_visit_id' => $row->field_visit_id,
            'service_order_number' => $row->serviceOrder?->number,
            'visit_sequence' => $row->visit?->sequence,
        ])->values();

        return response()->json(['data' => $items]);
    }

    public function pendingsStore(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.pendings.create');

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'title' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'due_at' => ['nullable', 'date'],
        ]);

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $this->assertTechnicianCanAccessVisit($request, $technicians, $visit);

        $pending = FieldPending::query()->create([
            'commercial_document_id' => $visit->commercial_document_id,
            'field_visit_id' => $visit->id,
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'status' => 'open',
            'due_at' => $data['due_at'] ?? null,
        ]);

        return response()->json(['data' => $pending], 201);
    }

    public function expensesIndex(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.expenses.view');

        $query = FieldExpense::query()
            ->with(['visit:id,sequence,commercial_document_id', 'visit.serviceOrder:id,number'])
            ->orderByDesc('created_at')
            ->limit(100);

        if ($this->isTechnicianApp($request) || $request->boolean('mine')) {
            $technician = $technicians->forUser($request->user());
            if ($technician === null) {
                $query->whereRaw('0 = 1');
            } else {
                $query->where('field_technician_id', $technician->id);
            }
        }

        $items = $query->get()->map(fn (FieldExpense $row) => [
            'id' => $row->id,
            'amount' => (float) $row->amount,
            'description' => $row->description,
            'status' => $row->status,
            'field_visit_id' => $row->field_visit_id,
            'service_order_number' => $row->visit?->serviceOrder?->number,
            'visit_sequence' => $row->visit?->sequence,
            'created_at' => $row->created_at?->toIso8601String(),
            'has_receipt' => filled($row->receipt_image),
        ])->values();

        return response()->json(['data' => $items]);
    }

    public function expensesStore(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldExpenseService $expenses,
    ): JsonResponse {
        $this->authorize('field.expenses.create');

        $data = $request->validate([
            'field_visit_id' => ['required', 'uuid', Rule::exists('field_visits', 'id')],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'description' => ['nullable', 'string', 'max:500'],
            'receipt_image' => ['nullable', 'string', 'max:500000'],
        ]);

        $visit = FieldVisit::query()->findOrFail($data['field_visit_id']);
        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            throw ValidationException::withMessages([
                'field_visit_id' => ['Colaborador de campo não vinculado ao usuário.'],
            ]);
        }
        $this->assertTechnicianCanAccessVisit($request, $technicians, $visit);

        $amount = (float) $data['amount'];
        $expense = $expenses->create([
            'field_visit_id' => $visit->id,
            'field_technician_id' => $technician->id,
            'amount' => $amount,
            'description' => $data['description'] ?? null,
            'receipt_image' => $data['receipt_image'] ?? null,
            'status' => 'submitted',
        ], [[
            'commercial_document_id' => $visit->commercial_document_id,
            'field_visit_id' => $visit->id,
            'amount' => $amount,
            'share_percent' => 100,
        ]]);

        return response()->json(['data' => ['id' => $expense->id]], 201);
    }

    public function productivity(Request $request, FieldTechnicianResolver $technicians): JsonResponse
    {
        $this->authorize('field.visits.view');

        $technician = $technicians->forUser($request->user());
        if ($technician === null) {
            return response()->json([
                'completed_30d' => 0,
                'impeded_30d' => 0,
                'scheduled_open' => 0,
            ]);
        }

        $since = now()->subDays(30);

        $completed = FieldVisit::query()
            ->whereNull('archived_at')
            ->where('responsible_technician_id', $technician->id)
            ->where('status', FieldVisitStatus::Completed->value)
            ->where('updated_at', '>=', $since)
            ->count();

        $impeded = FieldVisit::query()
            ->whereNull('archived_at')
            ->where('responsible_technician_id', $technician->id)
            ->where('status', FieldVisitStatus::Impeded->value)
            ->where('updated_at', '>=', $since)
            ->count();

        $scheduledOpen = FieldVisit::query()
            ->whereNull('archived_at')
            ->where('responsible_technician_id', $technician->id)
            ->whereIn('status', [
                FieldVisitStatus::Scheduled->value,
                FieldVisitStatus::EnRoute->value,
                FieldVisitStatus::InProgress->value,
                FieldVisitStatus::Paused->value,
            ])
            ->count();

        $transitions = FieldVisitStatusEvent::query()
            ->where('field_technician_id', $technician->id)
            ->where('created_at', '>=', $since)
            ->count();

        $onSiteSeconds = $this->sumOnSiteSeconds($technician->id, $since);

        return response()->json([
            'completed_30d' => $completed,
            'impeded_30d' => $impeded,
            'scheduled_open' => $scheduledOpen,
            'status_events_30d' => $transitions,
            'on_site_seconds_30d' => $onSiteSeconds,
            'on_site_hours_30d' => round($onSiteSeconds / 3600, 1),
            'period_days' => 30,
        ]);
    }

    private function sumOnSiteSeconds(string $technicianId, Carbon $since): int
    {
        $entries = FieldVisitStatusEvent::query()
            ->where('field_technician_id', $technicianId)
            ->where('to_status', FieldVisitStatus::InProgress->value)
            ->where('created_at', '>=', $since)
            ->orderBy('created_at')
            ->get(['id', 'field_visit_id', 'created_at']);

        if ($entries->isEmpty()) {
            return 0;
        }

        $visitIds = $entries->pluck('field_visit_id')->unique()->all();
        /** @var Collection<string, Collection<int, FieldVisitStatusEvent>> $eventsByVisit */
        $eventsByVisit = FieldVisitStatusEvent::query()
            ->whereIn('field_visit_id', $visitIds)
            ->orderBy('created_at')
            ->get(['id', 'field_visit_id', 'created_at'])
            ->groupBy('field_visit_id');

        $total = 0;
        foreach ($entries as $entry) {
            if ($entry->created_at === null) {
                continue;
            }
            $chain = $eventsByVisit->get($entry->field_visit_id);
            if ($chain === null) {
                continue;
            }
            $index = $chain->search(fn (FieldVisitStatusEvent $row) => $row->id === $entry->id);
            if ($index === false) {
                continue;
            }
            $next = $chain->get($index + 1);
            $end = $next?->created_at ?? now();
            $total += $entry->created_at->diffInSeconds(Carbon::parse($end));
        }

        return $total;
    }

    private function assertTechnicianCanAccessVisit(
        Request $request,
        FieldTechnicianResolver $technicians,
        FieldVisit $visit,
    ): void {
        if (! $this->isTechnicianApp($request)) {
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
