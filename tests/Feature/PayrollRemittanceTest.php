<?php

use App\Enums\RemittanceStatus;
use App\Enums\SchoolRole;
use App\Models\PayrollRemittance;
use App\Models\PayrollRun;
use App\Support\Finance\Payroll\PayrollExports;

beforeEach(function () {
    $this->travelTo('2026-10-15 12:00:00');
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'state' => 'Lagos']);
    $this->bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->staff = staffOf($this->school, attributes: [
        'first_name' => 'Emeka', 'last_name' => 'Okonkwo', 'basic_salary' => 180_000_00, 'pays_pension' => true,
        'pension_administrator' => 'Premium Pension', 'pension_pin' => null, 'tax_id' => 'TIN001', 'state_of_residence' => 'Kano',
    ]);
    staffOf($this->school, attributes: [
        'first_name' => 'Amina', 'last_name' => 'Yusuf', 'basic_salary' => 150_000_00, 'pays_pension' => true,
        'pension_administrator' => 'Stanbic IBTC Pension Managers', 'pension_pin' => 'PEN100000000002', 'nin' => '10987654321', 'state_of_residence' => 'Lagos',
    ]);
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $this->run = inSchool($this->school, fn () => PayrollRun::query()->sole());
    $this->page = fn () => $this->actingAs($this->bursar)->get(route('school.payroll.show', [$this->school, $this->run]))->assertOk();
    $this->practise = fn (array $data) => $this->actingAs($this->bursar)->post(route('school.payroll.remittances.practice', [$this->school, $this->run]), $data);
    $this->record = fn (array $data) => $this->actingAs($this->bursar)->post(route('school.payroll.remittances.store', [$this->school, $this->run]), $data);
});

it('names what stops the pension schedule, then passes a practice filing once it is fixed', function () {
    ($this->page)()->assertSee('No RSA PIN for Emeka Okonkwo.')->assertSee('PenCom employer code is missing')->assertSee('PenRemit');

    ($this->practise)(['kind' => 'pension', 'payee' => 'PenCom'])->assertRedirect();
    $filing = inSchool($this->school, fn () => PayrollRemittance::query()->sole());
    expect($filing->status)->toBe(RemittanceStatus::Rejected)
        ->and($filing->is_practice)->toBeTrue()
        ->and($filing->problems)->toHaveCount(2);

    inSchool($this->school, fn () => $this->staff->update(['pension_pin' => 'PEN100000000001']));
    $this->actingAs($this->bursar)->put(route('school.payroll.settings', $this->school), [
        'deduct_paye' => 1, 'deduct_pension' => 1, 'pension_employee_rate' => 8, 'pension_employer_rate' => 10, 'pencom_code' => 'PR0001',
    ])->assertSessionHasNoErrors();

    ($this->practise)(['kind' => 'pension', 'payee' => 'PenCom'])->assertRedirect();
    $filing = inSchool($this->school, fn () => PayrollRemittance::query()->sole());
    expect($filing->status)->toBe(RemittanceStatus::Accepted)
        ->and($filing->reference)->toStartWith('PRACTICE-')
        ->and($filing->amount)->toBe($this->run->pensionTotal())
        ->and($filing->paid_on)->toBeNull();

    // A practice filing never makes a remittance look paid.
    ($this->page)()->assertSee('Nothing was sent.')->assertSee('Record payment')->assertDontSee('Correct this payment');

    $csv = $this->actingAs($this->bursar)->get(route('school.payroll.schedule', [$this->school, $this->run, 'pension']))->streamedContent();
    expect($csv)->toContain('Voluntary')->toContain('PR0001')->toContain('Emeka Okonkwo')->toContain('Amina Yusuf');
});

it('records a real payment for one state and leaves the others due', function () {
    ($this->record)(['kind' => 'paye', 'payee' => 'Kano', 'channel' => 'Remita', 'reference' => '', 'paid_on' => '2026-10-16'])
        ->assertSessionHasErrorsIn('remittance', ['reference', 'paid_on']);

    ($this->record)(['kind' => 'paye', 'payee' => 'Kano', 'channel' => 'Remita', 'reference' => 'RRR-1', 'paid_on' => '2026-10-15'])->assertSessionHasNoErrors();
    ($this->record)(['kind' => 'paye', 'payee' => 'Kano', 'channel' => 'Remita', 'reference' => 'RRR-2', 'paid_on' => '2026-10-15'])->assertSessionHasNoErrors();

    $paid = inSchool($this->school, fn () => PayrollRemittance::query()->sole());
    expect($paid->reference)->toBe('RRR-2')->and($paid->status)->toBe(RemittanceStatus::Paid)->and($paid->is_practice)->toBeFalse();

    ($this->page)()->assertSee('receipt RRR-2')->assertSee('Due 10 Nov 2026');
    $this->travelTo('2026-11-11 09:00:00');
    ($this->page)()->assertSee('Overdue, not recorded as paid');
});

it('refuses filings that are not on the payroll, on a voided run, or from someone without payroll access', function () {
    ($this->record)(['kind' => 'paye', 'payee' => 'Abia', 'channel' => 'Remita', 'reference' => 'X', 'paid_on' => '2026-10-15'])->assertNotFound();
    $this->actingAs(memberOf($this->school, SchoolRole::Teacher))
        ->post(route('school.payroll.remittances.practice', [$this->school, $this->run]), ['kind' => 'pension', 'payee' => 'PenCom'])->assertForbidden();

    config(['taaleem.filing.partner' => 'none']);
    ($this->practise)(['kind' => 'pension', 'payee' => 'PenCom'])->assertNotFound();
    ($this->page)()->assertDontSee('Practice filing');

    config(['taaleem.filing.partner' => 'practice']);
    $this->actingAs($this->bursar)->post(route('school.payroll.void', [$this->school, $this->run]), ['reason' => 'Wrong salaries']);
    ($this->practise)(['kind' => 'pension', 'payee' => 'PenCom'])->assertConflict();
});

it('gives housing fund a due date in the month after a 31-day month', function () {
    expect(PayrollExports::dueDates($this->run)['nhf'])->toBe('30 Nov 2026');
});

it('shows deductions and net pay on the annual return', function () {
    $csv = $this->actingAs($this->bursar)->get(route('school.payroll.annual', [$this->school, 2026]))->streamedContent();
    $line = inSchool($this->school, fn () => $this->run->lines()->where('staff_name', 'Amina Yusuf')->sole());

    expect($csv)->toContain('Total deductions')->toContain('Net pay')
        ->toContain(number_format(($line->gross() - $line->net_pay) / 100, 2, '.', ''))
        ->toContain(number_format($line->net_pay / 100, 2, '.', ''));
});
