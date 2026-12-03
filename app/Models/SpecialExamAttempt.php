<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A candidate's sitting of a computer-based special exam paper: answers by question id,
 * and the raw mark (out of the questions' total, not the paper's maximum).
 *
 * @property Carbon $started_at
 * @property Carbon|null $submitted_at
 * @property array<int|string, mixed>|null $answers
 * @property float|null $score
 */
#[Fillable(['special_exam_paper_id', 'special_exam_candidate_id', 'started_at', 'submitted_at', 'answers', 'score', 'max_score'])]
class SpecialExamAttempt extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'submitted_at' => 'datetime',
            'answers' => 'array',
            'score' => 'float',
            'max_score' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<SpecialExamPaper, $this>
     */
    public function paper(): BelongsTo
    {
        return $this->belongsTo(SpecialExamPaper::class, 'special_exam_paper_id');
    }

    /**
     * @return BelongsTo<SpecialExamCandidate, $this>
     */
    public function candidate(): BelongsTo
    {
        return $this->belongsTo(SpecialExamCandidate::class, 'special_exam_candidate_id');
    }

    public function percent(): ?int
    {
        return $this->score === null || $this->max_score === 0 ? null : (int) round($this->score / $this->max_score * 100);
    }

    /**
     * When time runs out: the paper's time limit from when they started, or its closing time.
     */
    public function deadline(SpecialExamPaper $paper): ?Carbon
    {
        $timed = $paper->duration_minutes ? $this->started_at->copy()->addMinutes($paper->duration_minutes) : null;

        return match (true) {
            $timed && $paper->closes_at => $timed->min($paper->closes_at),
            default => $timed ?? $paper->closes_at,
        };
    }
}
