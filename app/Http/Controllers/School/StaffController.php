<?php

namespace App\Http\Controllers\School;

use App\Actions\People\AddStaffMember;
use App\Actions\People\UpdateStaffMember;
use App\Enums\EmploymentType;
use App\Enums\Gender;
use App\Enums\SchoolRole;
use App\Enums\StaffStatus;
use App\Http\Controllers\Controller;
use App\Models\Staff;
use App\Models\User;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Money;
use App\Support\Payments\NigerianBanks;
use App\Support\Permissions\RoleGrants;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;

class StaffController extends Controller
{
    /**
     * The staff directory: search, then narrow by teaching or support staff, department and status.
     */
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $type = in_array($request->query('type'), ['teaching', 'support'], true) ? (string) $request->query('type') : null;
        $department = trim((string) $request->query('department'));
        $status = StaffStatus::tryFrom((string) $request->query('status'));
        $teaching = fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereHas('classSubjects')->orWhereHas('formClasses'));

        $staff = Staff::query()
            ->with(['user', 'formClasses.level'])
            ->withCount('classSubjects')
            ->when($search !== '', fn (Builder $query) => $query->where(fn (Builder $query) => $query
                ->where('first_name', 'like', "%{$search}%")
                ->orWhere('last_name', 'like', "%{$search}%")
                ->orWhere('designation', 'like', "%{$search}%")
                ->orWhere('staff_no', 'like', "%{$search}%")))
            ->when($type === 'teaching', $teaching)
            ->when($type === 'support', fn (Builder $query) => $query->whereDoesntHave('classSubjects')->whereDoesntHave('formClasses'))
            ->when($department !== '', fn (Builder $query) => $query->where('department', $department))
            ->when($status, fn (Builder $query) => $query->where('status', $status))
            ->orderBy('last_name')
            ->orderBy('first_name')
            ->paginate(30)
            ->withQueryString();

        $total = Staff::query()->count();
        $teachingCount = Staff::query()->tap($teaching)->count();

        return view('school.staff.index', [
            'staff' => $staff,
            'search' => $search,
            'type' => $type,
            'department' => $department,
            'status' => $status,
            'counts' => ['all' => $total, 'teaching' => $teachingCount, 'support' => $total - $teachingCount],
            'departments' => Staff::query()->whereNotNull('department')->distinct()->orderBy('department')->pluck('department'),
            'statusOptions' => collect(StaffStatus::cases())->mapWithKeys(fn (StaffStatus $option) => [$option->value => $option->label()])->all(),
            'filtered' => $search !== '' || $type !== null || $department !== '' || $status !== null,
            'canManage' => $request->user()->can('staff.manage'),
        ]);
    }

    public function show(Request $request, Staff $staff): View
    {
        $staff->load([
            'user',
            'formClasses.level',
            'classSubjects' => fn ($query) => $query->with(['subject', 'classArm.level']),
        ]);

        $canSeePay = $request->user()->can('payroll.manage');

        return view('school.staff.show', [
            'staff' => $staff,
            'canSeePay' => $canSeePay,
            'pay' => $canSeePay ? $staff->payBreakdown() : null,
            'payrollSettings' => $canSeePay ? PayrollSettings::current() : null,
        ]);
    }

    public function create(Request $request): View
    {
        return view('school.staff.create', $this->formOptions($request->user()));
    }

    public function edit(Request $request, Staff $staff): View
    {
        Gate::authorize('update', $staff);

        return view('school.staff.edit', $this->formOptions($request->user()) + [
            'staff' => $staff,
            'currentRole' => (RoleGrants::currentRole($staff) ?? SchoolRole::Teacher)->value,
        ]);
    }

    public function store(Request $request, AddStaffMember $addStaffMember): RedirectResponse
    {
        $data = $request->validate($this->staffRules($request->user(), creating: true), $this->staffMessages());
        $role = SchoolRole::from($data['role']);
        unset($data['role']);
        $data = $this->payFields($request, $data);

        ['staff' => $staff, 'password' => $password] = $addStaffMember->handle($data, $role);

        $redirect = redirect()->route('school.staff.show', $staff);

        if ($password !== null && $staff->email) {
            Password::broker()->sendResetLink(['email' => $staff->email]);

            return $redirect->with('status', "{$staff->fullName()} has been added. We’ve emailed them a link to choose a password.");
        }

        return $redirect
            ->with('status', "{$staff->fullName()} has been added as {$role->label()}.")
            ->with('credentials', $password ? [['who' => $staff->fullName(), 'login' => $staff->phone, 'password' => $password]] : []);
    }

    public function update(Request $request, Staff $staff, UpdateStaffMember $updateStaffMember): RedirectResponse
    {
        Gate::authorize('update', $staff);

        $data = $request->validate($this->staffRules($request->user()), $this->staffMessages());
        $role = SchoolRole::from($data['role']);
        unset($data['role']);
        $data = $this->payFields($request, $data);

        $updateStaffMember->handle($staff, $data, $role, $request->user());

        return redirect()->route('school.staff.show', $staff)
            ->with('status', "{$staff->fresh()->fullName()}’s record has been saved.");
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(User $user): array
    {
        return [
            'canEditPay' => $user->can('payroll.manage'),
            'banks' => NigerianBanks::options(),
            'pensionAdministrators' => config('nigeria.pension_administrators'),
            'states' => array_combine(config('nigeria.states'), config('nigeria.states')),
            'genderOptions' => collect(Gender::cases())->mapWithKeys(fn ($gender) => [$gender->value => $gender->label()])->all(),
            'employmentOptions' => collect(EmploymentType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])->all(),
            'statusOptions' => collect(StaffStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()])->all(),
            'roleOptions' => collect(RoleGrants::grantableBy($user))
                ->mapWithKeys(fn (SchoolRole $role) => [$role->value => $role->label()])
                ->all(),
        ];
    }

    /**
     * Pay and bank details are only accepted from people who run payroll; anyone else
     * leaves them exactly as they were.
     *
     * @return array<string, list<mixed>>
     */
    private function staffRules(User $user, bool $creating = false): array
    {
        $money = ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'];
        $pay = $user->can('payroll.manage') ? [
            'basic_salary' => $money,
            'housing_allowance' => $money,
            'transport_allowance' => $money,
            'allowances' => $money,
            'deductions' => $money,
            'annual_rent' => $money,
            'tax_id' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9\-\s]+$/'],
            'pension_pin' => ['nullable', 'string', 'regex:/^\s*PEN\s*\d{12}\s*$/i'],
            'pension_administrator' => ['nullable', 'string', 'max:80'],
            'nhf_number' => ['nullable', 'string', 'max:30'],
            'bank_code' => ['nullable', 'string', Rule::in(array_keys(NigerianBanks::options()))],
            'bank_account_name' => ['nullable', 'string', 'max:120'],
            'bank_account_number' => ['nullable', 'string', 'regex:/^\d{10}$/'],
        ] : [];

        return [
            'title' => ['nullable', 'string', 'max:20'],
            'first_name' => ['required', 'string', 'max:60'],
            'last_name' => ['required', 'string', 'max:60'],
            'gender' => ['required', Rule::enum(Gender::class)],
            'email' => ['required_without:phone', 'nullable', 'email', 'max:160'],
            'phone' => ['required_without:email', 'nullable', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                if (User::normalisePhone((string) $value) === null) {
                    $fail('Enter a valid Nigerian phone number, e.g. 0803 123 4567.');
                }
            }],
            'designation' => ['required', 'string', 'max:80'],
            'department' => ['nullable', 'string', 'max:80'],
            'employment_type' => ['required', Rule::enum(EmploymentType::class)],
            'date_employed' => ['nullable', 'date', 'before_or_equal:today'],
            'qualification' => ['nullable', 'string', 'max:120'],
            'nin' => ['nullable', 'string', 'regex:/^\d{11}$/'],
            'state_of_residence' => ['nullable', Rule::in(config('nigeria.states'))],
            ...$pay,
            ...($creating ? [] : ['status' => ['required', Rule::enum(StaffStatus::class)]]),
            'role' => ['required', Rule::in(array_map(fn (SchoolRole $role): string => $role->value, RoleGrants::grantableBy($user)))],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function staffMessages(): array
    {
        return [
            'pension_pin.regex' => 'An RSA PIN is PEN followed by 12 digits, e.g. PEN100123456789.',
            'bank_account_number.regex' => 'Enter the 10-digit NUBAN account number.',
            'tax_id.regex' => 'Use only letters, numbers and dashes.',
            'nin.regex' => 'A NIN is 11 digits.',
        ];
    }

    /**
     * Amounts in kobo, tidy IDs, the bank's name from its code, and the pension and NHF
     * ticks. Only when the person saving runs payroll; otherwise pay fields are untouched.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function payFields(Request $request, array $data): array
    {
        if (! array_key_exists('basic_salary', $data)) {
            return $data;
        }

        foreach (['basic_salary', 'housing_allowance', 'transport_allowance', 'allowances', 'deductions', 'annual_rent'] as $field) {
            $data[$field] = filled($data[$field] ?? null) ? Money::toKobo($data[$field]) : ($field === 'basic_salary' ? null : 0);
        }

        $data['pension_pin'] = filled($data['pension_pin'] ?? null) ? strtoupper((string) preg_replace('/\s+/', '', $data['pension_pin'])) : null;
        $data['tax_id'] = filled($data['tax_id'] ?? null) ? strtoupper(trim($data['tax_id'])) : null;
        $data['bank_name'] = filled($data['bank_code'] ?? null) ? NigerianBanks::name($data['bank_code']) : null;
        $data['pays_pension'] = $request->boolean('pays_pension');
        $data['pays_nhf'] = $request->boolean('pays_nhf');

        return $data;
    }
}
