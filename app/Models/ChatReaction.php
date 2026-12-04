<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One person's emoji on a message.
 */
#[Fillable(['chat_message_id', 'user_id', 'emoji'])]
class ChatReaction extends Model
{
    use BelongsToSchool;
}
