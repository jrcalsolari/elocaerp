<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Http\Controllers\Controller;
use App\Models\UserNotification;
use App\Support\Authorization\TenantMemberAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class FieldMobileNotificationApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorize('field.visits.view');

        $member = TenantMemberAuthorizer::ensureMember($request->user());

        $base = UserNotification::query()->where('tenant_member_id', $member->id);

        $items = (clone $base)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get()
            ->map(fn (UserNotification $row) => [
                'id' => $row->id,
                'event_key' => $row->event_key,
                'title' => $row->title,
                'body' => $row->body,
                'url' => $row->url,
                'created_at' => $row->created_at?->toIso8601String(),
                'unread' => $row->read_at === null,
            ]);

        return response()->json([
            'data' => $items,
            'meta' => [
                'unread_count' => (clone $base)->whereNull('read_at')->count(),
            ],
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $this->authorize('field.visits.view');

        $member = TenantMemberAuthorizer::ensureMember($request->user());

        UserNotification::query()
            ->where('tenant_member_id', $member->id)
            ->whereNull('read_at')
            ->update(['read_at' => now()]);

        return response()->json(['ok' => true]);
    }

    public function markOneRead(Request $request, UserNotification $userNotification): JsonResponse
    {
        $this->authorize('field.visits.view');

        $member = TenantMemberAuthorizer::ensureMember($request->user());

        abort_unless($userNotification->tenant_member_id === $member->id, 404);

        if ($userNotification->read_at === null) {
            $userNotification->update(['read_at' => now()]);
        }

        return response()->json(['ok' => true]);
    }
}
