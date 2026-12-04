<?php

namespace App\Models;

use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A title in the school library, with how many copies the school has.
 *
 * @property-read int|null $on_loan_count when loaded with withCount
 */
#[Fillable(['title', 'author', 'isbn', 'publisher', 'category', 'subject_id', 'shelf', 'copies'])]
class LibraryBook extends Model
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
        return ['copies' => 'integer'];
    }

    /**
     * @return BelongsTo<Subject, $this>
     */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    /**
     * @return HasMany<LibraryLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class);
    }

    /**
     * @return HasMany<LibraryLoan, $this>
     */
    public function openLoans(): HasMany
    {
        return $this->hasMany(LibraryLoan::class)->whereNull('returned_on');
    }

    public function available(): int
    {
        return max(0, $this->copies - (int) ($this->on_loan_count ?? $this->openLoans()->count()));
    }
}
