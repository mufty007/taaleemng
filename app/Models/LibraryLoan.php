<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A copy of a book lent to a student or a member of staff.
 *
 * @property Carbon $borrowed_on
 * @property Carbon $due_on
 * @property Carbon|null $returned_on
 */
#[Fillable(['library_book_id', 'student_id', 'staff_id', 'borrowed_on', 'due_on', 'returned_on', 'fine', 'lost', 'notes', 'issued_by', 'received_by'])]
class LibraryLoan extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'borrowed_on' => 'date',
            'due_on' => 'date',
            'returned_on' => 'date',
            'fine' => 'integer',
            'lost' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<LibraryBook, $this>
     */
    public function book(): BelongsTo
    {
        return $this->belongsTo(LibraryBook::class, 'library_book_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Staff, $this>
     */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }

    public function borrowerName(): string
    {
        return $this->student?->fullName() ?? $this->staff?->fullName() ?? '—';
    }

    public function isOverdue(): bool
    {
        return $this->returned_on === null && $this->due_on->lt(today());
    }

    public function daysOverdue(): int
    {
        return $this->isOverdue() ? (int) $this->due_on->diffInDays(today()) : 0;
    }
}
