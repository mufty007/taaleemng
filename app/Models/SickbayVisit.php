<?php

namespace App\Models;

use App\Enums\SickbayOutcome;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One visit to the school sickbay or clinic: what was wrong, what was given, and what happened next.
 *
 * @property SickbayOutcome $outcome
 * @property Carbon|null $visited_at
 * @property float|null $temperature
 */
#[Fillable([
    'student_id', 'visited_at', 'complaint', 'temperature', 'treatment', 'medication', 'outcome',
    'parent_notified', 'notes', 'attended_by',
])]
class SickbayVisit extends Model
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
            'outcome' => SickbayOutcome::class,
            'visited_at' => 'datetime',
            'temperature' => 'float',
            'parent_notified' => 'boolean',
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
     * @return BelongsTo<User, $this>
     */
    public function attendant(): BelongsTo
    {
        return $this->belongsTo(User::class, 'attended_by');
    }

    /**
     * 37.5°C and above counts as a fever.
     */
    public function hasFever(): bool
    {
        return $this->temperature !== null && $this->temperature >= 37.5;
    }
}
