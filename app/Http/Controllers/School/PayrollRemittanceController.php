<?php

namespace App\Http\Controllers\School;

use App\Enums\RemittanceKind;
use App\Enums\RemittanceStatus;
use App\Http\Controllers\Controller;
use App\Models\PayrollRemittance;
use App\Models\PayrollRun;
use App\Support\Finance\Payroll\Filing\FilingPartners;
use App\Support\Finance\Payroll\Filing\RemittanceFile;
use App\Support\Finance\Payroll\PayrollExports;
use App\Support\Money;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Filing a month's PAYE, pension and NHF: try it with the practice partner, and record the
 * real payment once it has been made.
 */
class PayrollRemittanceController extends Controller
{
    /**
     * Checks the file and shows how filing will go. Nothing is sent and nothing counts as paid.
     */
    public function practice(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun): RedirectResponse
    {
        abort_if($payrollRun->isVoid(), 409);
        $partner = FilingPartners::practice();
        abort_if($partner === null, 404);

        $file = $this->file($request, $currentSchool, $payrollRun);
        $result = $partner->submit($file);

        $this->save($request, $file, true, [
            'status' => $result->accepted ? RemittanceStatus::Accepted : RemittanceStatus::Rejected,
            'channel' => $partner->name(),
            'reference' => $result->reference,
            'problems' => $result->problems,
        ]);

        return $this->back($payrollRun, $result->accepted
            ? "Practice filing passed for {$file->kind->label()}. Nothing was sent and no money moved."
            : "Practice filing found things to fix for {$file->kind->label()}. Nothing was sent.");
    }

    public function store(Request $request, CurrentSchool $currentSchool, PayrollRun $payrollRun): RedirectResponse
    {
        abort_if($payrollRun->isVoid(), 409);
        $file = $this->file($request, $currentSchool, $payrollRun);

        $data = $request->validateWithBag('remittance', [
            'channel' => ['required', 'string', 'max:80'],
            'reference' => ['required', 'string', 'max:80'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ], [
            'channel.required' => 'Say how it was paid.',
            'reference.required' => 'Enter the number on the receipt.',
            'paid_on.before_or_equal' => 'The payment date can’t be in the future.',
        ]);

        $this->save($request, $file, false, [...$data, 'status' => RemittanceStatus::Paid]);

        activity('finance')->performedOn($payrollRun)->withProperties(['payee' => $file->payee, ...$data])
            ->log("recorded {$payrollRun->label()} {$file->kind->label()} payment of ".Money::format($file->amount)." ({$data['reference']})");

        return $this->back($payrollRun, "{$file->kind->label()} payment of ".Money::format($file->amount).' is recorded.');
    }

    private function file(Request $request, CurrentSchool $currentSchool, PayrollRun $run): RemittanceFile
    {
        $request->validate([
            'kind' => ['required', Rule::enum(RemittanceKind::class)],
            'payee' => ['required', 'string', 'max:60'],
        ]);

        $file = collect(PayrollExports::remittances($run, $currentSchool->getOrFail()->state))
            ->first(fn (RemittanceFile $file) => $file->kind->value === $request->input('kind') && $file->payee === $request->input('payee'));
        abort_if($file === null, 404);

        return $file;
    }

    /**
     * @param  array<string, mixed>  $details
     */
    private function save(Request $request, RemittanceFile $file, bool $practice, array $details): void
    {
        PayrollRemittance::query()->updateOrCreate([
            'payroll_run_id' => $file->run->id,
            'kind' => $file->kind,
            'payee' => $file->payee,
            'is_practice' => $practice,
        ], [
            ...$details,
            'amount' => $file->amount,
            'staff_count' => $file->lines->count(),
            'recorded_by' => $request->user()->id,
        ]);
    }

    private function back(PayrollRun $run, string $status): RedirectResponse
    {
        return redirect()->to(route('school.payroll.show', $run).'#filing')->with('status', $status);
    }
}
