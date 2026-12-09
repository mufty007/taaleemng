<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A result-checker PIN: a scratch card a school sells or hands out. The PIN is kept
 * encrypted for printing and as a keyed hash for lookup. The first student it opens
 * results for keeps it; after that it only works for them, up to max_uses times.
 *
 * @property Carbon|null $first_used_at
 * @property Carbon|null $last_used_at
 * @property Carbon|null $voided_at
 */
#[Fillable([
    'batch', 'term_id', 'serial', 'pin_hash', 'pin', 'max_uses', 'uses', 'student_id',
    'first_used_at', 'last_used_at', 'voided_at', 'created_by',
])]
class ResultPin extends Model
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
            'pin' => 'encrypted',
            'max_uses' => 'integer',
            'uses' => 'integer',
            'first_used_at' => 'datetime',
            'last_used_at' => 'datetime',
            'voided_at' => 'datetime',
        ];
    }

    /**
     * The lookup hash of a PIN as typed: digits only, keyed with the app key.
     */
    public static function hashOf(string $pin): string
    {
        return hash_hmac('sha256', (string) preg_replace('/\D/', '', $pin), (string) config('app.key'));
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<Term, $this>
     */
    public function term(): BelongsTo
    {
        return $this->belongsTo(Term::class);
    }

    public function usesLeft(): int
    {
        return max(0, $this->max_uses - $this->uses);
    }

    public function isVoid(): bool
    {
        return $this->voided_at !== null;
    }

    /**
     * The PIN in groups of four, the way it is printed: 4821 0937 1156.
     */
    public function formattedPin(): string
    {
        return trim(chunk_split($this->pin, 4, ' '));
    }
}
