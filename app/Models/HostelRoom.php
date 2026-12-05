<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A room in a hostel and how many beds it has.
 */
#[Fillable(['hostel_id', 'name', 'beds', 'notes'])]
class HostelRoom extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['beds' => 'integer'];
    }

    /**
     * @return BelongsTo<Hostel, $this>
     */
    public function hostel(): BelongsTo
    {
        return $this->belongsTo(Hostel::class);
    }

    /**
     * Who sleeps here now.
     *
     * @return HasMany<HostelAllocation, $this>
     */
    public function occupants(): HasMany
    {
        return $this->hasMany(HostelAllocation::class)->whereNull('vacated_on');
    }
}
