<?php

use App\Models\AiConversation;
use App\Models\ConstrutorPage;
use App\Models\ImportRun;
use App\Support\Broadcast\TenantBroadcastAuthorization;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, string $id) {
    return TenantBroadcastAuthorization::sameUser($user, $id);
});

Broadcast::channel('tenant.{tenantId}.user.{userId}', function ($user, string $tenantId, string $userId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId)
        && TenantBroadcastAuthorization::sameUser($user, $userId);
});

Broadcast::channel('tenant.{tenantId}.cockpit', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.notifications.{userId}', function ($user, string $tenantId, string $userId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId)
        && TenantBroadcastAuthorization::sameUser($user, $userId);
});

Broadcast::channel('tenant.{tenantId}.ai.{conversationId}', function ($user, string $tenantId, string $conversationId) {
    if (! TenantBroadcastAuthorization::tenantMember($user, $tenantId)) {
        return false;
    }

    return AiConversation::query()
        ->where('uuid', $conversationId)
        ->where('user_id', $user->id)
        ->exists();
});

Broadcast::channel('tenant.{tenantId}.tickets', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'tickets.view');
});

Broadcast::channel('tenant.{tenantId}.tickets.{ticketId}', function ($user, string $tenantId, string $ticketId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'tickets.view');
});

Broadcast::channel('tenant.{tenantId}.availability', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.pdv', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'pdv.open');
});

Broadcast::channel('tenant.{tenantId}.pdv.{sessionId}', function ($user, string $tenantId, string $sessionId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'pdv.open');
});

Broadcast::channel('tenant.{tenantId}.fiscal', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'fiscal.documents.view');
});

Broadcast::channel('tenant.{tenantId}.fiscal.ncms', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'fiscal.ncms.view');
});

Broadcast::channel('tenant.{tenantId}.platform', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId)
        && $user->isMaster();
});

Broadcast::channel('tenant.{tenantId}.field.dispatch', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'field.dispatch.view');
});

Broadcast::channel('tenant.{tenantId}.lists', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId);
});

Broadcast::channel('tenant.{tenantId}.imports.{runId}', function ($user, string $tenantId, string $runId) {
    return TenantBroadcastAuthorization::tenantMember($user, $tenantId)
        && ImportRun::query()->whereKey($runId)->where('user_id', $user->id)->exists();
});

Broadcast::channel('tenant.{tenantId}.activation.{projectId}', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'platform.activation.view');
});

Broadcast::channel('tenant.{tenantId}.construtor.{pageId}', function ($user, string $tenantId, string $pageId) {
    if (! TenantBroadcastAuthorization::tenantMember($user, $tenantId)) {
        return false;
    }

    return ConstrutorPage::query()
        ->whereKey($pageId)
        ->where(function ($query) use ($user) {
            $query->where('created_by', $user->id)
                ->orWhere('status', 'published');
        })
        ->exists();
});

Broadcast::channel('tenant.{tenantId}.inbound-webhooks', function ($user, string $tenantId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'platform.inbound_webhooks.view');
});

Broadcast::channel('tenant.{tenantId}.inbound-webhooks.{webhookId}', function ($user, string $tenantId, string $webhookId) {
    return TenantBroadcastAuthorization::tenantMemberWithPermission($user, $tenantId, 'platform.inbound_webhooks.view');
});
