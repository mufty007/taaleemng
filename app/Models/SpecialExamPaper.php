<?php

namespace App\Models;

use App\Enums\PaperMode;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One paper in a special exam, e.g. "Use of English" out of 100. Sat on paper (marks typed
 * in), or on the computer: candidates start it from the portal while it is open and it
 * marks itself.
 *
 * @property PaperMode $mode
 * @property Carbon|null $opens_at
 * @property Carbon|null $closes_at
 */
#[Fillable(['special_exam_id', 'subject_id', 'name', 'max_score', 'position', 'mode', 'duration_minutes', 'opens_at', 'closes_at', 'shuffle_questions'])]
class SpecialExamPaper extends Model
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
            'max_score' => 'integer',
            'position' => 'integer',
            'mode' => PaperMode::class,
            'duration_minutes' => 'integer',
            'opens_at' => 'datetime',
            'closes_at' => 'datetime',
            'shuffle_questions' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<SpecialExam, $this>
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(SpecialExam::class, 'special_exam_id');
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return HasMany<SpecialExamQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(SpecialExamQuestion::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<SpecialExamAttempt, $this>
     */
    public function attempts(): HasMany
    {
        return $this->hasMany(SpecialExamAttempt::class);
    }

    public function isOnline(): bool
    {
        return $this->mode === PaperMode::Online;
    }

    /**
     * Candidates can start it now: on the computer and inside its window. A paper with
     * no opening time is still being set, so it stays shut.
     */
    public function isOpen(): bool
    {
        return $this->isOnline()
            && $this->opens_at !== null && $this->opens_at->isPast()
            && ($this->closes_at === null || $this->closes_at->isFuture());
    }

    public function hasClosed(): bool
    {
        return $this->closes_at !== null && $this->closes_at->isPast();
    }

    /**
     * Turn a raw CBT mark into the paper's mark (e.g. 18 of 25 questions → 72 of 100).
     */
    public function scale(float $score, int $outOf): float
    {
        return $outOf === 0 ? 0.0 : round($score / $outOf * $this->max_score, 1);
    }
}
