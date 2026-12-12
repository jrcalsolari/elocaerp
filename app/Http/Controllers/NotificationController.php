<?php

namespace App\Http\Controllers;

use App\Models\TenantMember;
use App\Models\UserNotification;
use App\Services\Notifications\UserNotificationInbox;
use App\Support\Authorization\TenantMemberAuthorizer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class NotificationController extends Controller
{
    public function __construct(private UserNotificationInbox $inbox) {}

    public function index(Request $request): Response
    {
        $member = $this->memberFor($request);
        $status = $this->status($request);

        return Inertia::render('Notifications/Index', [
            'notifications' => $this->inbox->paginate($member, $status),
            'filters' => ['status' => $status],
            'counts' => $this->inbox->counts($member),
        ]);
    }

    public function feed(Request $request): JsonResponse
    {
        $member = $this->memberFor($request);

        return response()->json($this->inbox->unreadFeed($member));
    }

    public function markRead(Request $request): JsonResponse|Response
    {
        $member = $this->memberFor($request);
        $this->inbox->markAllRead($member);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return $this->index($request);
    }

    public function markOneRead(Request $request, string $userNotification): JsonResponse|Response
    {
        $member = $this->memberFor($request);
        $notification = $this->findOwned($member, $userNotification);
        $this->inbox->markRead($member, $notification);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return $this->index($request);
    }

    public function markOneUnread(Request $request, string $userNotification): JsonResponse|Response
    {
        $member = $this->memberFor($request);
        $notification = $this->findOwned($member, $userNotification);
        $this->inbox->markUnread($member, $notification);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true]);
        }

        return $this->index($request);
    }

    private function status(Request $request): string
    {
        $status = $request->string('status')->toString();

        return in_array($status, ['unread', 'read'], true) ? $status : 'all';
    }

    private function findOwned(TenantMember $member, string $id): UserNotification
    {
        $notification = UserNotification::query()
            ->where('tenant_member_id', $member->id)
            ->whereKey($id)
            ->first();

        abort_if($notification === null, 404);

        return $notification;
    }

    private function memberFor(Request $request): TenantMember
    {
        abort_unless($request->user() !== null, 403);
        abort_unless(tenancy()->initialized, 404);

        $member = TenantMemberAuthorizer::ensureMember($request->user());

        abort_unless($member->is_active, 404);

        return $member;
    }
}
