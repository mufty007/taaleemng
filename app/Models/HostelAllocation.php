<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A boarder's bed for a session. Vacating keeps the row as history.
 *
 * @property Carbon $allocated_on
 * @property Carbon|null $vacated_on
 */
#[Fillable(['hostel_room_id', 'student_id', 'academic_session_id', 'bed', 'allocated_on', 'vacated_on', 'allocated_by'])]
class HostelAllocation extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['allocated_on' => 'date', 'vacated_on' => 'date'];
    }

    /**
     * @return BelongsTo<HostelRoom, $this>
     */
    public function room(): BelongsTo
    {
        return $this->belongsTo(HostelRoom::class, 'hostel_room_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }
}
