<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A school bus route: the vehicle and driver, pick-up and drop-off times, its stops in
 * order, and the fee per term (in kobo).
 *
 * @property list<string>|null $stops
 */
#[Fillable(['name', 'vehicle', 'capacity', 'driver_name', 'driver_phone', 'morning_time', 'afternoon_time', 'fee', 'stops', 'notes'])]
class TransportRoute extends Model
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
        return ['fee' => 'integer', 'capacity' => 'integer', 'stops' => 'array'];
    }

    /**
     * Riders this session who still use the bus.
     *
     * @return HasMany<TransportRider, $this>
     */
    public function riders(): HasMany
    {
        return $this->hasMany(TransportRider::class)->whereNull('ended_on');
    }

    public function times(): string
    {
        $format = fn (?string $time): ?string => $time ? date('g:ia', (int) strtotime($time)) : null;

        return collect([$format($this->morning_time) ? 'pick-up '.$format($this->morning_time) : null, $format($this->afternoon_time) ? 'drop-off '.$format($this->afternoon_time) : null])->filter()->join(' · ');
    }
}
