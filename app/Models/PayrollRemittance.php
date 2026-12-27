<?php

namespace App\Models;

use App\Enums\RemittanceKind;
use App\Enums\RemittanceStatus;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One month's PAYE for a state, pension or NHF: a practice filing, or a real payment the
 * bursar recorded. The amount is in kobo, as it stood when recorded.
 *
 * @property RemittanceKind $kind
 * @property RemittanceStatus $status
 * @property list<string>|null $problems
 * @property Carbon|null $paid_on
 */
#[Fillable([
    'payroll_run_id', 'kind', 'payee', 'is_practice', 'status', 'amount', 'staff_count',
    'channel', 'reference', 'problems', 'paid_on', 'recorded_by',
])]
class PayrollRemittance extends Model
{
    use BelongsToSchool;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => RemittanceKind::class,
            'status' => RemittanceStatus::class,
            'is_practice' => 'boolean',
            'amount' => 'integer',
            'staff_count' => 'integer',
            'problems' => 'array',
            'paid_on' => 'date',
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }
}
