<?php

namespace App\Support\Partner;

use Illuminate\Validation\ValidationException;

final class PrimaryCollection
{
    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function assertSinglePrimary(array $items, string $attribute, string $message): void
    {
        $count = 0;

        foreach ($items as $item) {
            if (! empty($item['is_primary'])) {
                $count++;
            }
        }

        if ($count > 1) {
            throw ValidationException::withMessages([$attribute => $message]);
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public static function assertPrimaryBeforeSecondary(
        array $items,
        callable $isFilled,
        string $attribute,
        string $message,
    ): void {
        $filled = array_values(array_filter($items, $isFilled));

        if (count($filled) <= 1) {
            return;
        }

        $primaryCount = 0;

        foreach ($filled as $item) {
            if (! empty($item['is_primary'])) {
                $primaryCount++;
            }
        }

        if ($primaryCount === 0) {
            throw ValidationException::withMessages([$attribute => $message]);
        }
    }

    /**
     * Se houver exatamente um item preenchido e nenhum principal, promove esse item.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  callable(array<string, mixed>): bool  $isFilled
     * @return array<int, array<string, mixed>>
     */
    public static function promoteSoleFilledPrimary(array $items, callable $isFilled): array
    {
        $filledIndexes = [];
        $primaryCount = 0;

        foreach ($items as $index => $item) {
            if (! $isFilled($item)) {
                continue;
            }

            $filledIndexes[] = $index;

            if (! empty($item['is_primary'])) {
                $primaryCount++;
            }
        }

        if (count($filledIndexes) === 1 && $primaryCount === 0) {
            $items[$filledIndexes[0]]['is_primary'] = true;
        }

        return $items;
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public static function normalizeSinglePrimary(array $items): array
    {
        $found = false;

        foreach ($items as $index => $item) {
            if (! empty($item['is_primary'])) {
                if ($found) {
                    $items[$index]['is_primary'] = false;
                } else {
                    $found = true;
                }
            }
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function isFilledAddress(array $item): bool
    {
        return ! empty($item['street'])
            || ! empty($item['city'])
            || ! empty($item['zip_code']);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function isFilledContact(array $item): bool
    {
        return ! empty($item['name']);
    }

    /**
     * @param  array<string, mixed>  $item
     */
    public static function isFilledBankAccount(array $item): bool
    {
        return ! empty($item['bank_code'])
            || ! empty($item['account_number'])
            || ! empty($item['pix_key']);
    }
}
