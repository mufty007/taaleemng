<?php

namespace App\Models;

use App\Enums\Plan;
use App\Enums\SchoolInvoiceStatus;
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
 * @property Carbon|null $paid_at
 * @property list<array{type: string, module: ?string, description: string, quantity: int, unit_price: int, amount: int, months: ?int}>|null $lines
 */
#[Fillable([
    'school_id', 'number', 'period', 'billing_model', 'plan', 'billing_cycle', 'students', 'unit_price', 'amount', 'lines', 'status', 'issued_on', 'due_on',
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
        return $this->lines ?? [[
            'type' => 'plan',
            'module' => null,
            'description' => 'Ta’aleem '.($this->plan ?? $this->school->plan)->label().' plan · '.$this->period,
            'quantity' => $this->students,
            'unit_price' => $this->unit_price,
            'amount' => $this->amount,
            'months' => null,
        ]];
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
