<?php

namespace App\Models;

use App\Enums\LeavingReason;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A leaving certificate (testimonial) issued to a student.
 *
 * @property LeavingReason $reason
 * @property Carbon|null $admitted_on
 * @property Carbon $left_on
 */
#[Fillable(['student_id', 'serial_no', 'reason', 'admitted_on', 'left_on', 'last_class', 'conduct', 'remarks', 'issued_by'])]
class LeavingCertificate extends Model
{
    use BelongsToSchool, HasUlids;

    /** How the school rates the student's conduct on the certificate. */
    public const CONDUCT = ['Excellent', 'Very good', 'Good', 'Fair'];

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
            'reason' => LeavingReason::class,
            'admitted_on' => 'date',
            'left_on' => 'date',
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
    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
