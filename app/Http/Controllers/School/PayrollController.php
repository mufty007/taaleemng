<?php

namespace App\Http\Controllers\School;

use App\Actions\Payroll\PreparePayroll;
use App\Enums\PayrollRunStatus;
use App\Http\Controllers\Controller;
use App\Jobs\EmailPayslip;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\SchoolSetting;
use App\Models\Staff;
use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollExports;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Finance\Payslips;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Monthly staff payroll: prepare a run from salaries on file (PAYE, pension and NHF worked
 * out), mark paid, print payslips, download them as PDFs and email them to staff, and
 * download the bank payment file and the remittance schedules.
 */
class PayrollController extends Controller
{
    public function index(Request $request): View
    {
        $year = $request->integer('year', (int) now()->year);

        return view('school.payroll.index', [
            'year' => $year,
            'years' => PayrollRun::query()->select('year')->distinct()->orderByDesc('year')->pluck('year')
                ->merge([(int) now()->year, (int) now()->year - 1])->unique()->sortDesc()->values(),
            'runs' => PayrollRun::query()->with('preparer')
                ->where('year', $year)
                ->orderByDesc('month')
                ->get(),
            'annualDue' => '31 January '.($year + 1),
            'withSalary' => Staff::query()->withSalary()->count(),
            'withoutSalary' => Staff::query()->where(fn ($query) => $query->whereNull('basic_salary')->orWhere('basic_salary', '<=', 0))->count(),
            'monthOptions' => collect(range(1, 12))->mapWithKeys(
                fn (int $month) => [$month => Carbon::createFromDate($year, $month, 1)->format('F')]
            )->all(),
            'canManage' => $request->user()->can('payroll.manage'),
            'settings' => PayrollSettings::current(),
            'pencomCode' => SchoolSetting::valueFor('payroll_pencom_code'),
            'taxBands' => PayCalculator::bandLabels(),
        ]);
    }

