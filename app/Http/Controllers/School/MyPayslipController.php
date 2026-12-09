<?php

namespace App\Http\Controllers\School;

use App\Http\Controllers\Controller;
use App\Models\PayrollLine;
use App\Models\Staff;
use App\Support\Finance\Payslips;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * "My payslips": a member of staff sees their own payslips once the bursary has marked
 * them paid, prints them and downloads them as PDFs (for a bank, a visa, a loan).
 */
class MyPayslipController extends Controller
{
    public function index(Request $request): View
    {
        $staff = $this->staff($request);
        $lines = $this->issued($staff)->with('run')->get()
            ->sortByDesc(fn (PayrollLine $line) => sprintf('%04d%02d', $line->run->year, $line->run->month))
            ->values();
        $thisYear = $lines->filter(fn (PayrollLine $line) => $line->run->year === (int) now()->year);

        return view('school.payroll.mine', [
            'staff' => $staff,
            'lines' => $lines,
            'yearToDate' => [
                'net' => Money::format((int) $thisYear->sum('net_pay')),
                'gross' => Money::format((int) $thisYear->sum(fn (PayrollLine $line) => $line->gross())),
                'deductions' => Money::format((int) $thisYear->sum('deductions')),
                'paye' => Money::format((int) $thisYear->sum('paye')),
                'pension' => Money::format((int) $thisYear->sum(fn (PayrollLine $line) => $line->pension_employee + $line->pension_employer)),
            ],
        ]);
    }

    public function show(Request $request, CurrentSchool $currentSchool, PayrollLine $payrollLine): View
    {
        $line = $this->own($request, $payrollLine);

        return view('school.payroll.payslip', [
            'school' => $currentSchool->getOrFail(),
            'run' => $line->run,
            'line' => $line,
            'pdfUrl' => route('school.my-payslips.pdf', $line),
        ]);
    }

    public function pdf(Request $request, CurrentSchool $currentSchool, PayrollLine $payrollLine): Response
    {
        $line = $this->own($request, $payrollLine);

        return Payslips::download($currentSchool->getOrFail(), $line->run, collect([$line]));
    }

    private function staff(Request $request): Staff
    {
        return $request->user()->staffRecord() ?? abort(404);
    }

    /**
     * Paid payslips on runs that still count.
     *
     * @return Builder<PayrollLine>
     */
    private function issued(Staff $staff): Builder
    {
        return PayrollLine::query()
            ->where('staff_id', $staff->id)
            ->whereNotNull('paid_at')
            ->whereHas('run', fn (Builder $query) => $query->counted());
    }

    private function own(Request $request, PayrollLine $payrollLine): PayrollLine
    {
        return $this->issued($this->staff($request))->with('run')->whereKey($payrollLine->id)->firstOrFail();
    }
}
