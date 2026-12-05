<?php

namespace App\Models;

use App\Support\Billing\AddonCatalog;
use App\Support\Platform\Modules;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A paid add-on a school has (hostels, the school bus…): paid up to a date, or given free by
 * Ta'aleem. `renews` puts it on the school's next plan invoice. Platform-level: not scoped
 * by school.
 *
 * @property Carbon|null $active_until
 * @property bool $complimentary
 * @property bool $renews
 * @property int|null $monthly_price
 */
#[Fillable(['school_id', 'module', 'active_until', 'complimentary', 'monthly_price', 'renews', 'notes'])]
class SchoolAddon extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'active_until' => 'date',
            'complimentary' => 'boolean',
            'monthly_price' => 'integer',
            'renews' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<School, $this>
     */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    public function isActive(): bool
    {
        return $this->complimentary || ($this->active_until !== null && ! $this->active_until->isBefore(today()));
    }

    public function label(): string
    {
        return Modules::ALL[$this->module]['label'] ?? $this->module;
    }

    /**
     * Price per month in kobo: the school's own price, else the catalogue's.
     */
    public function monthlyPrice(): ?int
    {
        return $this->monthly_price ?? AddonCatalog::monthlyPrice($this->module);
    }

    /**
     * Pay for more months: from the day it runs out, or from today if it already has.
     */
    public function extendBy(int $months): void
    {
        $from = $this->active_until !== null && ! $this->active_until->isBefore(today()) ? $this->active_until->copy() : today();

        $this->forceFill(['active_until' => $from->addMonthsNoOverflow($months)])->save();
    }

    /**
     * How it stands, in a few words, with a badge tone.
     *
     * @return array{0: string, 1: string}
     */
    public function standing(): array
    {
        return match (true) {
            $this->complimentary => ['Free from Ta’aleem', 'sky'],
            $this->isActive() && $this->active_until->diffInDays(today(), true) <= 14 => ['Ends '.$this->active_until->format('j M Y'), 'gold'],
            $this->isActive() => ['Paid up to '.$this->active_until->format('j M Y'), 'naija'],
            $this->active_until !== null => ['Ended '.$this->active_until->format('j M Y'), 'danger'],
            default => ['Not paid yet', 'neutral'],
        };
    }
}
