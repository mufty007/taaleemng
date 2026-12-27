<?php

namespace App\Models;

use App\Enums\Plan;
use App\Enums\SchoolInvoiceStatus;
use App\Support\Billing\InvoiceLines;
use App\Support\Money;
use App\Support\Platform\Modules;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Ta'aleem's invoice to a school for its subscription (a flat plan fee, or students × price).
 * Platform-level: kept by the platform, not inside the school's own books.
 * `plan` is set when the school chose the plan itself; paying switches the school to it.
 * `lines` itemise the plan fee and paid add-ons; invoices from before add-ons have none.
 *
 * @property Plan|null $plan
 * @property SchoolInvoiceStatus $status
 * @property Carbon $issued_on
 * @property Carbon $due_on
 * @property Carbon|null $renews_from
 * @property Carbon|null $paid_at
 * @property list<array{type: string, module: ?string, description: string, quantity: int, unit_price: int, amount: int, months: ?int}>|null $lines
 */
#[Fillable([
    'school_id', 'number', 'period', 'billing_model', 'plan', 'billing_cycle', 'students', 'unit_price', 'amount', 'lines', 'status', 'issued_on', 'due_on', 'renews_from',
    'paid_at', 'payment_method', 'payment_reference', 'paystack_reference', 'notes', 'created_by',
])]
class SchoolInvoice extends Model
{
    use HasUlids;

    /**
     * @return list<string>
     */
    public function uniqueIds(): array
    {
        return ['ulid'];
    }

    public function getRouteKeyName(): string
    {
        return 'ulid';
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'status' => SchoolInvoiceStatus::class,
            'students' => 'integer',
            'unit_price' => 'integer',
            'amount' => 'integer',
            'lines' => 'array',
            'issued_on' => 'date',
            'due_on' => 'date',
            'renews_from' => 'date',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /**
     * What the invoice is for, line by line: the plan fee and any add-ons.
     *
     * @return list<array{type: string, module: ?string, description: string, quantity: int, unit_price: int, amount: int, months: ?int}>
     */
    public function items(): array
    {
        return InvoiceLines::listedFor($this);
    }

    /**
     * Dashboard copy for an overdue invoice: the total, and each plan or add-on line.
     */
    public function overdueCopy(): string
    {
        $due = $this->due_on->format('j M Y');
        $items = collect($this->items());
        $addons = $items->where('type', 'addon');

        if ($addons->isEmpty()) {
            return Money::format($this->amount).' for '.$this->period.', due '.$due.'. Pay to keep the school’s access.';
        }

        $bits = $items->map(function (array $line): string {
            $label = $line['type'] === 'plan'
                ? (($this->plan ?? $this->school->plan)?->label() ?? 'Plan').' plan'
                : (Modules::ALL[$line['module'] ?? '']['label'] ?? 'Add-on');

            return Money::format((int) $line['amount']).' '.$label;
        })->join(', ');

        return Money::format($this->amount).' for '.$this->period.': '.$bits.'. Due '.$due.'. Pay to keep the school’s access.';
    }

    /**
     * Whether paying this invoice pays for the plan (and not only for add-ons).
     */
    public function coversPlan(): bool
    {
        return $this->lines === null || collect($this->lines)->contains('type', 'plan');
    }

    /**
     * @return list<array{type: string, module: ?string, description: string, quantity: int, unit_price: int, amount: int, months: ?int}>
     */
    public function addonLines(): array
    {
        return array_values(array_filter($this->lines ?? [], fn (array $line): bool => $line['type'] === 'addon'));
    }

    public function isOverdue(): bool
    {
        return $this->status === SchoolInvoiceStatus::Sent && $this->due_on->isPast() && ! $this->due_on->isToday();
    }
}
