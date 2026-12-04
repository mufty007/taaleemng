<?php

namespace App\Models;

use App\Enums\LessonNoteStatus;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A teacher's lesson note for one class subject and one week of the term, in the usual
 * Nigerian layout: objectives, previous knowledge, materials, introduction, presentation,
 * evaluation, summary and assignment.
 *
 * @property LessonNoteStatus $status
 * @property Carbon|null $lesson_date
 * @property Carbon|null $submitted_at
 * @property Carbon|null $reviewed_at
 */
#[Fillable([
    'class_subject_id', 'term_id', 'week', 'lesson_date', 'topic', 'sub_topic', 'duration_minutes',
    'objectives', 'previous_knowledge', 'materials', 'introduction', 'presentation', 'evaluation', 'summary', 'assignment',
    'status', 'submitted_at', 'reviewed_by', 'reviewed_at', 'review_comment', 'created_by',
])]
class LessonNote extends Model
{
    use BelongsToSchool, HasUlids;

    /** The parts of the note, in the order they are written and printed. */
    public const SECTIONS = [
        'objectives' => 'Behavioural objectives',
        'previous_knowledge' => 'Previous knowledge',
        'materials' => 'Instructional materials',
        'introduction' => 'Introduction',
        'presentation' => 'Presentation',
        'evaluation' => 'Evaluation',
        'summary' => 'Summary',
        'assignment' => 'Assignment',
    ];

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
            'status' => LessonNoteStatus::class,
            'week' => 'integer',
            'lesson_date' => 'date',
            'duration_minutes' => 'integer',
            'submitted_at' => 'datetime',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<ClassSubject, $this>
     */
    public function classSubject(): BelongsTo
    {
        return $this->belongsTo(ClassSubject::class);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
