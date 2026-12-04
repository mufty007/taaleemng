<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One week of a scheme of work: the topic a subject covers in a class that week of
 * the first, second or third term.
 */
#[Fillable(['subject_id', 'class_level_id', 'term_sequence', 'week', 'topic', 'objectives'])]
class SchemeEntry extends Model
{
    use BelongsToSchool;

    /** Weeks in a Nigerian term, for the scheme table. */
    public const WEEKS = 13;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'term_sequence' => 'integer',
            'week' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return BelongsTo<ClassLevel, $this>
     */
    public function classLevel(): BelongsTo
    {
        return $this->belongsTo(ClassLevel::class);
    }
}
