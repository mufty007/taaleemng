<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One message in a parent's conversation with the school, from the family or from staff.
 */
#[Fillable(['inbox_thread_id', 'user_id', 'from_school', 'body'])]
class InboxMessage extends Model
{
    use BelongsToSchool;

    public const MAX_LENGTH = 3000;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'from_school' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<InboxThread, $this>
     */
    public function thread(): BelongsTo
    {
        return $this->belongsTo(InboxThread::class, 'inbox_thread_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
