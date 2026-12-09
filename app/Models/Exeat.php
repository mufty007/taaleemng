<?php

namespace App\Models;

use App\Enums\ExeatStatus;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Permission for a student to leave school for a while (mostly boarders): who collects
 * them, when they go and when they must be back. The gate pass is printed from it.
 *
 * @property ExeatStatus $status
 * @property Carbon|null $leaves_at
 * @property Carbon|null $returns_by
 * @property Carbon|null $departed_at
 * @property Carbon|null $returned_at
 * @property Carbon|null $cancelled_at
 */
#[Fillable([
    'student_id', 'reason', 'destination', 'collected_by', 'collector_phone', 'collector_relationship',
    'leaves_at', 'returns_by', 'status', 'approved_by', 'departed_at', 'returned_at', 'cancelled_at', 'note',
])]
class Exeat extends Model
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
            'status' => ExeatStatus::class,
            'leaves_at' => 'datetime',
            'returns_by' => 'datetime',
            'departed_at' => 'datetime',
            'returned_at' => 'datetime',
            'cancelled_at' => 'datetime',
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
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /**
     * Out of school and past the time they were due back.
     */
    public function isOverdue(): bool
    {
        return $this->status === ExeatStatus::Out && $this->returns_by !== null && $this->returns_by->isPast();
    }

    /**
     * The short code the gate checks against the pass.
     */
    public function passCode(): string
    {
        return strtoupper(substr($this->ulid, -6));
    }
}
