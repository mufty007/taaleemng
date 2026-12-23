<?php

namespace App\Support\Billing;

use App\Enums\BillingModel;
use App\Enums\Plan;
use App\Models\School;
use App\Models\SchoolAddon;
use App\Models\SchoolInvoice;
use App\Support\Platform\Modules;

/**
 * Line items for Ta'aleem invoices to schools: the plan fee, and paid add-ons for a number
 * of months. A plan invoice also carries the add-ons the school keeps renewing, for the
 * same stretch of time the plan payment covers.
 *
 * @phpstan-type Line array{type: string, module: ?string, description: string, quantity: int, unit_price: int, amount: int, months: ?int}
 */
final class InvoiceLines
{
    /**
     * Months a plan payment covers: a term is four months, a year twelve.
     */
    public static function monthsFor(string $cycle): int
    {
        return $cycle === 'annual' ? 12 : 4;
    }

    /**
     * @return Line
     */
    public static function plan(Plan $plan, BillingModel $model, int $students, int $amount, string $period): array
    {
        $perStudent = $model === BillingModel::PerStudent;

        return [
            'type' => 'plan',
            'module' => null,
            'description' => 'Ta’aleem '.$plan->label().' plan · '.$period,
            'quantity' => $perStudent ? $students : 1,
            'unit_price' => $perStudent ? intdiv($amount, max(1, $students)) : $amount,
            'amount' => $amount,
            'months' => null,
        ];
    }

    /**
     * @return Line
     */
    public static function addon(string $module, int $months, int $monthlyPrice): array
    {
        return [
            'type' => 'addon',
            'module' => $module,
            'description' => (Modules::ALL[$module]['label'] ?? $module).' add-on · '.$months.' '.str('month')->plural($months),
            'quantity' => $months,
            'unit_price' => $monthlyPrice,
            'amount' => $monthlyPrice * $months,
            'months' => $months,
        ];
    }

    /**
     * Add-on lines for modules the school chose, at its own price or the catalogue's.
     * Modules without a price are left out.
     *
     * @param  list<string>  $modules
     * @return list<Line>
     */
    public static function addons(School $school, array $modules, int $months): array
    {
        $lines = [];

        foreach ($modules as $module) {
            $price = $school->addonFor($module)?->monthlyPrice() ?? AddonCatalog::monthlyPrice($module);

            if (AddonCatalog::isAddon($module) && $price) {
                $lines[] = self::addon($module, $months, $price);
            }
        }

        return $lines;
    }

    /**
     * The add-ons that go on the school's next plan invoice: still add-ons, set to renew,
     * and not given free.
     *
     * @return list<string>
     */
    public static function renewing(School $school): array
    {
        return $school->loadMissing('addons')->addons
            ->filter(fn (SchoolAddon $addon): bool => $addon->renews && ! $addon->complimentary && AddonCatalog::isAddon($addon->module))
            ->pluck('module')
            ->values()
            ->all();
    }

    /**
     * @param  list<Line>  $lines
     */
    public static function total(array $lines): int
    {
        return (int) array_sum(array_column($lines, 'amount'));
    }

    /**
     * Line items for an invoice. Older plan invoices stored only the total; if that
     * total is the plan fee plus the school's renewing add-ons, those lines are rebuilt.
     *
     * @return list<Line>
     */
    public static function listedFor(SchoolInvoice $invoice): array
    {
        if (is_array($invoice->lines) && $invoice->lines !== []) {
            return $invoice->lines;
        }

        $invoice->loadMissing(['school.addons']);
        $school = $invoice->school;
        $plan = $invoice->plan ?? $school->plan;
        $model = BillingModel::tryFrom((string) ($invoice->billing_model ?: '')) ?? $school->billing_model ?? BillingModel::Flat;
        $cycle = $invoice->billing_cycle ?: ($school->billing_cycle ?: 'termly');
        $students = (int) $invoice->students;
        $planAmount = $invoice->coversPlan()
            ? PlanCatalog::invoiceAmount($plan, $model, $cycle, $students, $school->price_per_student)
            : null;
        $addonLines = $invoice->coversPlan() ? self::addons($school, self::renewing($school), self::monthsFor($cycle)) : [];

        if ($planAmount !== null && $addonLines !== [] && $planAmount + self::total($addonLines) === (int) $invoice->amount) {
            return [self::plan($plan, $model, $students, $planAmount, $invoice->period), ...$addonLines];
        }

        if ($planAmount !== null && $planAmount === (int) $invoice->amount) {
            return [self::plan($plan, $model, $students, $planAmount, $invoice->period)];
        }

        return [[
            'type' => $invoice->coversPlan() ? 'plan' : 'addon',
            'module' => null,
            'description' => $invoice->coversPlan()
                ? 'Ta’aleem '.$plan->label().' plan · '.$invoice->period
                : $invoice->period,
            'quantity' => $invoice->coversPlan() && $model === BillingModel::PerStudent ? $students : 1,
            'unit_price' => (int) $invoice->unit_price,
            'amount' => (int) $invoice->amount,
            'months' => null,
        ]];
    }
}
