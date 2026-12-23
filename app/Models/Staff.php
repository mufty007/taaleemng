<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\StaffStatus;
use App\Support\Finance\Payroll\PayBreakdown;
use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Tenancy\BelongsToSchool;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * An employee record in one school. A person who works at two schools has a staff record in each.
 *
 * @property Gender $gender
 * @property StaffStatus $status
 * @property EmploymentType $employment_type
 * @property Carbon|null $date_employed
 * @property int|null $basic_salary
 * @property int $housing_allowance
 * @property int $transport_allowance
 * @property int $allowances Other allowances (not housing or transport).
 * @property int $deductions Other deductions: loans, cooperative, salary advances.
 * @property int $annual_rent Rent paid in a year, declared for rent relief.
 * @property bool $pays_pension
 * @property bool $pays_nhf
 */
#[Fillable([
    'user_id', 'staff_no', 'title', 'first_name', 'last_name', 'other_names', 'gender', 'phone',
    'email', 'designation', 'department', 'employment_type', 'date_employed', 'qualification', 'photo_path', 'status',
    'basic_salary', 'housing_allowance', 'transport_allowance', 'allowances', 'deductions', 'annual_rent',
    'tax_id', 'nin', 'state_of_residence', 'pays_pension', 'pension_pin', 'pension_administrator', 'pays_nhf', 'nhf_number',
    'bank_name', 'bank_code', 'bank_account_name', 'bank_account_number',
])]
class Staff extends Model
{
    use BelongsToSchool, HasUlids, SoftDeletes;

    protected $table = 'staff';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'status' => StaffStatus::class,
            'employment_type' => EmploymentType::class,
            'date_employed' => 'date',
            'basic_salary' => 'integer',
            'housing_allowance' => 'integer',
            'transport_allowance' => 'integer',
            'allowances' => 'integer',
            'deductions' => 'integer',
            'annual_rent' => 'integer',
            'pays_pension' => 'boolean',
            'pays_nhf' => 'boolean',
        ];
    }

    /**
     * @return array<int, string>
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
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<ClassSubject, $this>
     */
    public function classSubjects(): HasMany
    {
        return $this->hasMany(ClassSubject::class, 'teacher_id');
    }

    /**
     * @return HasMany<ClassArm, $this>
     */
    public function formClasses(): HasMany
    {
        return $this->hasMany(ClassArm::class, 'form_teacher_id');
    }

    /**
     * @return HasMany<PayrollLine, $this>
     */
    public function payrollLines(): HasMany
    {
        return $this->hasMany(PayrollLine::class);
    }

    /**
     * Currently employed (not on leave / exited).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function active(Builder $query): void
    {
        $query->where('status', StaffStatus::Active);
    }

    /**
     * Have a basic salary on file for payroll.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withSalary(Builder $query): void
    {
        $query->whereNotNull('basic_salary')->where('basic_salary', '>', 0);
    }

    public function fullName(): string
    {
        return trim(implode(' ', array_filter([$this->title, $this->first_name, $this->last_name])));
    }

    /**
     * This month's pay from the figures on file, with PAYE, pension and NHF worked out,
     * or null when no basic salary is set.
     */
    public function payBreakdown(?PayrollSettings $settings = null): ?PayBreakdown
    {
        return PayCalculator::forStaff($this, $settings ?? PayrollSettings::current());
    }

    /**
     * Net monthly pay from the salary fields on file (kobo).
     */
    public function netMonthlyPay(?PayrollSettings $settings = null): ?int
    {
        return $this->payBreakdown($settings)?->net();
    }

    public function initials(): string
    {
        return Str::upper(Str::substr($this->first_name, 0, 1).Str::substr($this->last_name, 0, 1));
    }

    public function photoUrl(): ?string
    {
        return $this->photo_path ? route('school.photos.staff', [$this, 'v' => substr(md5($this->photo_path), 0, 8)]) : null;
    }

    /**
     * Class arm ids this person teaches a subject in or is form teacher of.
     *
     * @return list<int>
     */
    public function classArmIds(): array
    {
        return ClassSubject::query()->where('teacher_id', $this->id)->pluck('class_arm_id')
            ->merge(ClassArm::query()->where('form_teacher_id', $this->id)->pluck('id'))
            ->unique()
            ->values()
            ->all();
    }
}
