<?php

declare(strict_types=1);

namespace App\Services\Notifications;

use App\Authorization\PermissionCatalog;
use App\Models\RoleNotificationSubscription;
use App\Models\TenantMember;
use App\Models\User;
use App\Models\UserNotificationMute;
use App\Support\Authorization\SystemRoles;
use App\Support\Authorization\TenantMemberAuthorizer;
use App\Support\Onboarding\CompanyModulePermissions;
use Illuminate\Support\Facades\DB;

class UserNotificationPreferenceService
{
    /**
     * @return list<array{key: string, label: string, description: string, muted: bool}>
     */
    public function preferencesForUser(User $user): array
    {
        if (! tenancy()->initialized) {
            return [];
        }

        $member = TenantMemberAuthorizer::ensureMember($user);

        if (! $member->roles()->exists()) {
            $user->assignRole($user->isMaster() ? SystemRoles::SUPER : SystemRoles::ADMIN);
            $member->load('roles');
        }

        $subscribedKeys = $this->subscribedEventKeys($member);
        $mutedKeys = UserNotificationMute::query()
            ->where('tenant_member_id', $member->id)
            ->pluck('event_key')
            ->all();

        $catalog = CompanyModulePermissions::visibleNotificationEvents(PermissionCatalog::userFacingNotificationEvents());

        return collect($subscribedKeys)
            ->filter(fn (string $key) => isset($catalog[$key]))
            ->map(function (string $key) use ($catalog, $mutedKeys) {
                $event = $catalog[$key];

                return [
                    'key' => $key,
                    'label' => $event['label'],
                    'description' => $event['description'],
                    'muted' => in_array($key, $mutedKeys, true),
                ];
            })
            ->sortBy('label')
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $mutedEventKeys
     */
    public function syncMutes(User $user, array $mutedEventKeys): void
    {
        if (! tenancy()->initialized) {
            return;
        }

        $member = TenantMemberAuthorizer::ensureMember($user);
        $allowed = $this->subscribedEventKeys($member);
        $mutedEventKeys = array_values(array_intersect($mutedEventKeys, $allowed));

        DB::transaction(function () use ($member, $mutedEventKeys) {
            UserNotificationMute::query()->where('tenant_member_id', $member->id)->delete();

            foreach ($mutedEventKeys as $eventKey) {
                UserNotificationMute::query()->create([
                    'tenant_member_id' => $member->id,
                    'event_key' => $eventKey,
                ]);
            }
        });
    }

    /**
     * @return list<string>
     */
    private function subscribedEventKeys(TenantMember $member): array
    {
        $member->loadMissing('roles');

        $roleIds = $member->roles->pluck('id')->all();

        if ($roleIds === []) {
            return [];
        }

        return RoleNotificationSubscription::query()
            ->whereIn('role_id', $roleIds)
            ->pluck('event_key')
            ->unique()
            ->values()
            ->all();
    }
}
