<?php

namespace App\Support\Billing;

use App\Support\Money;
use App\Support\Platform\Modules;
use App\Support\Platform\PlatformSettings;

/**
 * Paid add-ons: modules a school pays for each month on top of its plan (by default
 * hostels, the school bus and the library). Super admins choose which modules are add-ons
 * and their monthly prices; saved values live in platform settings and replace
 * config('taaleem.addons'). Invoice amounts are fixed when an invoice is created.
 */
final class AddonCatalog
{
    public const SETTING_KEY = 'module_addons';

    /** How many months one payment can cover, as schools see it. */
    public const PERIODS = [1 => 'One month', 4 => 'One term (4 months)', 12 => 'One year (12 months)'];

    /**
     * The modules that are paid add-ons.
     *
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_values(array_filter(
            array_keys((array) config('taaleem.addons', [])),
            fn (string $key): bool => isset(Modules::ALL[$key]),
        ));
    }

    public static function isAddon(string $module): bool
    {
        return in_array($module, self::keys(), true);
    }

    /**
     * The listed price per month in kobo, or null when none is set.
     */
    public static function monthlyPrice(string $module): ?int
    {
        $naira = config("taaleem.addons.{$module}.monthly");

        if (! filled($naira)) {
            return null;
        }

        try {
            return Money::toKobo((string) $naira);
        } catch (\InvalidArgumentException) {
            return null;
        }
    }

    /**
     * One line telling a school what the add-on gives them.
     */
    public static function pitch(string $module): string
    {
        return (string) (config("taaleem.addons.{$module}.pitch") ?: (Modules::ALL[$module]['description'] ?? ''));
    }

    /**
     * Every add-on with its label, pitch and monthly price.
     *
     * @return array<string, array{key: string, label: string, icon: string, pitch: string, monthly: ?int}>
     */
    public static function all(): array
    {
        return collect(self::keys())->mapWithKeys(fn (string $key): array => [$key => [
            'key' => $key,
            'label' => Modules::ALL[$key]['label'],
            'icon' => Modules::ALL[$key]['icon'],
            'pitch' => self::pitch($key),
            'monthly' => self::monthlyPrice($key),
        ]])->all();
    }

    /**
     * Save which modules are add-ons and what they cost. Modules not marked paid become
     * part of every plan again. Open invoices keep their amounts.
     *
     * @param  array<string, array{paid?: mixed, monthly?: ?string, pitch?: ?string}>  $rows  module key => row
     */
    public static function save(array $rows): void
    {
        $catalog = [];

        foreach ($rows as $module => $row) {
            if (! isset(Modules::ALL[$module]) || ! filter_var($row['paid'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
                continue;
            }

            $catalog[$module] = [
                'monthly' => filled($row['monthly'] ?? null) ? Money::toNaira(Money::toKobo((string) $row['monthly'])) : null,
                'pitch' => trim((string) ($row['pitch'] ?? '')),
            ];
        }

        PlatformSettings::put([self::SETTING_KEY => json_encode($catalog === [] ? new \stdClass : $catalog, JSON_THROW_ON_ERROR)]);
        self::applySaved();
    }

    /**
     * Lay the saved catalogue over config (at boot, and after a save).
     */
    public static function applySaved(): void
    {
        $raw = PlatformSettings::get(self::SETTING_KEY);

        if (! filled($raw)) {
            return;
        }

        try {
            $catalog = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return;
        }

        if (is_array($catalog)) {
            config(['taaleem.addons' => $catalog]);
        }
    }
}
