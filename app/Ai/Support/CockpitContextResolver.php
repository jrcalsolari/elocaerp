<?php

namespace App\Ai\Support;

use App\Models\User;
use App\Services\Organization\TenantSettingService;
use Carbon\Carbon;
use Illuminate\Support\Str;

class CockpitContextResolver
{
    public const CONTEXT_KEY = 'cockpit.voice';

    public function agentName(): string
    {
        $name = trim((string) config('ai_assistant.cockpit.agent_name', 'Gia'));

        return $name !== '' ? $name : 'Gia';
    }

    public function timezone(): string
    {
        if (tenancy()->initialized) {
            return app(TenantSettingService::class)->timezone();
        }

        return config('app.timezone', TenantSettingService::DEFAULT_TIMEZONE);
    }

    public function now(): Carbon
    {
        return now()->timezone($this->timezone());
    }

    public function firstName(User $user): string
    {
        $name = trim((string) $user->name);

        if ($name === '') {
            return 'usuário';
        }

        return Str::before($name, ' ') ?: $name;
    }

    public function greeting(Carbon $moment): string
    {
        $hour = (int) $moment->format('G');

        return match (true) {
            $hour >= 5 && $hour < 12 => 'Bom dia',
            $hour >= 12 && $hour < 18 => 'Boa tarde',
            default => 'Boa noite',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function resolve(User $user): array
    {
        $moment = $this->now();
        $tenant = tenancy()->initialized ? tenant() : null;

        return [
            'now' => $moment->toIso8601String(),
            'date' => $moment->toDateString(),
            'time' => $moment->format('H:i'),
            'weekday' => $moment->locale('pt_BR')->isoFormat('dddd'),
            'timezone' => $this->timezone(),
            'greeting' => $this->greeting($moment),
            'agent' => [
                'name' => $this->agentName(),
            ],
            'user' => [
                'id' => $user->id,
                'full_name' => $user->name,
                'first_name' => $this->firstName($user),
                'email' => $user->email,
                'is_master' => $user->isMaster(),
                'roles' => $user->getRoleNames()->values()->all(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
            ],
            'tenant' => $tenant ? [
                'id' => $tenant->getKey(),
                'name' => $tenant->name ?? $tenant->getKey(),
                'slug' => $tenant->getKey(),
            ] : null,
        ];
    }

    public function buildWelcomeMessage(User $user): string
    {
        $context = $this->resolve($user);
        $greeting = $context['greeting'];
        $firstName = $context['user']['first_name'];

        return "{$greeting} {$firstName}, o que você precisa hoje?";
    }
}
