<?php

declare(strict_types=1);

namespace App\Support\Automation;

use App\Enums\AgentAutonomy;

final class AgentObserveDelivery
{
    /**
     * @var list<string>
     */
    public const AUDIENCES = ['owner', 'team', 'commercial', 'fiscal'];

    /**
     * @var list<string>
     */
    public const CHANNELS = ['in_app', 'email'];

    /**
     * @return array<string, mixed>
     */
    public static function catalogDefault(): array
    {
        return [
            'enabled' => true,
            'audience' => 'team',
            'channels' => ['in_app', 'email'],
        ];
    }

    /**
     * @param  array<string, mixed>|null  $input
     * @return array<string, mixed>|null
     */
    public static function normalize(?array $input, AgentAutonomy $autonomy): ?array
    {
        if ($autonomy !== AgentAutonomy::Observe) {
            return null;
        }

        if ($input === null) {
            return null;
        }

        $enabled = (bool) ($input['enabled'] ?? false);
        if (! $enabled) {
            return [
                'enabled' => false,
                'audience' => self::sanitizeAudience((string) ($input['audience'] ?? 'team')),
                'channels' => self::sanitizeChannels(is_array($input['channels'] ?? null) ? $input['channels'] : []),
            ];
        }

        $channels = self::sanitizeChannels(is_array($input['channels'] ?? null) ? $input['channels'] : []);
        if ($channels === []) {
            $channels = ['in_app'];
        }

        return [
            'enabled' => true,
            'audience' => self::sanitizeAudience((string) ($input['audience'] ?? 'team')),
            'channels' => $channels,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $stored
     */
    public static function isDeliveryEnabled(?array $stored): bool
    {
        return is_array($stored)
            && ($stored['enabled'] ?? false) === true
            && self::sanitizeChannels(is_array($stored['channels'] ?? null) ? $stored['channels'] : []) !== [];
    }

    /**
     * @param  list<mixed>  $channels
     * @return list<string>
     */
    public static function sanitizeChannels(array $channels): array
    {
        $out = [];
        foreach ($channels as $channel) {
            $channel = (string) $channel;
            if (in_array($channel, self::CHANNELS, true) && ! in_array($channel, $out, true)) {
                $out[] = $channel;
            }
        }

        return $out;
    }

    public static function sanitizeAudience(string $audience): string
    {
        return in_array($audience, self::AUDIENCES, true) ? $audience : 'team';
    }

    public static function audienceLabel(string $audience): string
    {
        return match ($audience) {
            'owner' => 'Responsável do registro',
            'commercial' => 'Comercial',
            'fiscal' => 'Fiscal',
            default => 'Time da área',
        };
    }
}