    /**
     * Payroll > Deductions: whether to deduct PAYE and pension, and the pension rates.
     */
    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validateWithBag('payrollSettings', [
            'deduct_paye' => ['sometimes', 'boolean'],
            'deduct_pension' => ['sometimes', 'boolean'],
            'pension_employee_rate' => ['required', 'numeric', 'min:'.PayrollSettings::MINIMUM_EMPLOYEE_RATE, 'max:30'],
            'pension_employer_rate' => ['required', 'numeric', 'min:'.PayrollSettings::MINIMUM_EMPLOYER_RATE, 'max:30'],
            'pencom_code' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-\/]+$/'],
        ], [
            'pencom_code.regex' => 'Use only letters, numbers, dashes and slashes.',
            'pension_employee_rate.min' => 'The law sets the employee’s share at 8% or more.',
            'pension_employer_rate.min' => 'The law sets the school’s share at 10% or more.',
        ]);

        $settings = new PayrollSettings(
            deductPaye: $request->boolean('deduct_paye'),
            deductPension: $request->boolean('deduct_pension'),
            pensionEmployeeRate: round((float) $data['pension_employee_rate'], 2),
            pensionEmployerRate: round((float) $data['pension_employer_rate'], 2),
        );
        $settings->store();

        if ($request->has('pencom_code')) {
            SchoolSetting::store('payroll_pencom_code', $data['pencom_code'] ?? null);
        }

        activity('finance')->withProperties([
            'paye' => $settings->deductPaye,
            'pension' => $settings->deductPension,
            'employee_rate' => $settings->pensionEmployeeRate,
            'employer_rate' => $settings->pensionEmployerRate,
        ])->log('changed payroll deductions');

        return back()->with('status', 'Payroll deductions are saved. They apply to the next payroll you prepare.');
    }

    public function store(Request $request, PreparePayroll $preparePayroll): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100'],
            'month' => ['required', 'integer', 'min:1', 'max:12'],
        ]);

        ['run' => $run, 'skipped' => $skipped] = $preparePayroll->handle(
            (int) $data['year'],
            (int) $data['month'],
            $request->user(),
        );

        $status = 'Payroll for '.$run->label().' is ready: '.$run->headcount.' staff, '.Money::format($run->net_total).' net.';
        if ($skipped > 0) {
            $status .= " {$skipped} active staff were skipped (no basic salary).";
        }

        return redirect()->route('school.payroll.show', $run)->with('status', $status);
    }

    public function show(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun): View
    {
        $payrollRun->load(['lines' => fn ($query) => $query->orderBy('staff_name'), 'preparer']);

        $schoolState = $currentSchool->getOrFail()->state;

        return view('school.payroll.show', [
            'run' => $payrollRun,
            'canManage' => $request->user()->can('payroll.manage'),
            'gaps' => PayrollExports::gaps($payrollRun),
            'namedGaps' => PayrollExports::namedGaps($payrollRun),
            'taxOffice' => PayrollExports::taxOffice($schoolState),
            'payeByState' => PayrollExports::payeByState($payrollRun, $schoolState),
            'pensionByPfa' => PayrollExports::pensionByAdministrator($payrollRun),
            'dueDates' => PayrollExports::dueDates($payrollRun),
            'remittances' => PayrollExports::remittances($payrollRun, $schoolState),
            'filings' => $payrollRun->remittances()->get(),
            // Staff on this run who can be emailed their payslip.
            'withEmail' => Staff::query()->whereKey($payrollRun->lines->pluck('staff_id')->filter())->with('user')->get()
                ->filter(fn (Staff $staff) => filled($staff->email ?: $staff->user?->email))->count(),
        ]);
    }

    public function markPaid(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        abort_if($payrollRun->isVoid(), 409);
        abort_if($payrollRun->isPaid(), 409);

        $payrollRun->lines()->whereNull('paid_at')->update(['paid_at' => now()]);
        $payrollRun->update([
            'status' => PayrollRunStatus::Paid,
            'paid_at' => now(),
        ]);

        activity('finance')->performedOn($payrollRun)->log('marked '.$payrollRun->label().' payroll as paid ('.Money::format($payrollRun->net_total).')');

        return back()->with('status', $payrollRun->label().' payroll is marked as paid.');
    }

    public function markLinePaid(Request $request, PayrollRun $payrollRun, PayrollLine $payrollLine): RedirectResponse
    {
        abort_unless($payrollLine->payroll_run_id === $payrollRun->id, 404);
        abort_if($payrollRun->isVoid(), 409);
        abort_if($payrollLine->isPaid(), 409);

        $payrollLine->update(['paid_at' => now()]);

        if ($payrollRun->lines()->whereNull('paid_at')->doesntExist()) {
            $payrollRun->update(['status' => PayrollRunStatus::Paid, 'paid_at' => now()]);
        }

        activity('finance')->performedOn($payrollLine)->log('marked '.$payrollLine->staff_name.'’s '.$payrollRun->label().' payslip as paid');

        return back()->with('status', $payrollLine->staff_name.'’s payslip is marked as paid.');
    }

    public function void(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        abort_if($payrollRun->isVoid(), 409);

        $data = $request->validateWithBag('voidPayroll', [
            'reason' => ['required', 'string', 'max:255'],
        ], ['reason.required' => 'Say why this payroll is being voided.']);

        $payrollRun->update([
            'status' => PayrollRunStatus::Voided,
            'voided_at' => now(),
            'void_reason' => $data['reason'],
        ]);

        activity('finance')->performedOn($payrollRun)->log('voided '.$payrollRun->label().' payroll: '.$data['reason']);

        return redirect()->route('school.payroll.index')->with('status', $payrollRun->label().' payroll was voided. You can prepare that month again.');
    }

    public function payslip(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun, PayrollLine $payrollLine): View
    {
        abort_unless($payrollLine->payroll_run_id === $payrollRun->id, 404);

        return view('school.payroll.payslip', [
            'school' => $currentSchool->getOrFail(),
            'run' => $payrollRun,
            'line' => $payrollLine,
            'pdfUrl' => route('school.payroll.payslip.pdf', [$payrollRun, $payrollLine]),
        ]);
    }

    /**
     * One payslip as a PDF file.
     */
    public function payslipPdf(CurrentSchool $currentSchool, PayrollRun $payrollRun, PayrollLine $payrollLine): Response
    {
        abort_unless($payrollLine->payroll_run_id === $payrollRun->id, 404);

        return Payslips::download($currentSchool->getOrFail(), $payrollRun, collect([$payrollLine]));
    }

    /**
     * Every payslip in the run, one page each, in a single PDF.
     */
    public function payslipsPdf(CurrentSchool $currentSchool, PayrollRun $payrollRun): Response
    {
        $lines = $payrollRun->lines()->orderBy('staff_name')->get();
        abort_if($lines->isEmpty(), 404);

        return Payslips::download($currentSchool->getOrFail(), $payrollRun, $lines);
    }

    /**
     * Email each member of staff their payslip as a PDF (staff without an email address are skipped).
     */
    public function email(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun): RedirectResponse
    {
        abort_if($payrollRun->isVoid(), 409);

        $lines = $payrollRun->lines()->with('staff.user')->get()
            ->filter(fn (PayrollLine $line) => filled($line->staff?->email ?: $line->staff?->user?->email));

        if ($lines->isEmpty()) {
            return back()->withErrors(['email' => 'None of the staff on this payroll has an email address on file.']);
        }

        foreach ($lines as $line) {
            EmailPayslip::dispatch($line->id, $currentSchool->getOrFail()->id);
        }

        $skipped = $payrollRun->headcount - $lines->count();
        activity('finance')->performedOn($payrollRun)->log('emailed '.$lines->count().' '.$payrollRun->label().' payslips');

        return back()->with('status', $lines->count().' '.str('payslip')->plural($lines->count()).' are on their way by email.'
            .($skipped > 0 ? " {$skipped} staff have no email address on file." : ''));
    }

    /**
     * Net pay for each person, in the columns most bank bulk-payment uploads ask for.
     */
    public function bankFile(CurrentSchool $currentSchool, PayrollRun $payrollRun): StreamedResponse
    {
        abort_if($payrollRun->isVoid(), 409);

        activity('finance')->performedOn($payrollRun)->log('downloaded the '.$payrollRun->label().' bank payment file');

        return PayrollExports::bankFile($payrollRun, (string) $currentSchool->getOrFail()->short_code);
    }

    /**
     * The PAYE, pension or NHF schedule that goes with that month's remittance.
     */
    public function schedule(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun, string $schedule): StreamedResponse
    {
        abort_unless(in_array($schedule, PayrollExports::SCHEDULES, true), 404);

        return PayrollExports::schedule(
            $payrollRun,
            $schedule,
            $request->query('state'),
            $request->query('pfa'),
            $currentSchool->getOrFail()->state,
        );
    }

    public function annualReturn(int $year): StreamedResponse
    {
        abort_unless($year >= 2000 && $year <= 2100, 404);

        return PayrollExports::annualPayeReturn($year);
    }

    public function sheet(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun): View
    {
        $payrollRun->load(['lines' => fn ($query) => $query->orderBy('staff_name')]);

        return view('school.payroll.sheet', [
            'school' => $currentSchool->getOrFail(),
            'run' => $payrollRun,
        ]);
    }
}
