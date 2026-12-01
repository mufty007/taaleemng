<?php

namespace App\Models;

use App\Enums\EntranceExamMode;
use App\Enums\EntranceExamStatus;
use App\Support\Tenancy\BelongsToSchool;
use Database\Factories\EntranceExamFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An entrance exam for applicants, sat on the computer (marked automatically)
 * or on paper (scores typed in afterwards).
 *
 * @property EntranceExamMode $mode
 * @property EntranceExamStatus $status
 * @property int|null $duration_minutes
 * @property int|null $paper_marks
 * @property int|null $pass_mark
 */
#[Fillable(['created_by', 'title', 'instructions', 'mode', 'status', 'duration_minutes', 'paper_marks', 'pass_mark', 'shuffle_questions', 'show_score'])]
class EntranceExam extends Model
{
    /** @use HasFactory<EntranceExamFactory> */
    use BelongsToSchool, HasFactory, HasUlids;

    /** A paper exam with no total set is marked out of this. */
    public const DEFAULT_PAPER_MARKS = 100;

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
            'mode' => EntranceExamMode::class,
            'status' => EntranceExamStatus::class,
            'duration_minutes' => 'integer',
            'paper_marks' => 'integer',
            'pass_mark' => 'integer',
            'shuffle_questions' => 'boolean',
            'show_score' => 'boolean',
        ];
    }

    /**
     * @return HasMany<EntranceExamQuestion, $this>
     */
    public function questions(): HasMany
    {
        return $this->hasMany(EntranceExamQuestion::class)->orderBy('position')->orderBy('id');
    }

    /**
     * @return HasMany<EntranceExamSitting, $this>
     */
    public function sittings(): HasMany
    {
        return $this->hasMany(EntranceExamSitting::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isOnline(): bool
    {
        return $this->mode === EntranceExamMode::Online;
    }

    /**
     * What the exam is marked out of: the questions' marks on the computer, or the paper's total.
     */
    public function totalMarks(): int
    {
        if (! $this->isOnline()) {
            return $this->paper_marks ?? self::DEFAULT_PAPER_MARKS;
        }

        return (int) ($this->questions_sum_marks ?? $this->questions()->sum('marks'));
    }

    /**
     * Whether a candidate with a code can start now.
     */
    public function acceptsCandidates(): bool
    {
        return $this->status === EntranceExamStatus::Open
            && (! $this->isOnline() || $this->questions()->exists());
    }

    public function passes(?float $percent): ?bool
    {
        return $percent === null || $this->pass_mark === null ? null : $percent >= $this->pass_mark;
    }

    /**
     * "40 questions · 60 marks · 45 minutes", or "On paper · out of 100".
     */
    public function summary(): string
    {
        $count = (int) ($this->questions_count ?? $this->questions()->count());
        $parts = $this->isOnline()
            ? [$count.' '.str('question')->plural($count), $this->totalMarks().' marks']
            : ['On paper', 'out of '.$this->totalMarks()];

        return collect($parts)
            ->when($this->isOnline() && $this->duration_minutes, fn ($parts) => $parts->push($this->duration_minutes.' minutes'))
            ->when($this->pass_mark !== null, fn ($parts) => $parts->push('pass mark '.$this->pass_mark.'%'))
            ->join(' · ');
    }
}
