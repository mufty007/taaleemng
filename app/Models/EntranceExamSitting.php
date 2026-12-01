<?php

namespace App\Models;

use App\Support\Admissions\ExamCode;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One applicant's place in one entrance exam: their temporary code, their answers
 * (on the computer) and their score, marked automatically or typed in by staff.
 *
 * @property string $code
 * @property Carbon $code_expires_at
 * @property Carbon|null $started_at
 * @property Carbon|null $submitted_at
 * @property array<int|string, mixed>|null $answers
 * @property float|null $score
 * @property int $max_score
 * @property string|null $marked_by "computer" or "staff"
 */
#[Fillable(['entrance_exam_id', 'applicant_id', 'code_hash', 'code', 'code_expires_at', 'started_at', 'submitted_at', 'answers', 'score', 'max_score', 'marked_by', 'marked_by_user_id'])]
class EntranceExamSitting extends Model
{
    use BelongsToSchool, HasUlids;

    public const MARKED_BY_COMPUTER = 'computer';

    public const MARKED_BY_STAFF = 'staff';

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
            'code' => 'encrypted',
            'code_expires_at' => 'datetime',
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'answers' => 'array',
            'score' => 'float',
            'max_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<EntranceExam, $this>
     */
    public function exam(): BelongsTo
    {
        return $this->belongsTo(EntranceExam::class, 'entrance_exam_id');
    }

    /**
     * @return BelongsTo<Applicant, $this>
     */
    public function applicant(): BelongsTo
    {
        return $this->belongsTo(Applicant::class);
    }

    /**
     * Give the sitting a fresh code (the old one stops working). It works until a week
     * after the exam date, or a week from now when there is no date.
     */
    public function issueCode(?Carbon $examAt = null): string
    {
        do {
            $code = ExamCode::generate();
        } while (self::query()->where('code_hash', ExamCode::hash($code))->exists());

        $this->fill([
            'code' => $code,
            'code_hash' => ExamCode::hash($code),
            'code_expires_at' => ($examAt !== null && $examAt->isFuture() ? $examAt->copy() : now())->addDays(ExamCode::VALID_DAYS)->endOfDay(),
        ])->save();

        return $code;
    }

    public function displayCode(): string
    {
        return ExamCode::format($this->code);
    }

    public function codeHasExpired(): bool
    {
        return $this->code_expires_at->isPast();
    }

    public function hasStarted(): bool
    {
        return $this->started_at !== null;
    }

    public function isHandedIn(): bool
    {
        return $this->submitted_at !== null;
    }

    public function hasResult(): bool
    {
        return $this->score !== null;
    }

    public function percent(): ?float
    {
        return $this->score === null || $this->max_score === 0 ? null : round($this->score / $this->max_score * 100, 1);
    }

    /**
     * When time runs out, or null for an untimed exam (or one not started).
     */
    public function deadline(EntranceExam $exam): ?Carbon
    {
        return $this->started_at && $exam->duration_minutes ? $this->started_at->copy()->addMinutes($exam->duration_minutes) : null;
    }

    /**
     * Where the candidate is, for staff: label and badge tone.
     *
     * @return array{0: string, 1: string}
     */
    public function progress(): array
    {
        return match (true) {
            $this->hasResult() => [$this->marked_by === self::MARKED_BY_STAFF ? 'Score entered' : 'Handed in', 'naija'],
            $this->isHandedIn() => ['Handed in', 'naija'],
            $this->hasStarted() => ['Taking it now', 'sky'],
            $this->codeHasExpired() => ['Code expired', 'danger'],
            default => ['Not started', 'neutral'],
        };
    }

    /**
     * Keep the result and copy it onto the application as a percentage, which is what
     * the admissions list shows and sorts on.
     */
    public function recordResult(float $score, int $maxScore, string $markedBy, ?User $staff = null): void
    {
        $this->update([
            'score' => $score,
            'max_score' => $maxScore,
            'marked_by' => $markedBy,
            'marked_by_user_id' => $staff?->id,
            'submitted_at' => $this->submitted_at ?? now(),
        ]);

        $this->applicant->update(['exam_score' => $this->percent()]);
    }

    /**
     * Take a typed-in score off again. Only for someone who never sat it on the computer:
     * a computer hand-in always keeps a score.
     */
    public function clearResult(): void
    {
        if ($this->marked_by !== self::MARKED_BY_STAFF || $this->hasStarted()) {
            return;
        }

        $this->update(['score' => null, 'marked_by' => null, 'marked_by_user_id' => null, 'submitted_at' => null]);
        $this->applicant->update(['exam_score' => null]);
    }
}
