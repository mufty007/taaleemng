<?php

namespace App\Models;

use App\Enums\BehaviourAction;
use App\Enums\BehaviourCategory;
use App\Enums\BehaviourKind;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A merit or an incident for one student. Points are positive for merits and negative for
 * incidents. Parents see it on the portal (and are told) only when it is shared with them.
 *
 * @property BehaviourKind $kind
 * @property BehaviourCategory $category
 * @property BehaviourAction|null $action
 * @property Carbon $occurred_on
 * @property Carbon|null $action_until
 */
#[Fillable(['student_id', 'term_id', 'kind', 'category', 'points', 'description', 'action', 'action_until', 'occurred_on', 'share_with_parents', 'recorded_by'])]
class BehaviourRecord extends Model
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
            'kind' => BehaviourKind::class,
            'category' => BehaviourCategory::class,
            'action' => BehaviourAction::class,
            'points' => 'integer',
            'occurred_on' => 'date',
            'action_until' => 'date',
            'share_with_parents' => 'boolean',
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
    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
