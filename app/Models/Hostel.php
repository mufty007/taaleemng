<?php

namespace App\Models;

use App\Enums\HostelGender;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A boarding house, e.g. "Aminu Kano House (Boys)".
 *
 * @property HostelGender $gender
 */
#[Fillable(['name', 'gender', 'warden_id', 'fee', 'notes'])]
class Hostel extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['gender' => HostelGender::class, 'fee' => 'integer'];
    }

    /**
     * @return HasMany<HostelRoom, $this>
     */
    public function rooms(): HasMany
    {
        return $this->hasMany(HostelRoom::class)->orderByRaw('length(name)')->orderBy('name');
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function warden(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'warden_id');
    }
}
