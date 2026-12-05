<?php

namespace App\Models;

use App\Enums\ConcessionKind;
use App\Support\Money;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * A standing discount or scholarship for one student: a percentage, or a fixed amount
 * (kobo) each term, off the whole invoice or one fee item. It is taken off every invoice
 * issued to the student until it ends (ends_on, or ended by hand).
 *
 * @property ConcessionKind $kind
 * @property Carbon|null $ends_on
 * @property Carbon|null $ended_at
 */
#[Fillable(['student_id', 'kind', 'name', 'sponsor', 'percent', 'amount', 'fee_item_id', 'ends_on', 'note', 'granted_by', 'ended_at', 'ended_by'])]
class FeeConcession extends Model
{
    use BelongsToSchool, HasUlids;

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
            'kind' => ConcessionKind::class,
            'percent' => 'integer',
            'amount' => 'integer',
            'ends_on' => 'date',
            'ended_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<FeeItem, $this>
     */
    public function feeItem(): BelongsTo
    {
        return $this->belongsTo(FeeItem::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function granter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    /**
     * @return HasMany<InvoiceLine, $this>
     */
    public function invoiceLines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /**
     * Still applies to invoices for a term starting on this date (today if none).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function activeOn(Builder $query, ?Carbon $date = null): void
    {
        $query->whereNull('ended_at')
            ->where(fn (Builder $query) => $query->whereNull('ends_on')->orWhereDate('ends_on', '>=', ($date ?? today())->toDateString()));
    }

    public function isActive(): bool
    {
        return $this->ended_at === null && ($this->ends_on === null || ! $this->ends_on->isPast() || $this->ends_on->isToday());
    }

    /**
     * "50% of Tuition", "₦20,000 off each term".
     */
    public function value(): string
    {
        $what = $this->feeItem?->name;

        return $this->percent !== null
            ? $this->percent.'% of '.($what ?? 'the fees')
            : Money::format((int) $this->amount).' off '.($what ?? 'each term’s fees');
    }

    /**
     * What the line on the invoice says: "Sibling discount (10% of Tuition)".
     */
    public function lineDescription(): string
    {
        return mb_substr($this->name.' ('.$this->value().')', 0, 120);
    }

    /**
     * How much comes off an invoice with these lines (kobo, positive), never more than $limit.
     *
     * @param  Collection<int, InvoiceLine>  $lines
     */
    public function discountOn(Collection $lines, int $limit): int
    {
        $charges = $lines->filter(fn (InvoiceLine $line) => $line->amount > 0 && ($this->fee_item_id === null || $line->fee_item_id === $this->fee_item_id));
        $base = (int) $charges->sum('amount');

        if ($base <= 0 || $limit <= 0) {
            return 0;
        }

        $discount = $this->percent !== null ? (int) round($base * $this->percent / 100) : min((int) $this->amount, $base);

        return max(0, min($discount, $limit));
    }
}
