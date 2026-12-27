<?php

use App\Enums\PayrollRunStatus;
use App\Enums\SchoolRole;
use App\Models\PayrollLine;
use App\Models\PayrollRun;
use App\Models\Staff;
use App\Notifications\PayslipMail;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA', 'state' => 'Lagos']);
    $this->bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->travelTo('2026-10-15 12:00:00');

    $this->teacher = staffOf($this->school, attributes: [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'email' => 'emeka@greenfield.test',
        'designation' => 'Mathematics Teacher',
        'basic_salary' => 180_000_00,
        'allowances' => 20_000_00,
        'deductions' => 21_600_00,
        'bank_name' => 'Access Bank',
        'bank_code' => '044',
        'bank_account_name' => 'Emeka Okonkwo',
        'bank_account_number' => '0123456789',
    ]);

    $this->storeKeeper = staffOf($this->school, SchoolRole::StoreKeeper, [
        'first_name' => 'Fatima',
        'last_name' => 'Bello',
        'email' => 'fatima@greenfield.test',
        'designation' => 'Store Keeper',
        'basic_salary' => 120_000_00,
        'allowances' => 0,
        'deductions' => 12_000_00,
    ]);

    staffOf($this->school, attributes: [
        'first_name' => 'Unpaid',
        'last_name' => 'Volunteer',
        'email' => 'volunteer@greenfield.test',
        'designation' => 'Volunteer',
    ]);
});

it('prepares a month’s payroll from staff salaries and prints payslips', function () {
    $this->actingAs($this->bursar)
        ->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10])
        ->assertRedirect();

    $run = inSchool($this->school, fn () => PayrollRun::query()->with('lines')->sole());

    expect($run->year)->toBe(2026)
        ->and($run->month)->toBe(10)
        ->and($run->headcount)->toBe(2)
        ->and($run->status)->toBe(PayrollRunStatus::Prepared)
        ->and($run->net_total)->toBe(238_000_00)
        ->and($run->lines)->toHaveCount(2);

    $line = $run->lines->firstWhere('staff_id', $this->teacher->id);
    expect($line->net_pay)->toBe(146_160_00)
        ->and($line->bank_account_number)->toBe('0123456789');

    $this->actingAs($this->bursar)
        ->get(route('school.payroll.show', [$this->school, $run]))
        ->assertOk()
        ->assertSee('Emeka Okonkwo')
        ->assertSee('₦146,160');

    $this->actingAs($this->bursar)
        ->get(route('school.payroll.payslip', [$this->school, $run, $line]))
        ->assertOk()
        ->assertSee('Payslip')
        ->assertSee('PAYE tax')
        ->assertSee('One hundred and forty-six thousand, one hundred and sixty naira only');

    $this->actingAs($this->bursar)
        ->get(route('school.payroll.sheet', [$this->school, $run]))
        ->assertOk()
        ->assertSee('Payroll sheet');
});

it('refuses a second run for the same month until the first is voided', function () {
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->sole());

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10])
        ->assertSessionHasErrors('month');

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.void', [$this->school, $run]), [])
        ->assertSessionHasErrorsIn('voidPayroll', 'reason');

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.void', [$this->school, $run]), ['reason' => 'Salaries were revised'])
        ->assertRedirect(route('school.payroll.index', $this->school));

    expect($run->fresh()->status)->toBe(PayrollRunStatus::Voided);

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10])
        ->assertRedirect();

    expect(inSchool($this->school, fn () => PayrollRun::query()->whereNull('voided_at')->count()))->toBe(1);
});

it('marks the run and individual lines as paid', function () {
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->with('lines')->sole());
    $line = $run->lines->first();

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.line-paid', [$this->school, $run, $line]))
        ->assertRedirect();

    expect($line->fresh()->isPaid())->toBeTrue()
        ->and($run->fresh()->status)->toBe(PayrollRunStatus::Prepared);

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.paid', [$this->school, $run]))
        ->assertRedirect();

    expect($run->fresh()->status)->toBe(PayrollRunStatus::Paid)
        ->and(inSchool($this->school, fn () => PayrollLine::query()->whereNull('paid_at')->count()))->toBe(0);
});

it('hides payroll from teachers and principals without payroll.manage', function () {
    $teacher = $this->teacher->user;
    $principal = memberOf($this->school, SchoolRole::Principal);

    $this->actingAs($teacher)->get(route('school.payroll.index', $this->school))->assertForbidden();
    $this->actingAs($principal)->get(route('school.payroll.index', $this->school))->assertForbidden();
    $this->actingAs($this->bursar)->get(route('school.payroll.index', $this->school))
        ->assertOk()
        ->assertSee('Prepare payroll')
        ->assertSee('No salary set')
        ->assertSee('Skipped until the school admin sets basic salary in Staff');
});

it('lets an admin set salary details when editing staff', function () {
    $admin = memberOf($this->school);
    $staff = $this->teacher;

    $this->actingAs($admin)
        ->put(route('school.staff.update', [$this->school, $staff]), [
            'title' => 'Mr.',
            'first_name' => 'Emeka',
            'last_name' => 'Okonkwo',
            'gender' => 'male',
            'email' => 'emeka@greenfield.test',
            'phone' => '0803 555 0101',
            'designation' => 'Mathematics Teacher',
            'employment_type' => 'full_time',
            'status' => 'active',
            'role' => 'teacher',
            'basic_salary' => '200,000',
            'housing_allowance' => '80,000',
            'transport_allowance' => '40,000',
            'allowances' => '25,000',
            'deductions' => '24,000',
            'annual_rent' => '900,000',
            'tax_id' => ' 23456789-0001 ',
            'pays_pension' => '1',
            'pension_pin' => 'pen 100123456789',
            'pension_administrator' => 'Stanbic IBTC Pension Managers',
            'pays_nhf' => '1',
            'nhf_number' => 'NHF-0042',
            'bank_code' => '058',
            'bank_account_name' => 'Emeka Okonkwo',
            'bank_account_number' => '0011223344',
        ])
        ->assertRedirect(route('school.staff.show', [$this->school, $staff]));

    $staff->refresh();
    expect($staff->basic_salary)->toBe(200_000_00)
        ->and($staff->housing_allowance)->toBe(80_000_00)
        ->and($staff->transport_allowance)->toBe(40_000_00)
        ->and($staff->allowances)->toBe(25_000_00)
        ->and($staff->annual_rent)->toBe(900_000_00)
        ->and($staff->tax_id)->toBe('23456789-0001')
        ->and($staff->pension_pin)->toBe('PEN100123456789')
        ->and($staff->pays_nhf)->toBeTrue()
        ->and($staff->bank_code)->toBe('058')
        ->and($staff->bank_name)->toBe('Guaranty Trust Bank');

    $this->actingAs($admin)->get(route('school.staff.show', [$this->school, $staff]))
        ->assertOk()
        ->assertSee('Pay each month')
        ->assertSee('National Housing Fund')
        ->assertSee('PEN100123456789');
});

it('checks RSA PINs and account numbers on the staff form', function () {
    $admin = memberOf($this->school);

    $this->actingAs($admin)
        ->put(route('school.staff.update', [$this->school, $this->teacher]), [
            'first_name' => 'Emeka',
            'last_name' => 'Okonkwo',
            'gender' => 'male',
            'email' => 'emeka@greenfield.test',
            'designation' => 'Mathematics Teacher',
            'employment_type' => 'full_time',
            'status' => 'active',
            'role' => 'teacher',
            'basic_salary' => '200,000',
            'pension_pin' => 'PEN12345',
            'bank_code' => '999',
            'bank_account_number' => '12345',
        ])
        ->assertSessionHasErrors(['pension_pin', 'bank_code', 'bank_account_number']);
});

it('deducts PAYE and pension, and lists what to remit with schedules', function () {
    inSchool($this->school, fn () => $this->storeKeeper->update(['pays_nhf' => true, 'tax_id' => '1234567890', 'pension_pin' => 'PEN100000000001', 'pension_administrator' => 'Premium Pension']));

    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->with('lines')->sole());
    $teacher = $run->lines->firstWhere('staff_id', $this->teacher->id);
    $storeKeeper = $run->lines->firstWhere('staff_id', $this->storeKeeper->id);

    // Teacher: ₦200,000 gross; 8% pension on ₦180,000 basic; PAYE on the rest.
    expect($teacher->paye)->toBe(17_840_00)
        ->and($teacher->pension_employee)->toBe(14_400_00)
        ->and($teacher->pension_employer)->toBe(18_000_00)
        ->and($teacher->other_deductions)->toBe(21_600_00)
        ->and($teacher->deductions)->toBe(53_840_00)
        ->and($storeKeeper->nhf)->toBe(3_000_00)
        ->and($storeKeeper->pension_pin)->toBe('PEN100000000001')
        ->and($run->paye_total)->toBe($teacher->paye + $storeKeeper->paye)
        ->and($run->pension_employer_total)->toBe(18_000_00 + 12_000_00)
        ->and($run->nhf_total)->toBe(3_000_00);

    $this->actingAs($this->bursar)->get(route('school.payroll.show', [$this->school, $run]))
        ->assertOk()
        ->assertSee('Remittances')
        ->assertSee('Lagos State Internal Revenue Service')
        ->assertSee('Federal Mortgage Bank of Nigeria')
        ->assertSee('Emeka Okonkwo has PAYE but no tax ID');

    $paye = $this->actingAs($this->bursar)->get(route('school.payroll.schedule', [$this->school, $run, 'paye']))
        ->assertOk()->assertDownload('paye-schedule-2026-10.csv')->streamedContent();
    expect($paye)->toContain('"Emeka Okonkwo",,,,200000.00,14400.00,0.00,0.00,185600.00,17840.00')
        ->toContain(',1234567890,');

    $pension = $this->actingAs($this->bursar)->get(route('school.payroll.schedule', [$this->school, $run, 'pension']))
        ->assertOk()->streamedContent();
    expect($pension)->toContain('PEN100000000001,"Premium Pension",120000.00,9600.00,12000.00,0.00,21600.00')
        ->toContain('Total,,,300000.00,24000.00,30000.00,0.00,54000.00');

    $nhf = $this->actingAs($this->bursar)->get(route('school.payroll.schedule', [$this->school, $run, 'nhf']))
        ->assertOk()->streamedContent();
    expect($nhf)->toContain('120000.00,3000.00')->not->toContain('Emeka');

    $this->actingAs($this->bursar)->get(route('school.payroll.schedule', [$this->school, $run, 'itf']))->assertNotFound();
});

it('downloads a bank payment file of net pay', function () {
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->sole());

    $this->actingAs($this->bursar)->get(route('school.payroll.show', [$this->school, $run]))
        ->assertSee('Bank payment file')
        ->assertSee('Fatima Bello has no bank or account number');

    $file = $this->actingAs($this->bursar)->get(route('school.payroll.bank-file', [$this->school, $run]))
        ->assertOk()
        ->assertDownload('bank-payments-2026-10.csv')
        ->streamedContent();

    expect($file)->toContain('S/N,"Beneficiary name","Account number",Bank,"Bank code","Amount (NGN)",Narration')
        ->toContain('1,"Emeka Okonkwo",0123456789,"Access Bank",044,146160.00,"Salary October 2026 GFA"')
        ->toContain(',Total,,,,146160.00,')
        ->not->toContain('Fatima');

    $this->actingAs($this->teacher->user)->get(route('school.payroll.bank-file', [$this->school, $run]))->assertForbidden();
});

it('lets the bursar switch deductions and pension rates for the next payroll', function () {
    $this->actingAs($this->bursar)
        ->put(route('school.payroll.settings', $this->school), ['deduct_pension' => '1', 'pension_employee_rate' => '7', 'pension_employer_rate' => '10'])
        ->assertSessionHasErrorsIn('payrollSettings', 'pension_employee_rate');

    $this->actingAs($this->bursar)
        ->put(route('school.payroll.settings', $this->school), ['deduct_pension' => '1', 'pension_employee_rate' => '10', 'pension_employer_rate' => '12.5'])
        ->assertSessionHasNoErrors();

    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $line = inSchool($this->school, fn () => PayrollLine::query()->where('staff_id', $this->teacher->id)->sole());

    expect($line->paye)->toBe(0)
        ->and($line->pension_employee)->toBe(18_000_00)
        ->and($line->pension_employer)->toBe(22_500_00)
        ->and($line->net_pay)->toBe(200_000_00 - 18_000_00 - 21_600_00);

    $this->actingAs($this->bursar)->get(route('school.payroll.index', $this->school))
        ->assertSee('Pension 10% + 12.5% from the school');
});

it('needs at least one staff member with a salary before preparing payroll', function () {
    inSchool($this->school, fn () => Staff::query()->update(['basic_salary' => null, 'allowances' => 0, 'deductions' => 0]));

    $this->actingAs($this->bursar)
        ->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 11])
        ->assertSessionHasErrors('month');
});

it('downloads payslips as PDF files, one or the whole month', function () {
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->with('lines')->sole());
    $line = $run->lines->firstWhere('staff_id', $this->teacher->id);

    $one = $this->actingAs($this->bursar)->get(route('school.payroll.payslip.pdf', [$this->school, $run, $line]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertDownload('payslip-october-2026-emeka-okonkwo.pdf');
    expect(substr($one->getContent(), 0, 5))->toBe('%PDF-');

    $all = $this->actingAs($this->bursar)->get(route('school.payroll.pdf', [$this->school, $run]))
        ->assertOk()
        ->assertDownload('payslips-october-2026.pdf');
    expect(substr($all->getContent(), 0, 5))->toBe('%PDF-')
        ->and(strlen($all->getContent()))->toBeGreaterThan(strlen($one->getContent()));

    $this->actingAs($this->teacher->user)->get(route('school.payroll.pdf', [$this->school, $run]))->assertForbidden();
});

it('shows staff their own payslips once they are paid', function () {
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->with('lines')->sole());
    $mine = $run->lines->firstWhere('staff_id', $this->teacher->id);
    $theirs = $run->lines->firstWhere('staff_id', $this->storeKeeper->id);

    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.index', $this->school))
        ->assertOk()->assertSee('No payslips yet');
    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.pdf', [$this->school, $mine]))->assertNotFound();

    $this->actingAs($this->bursar)->post(route('school.payroll.paid', [$this->school, $run]));

    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.index', $this->school))
        ->assertOk()->assertSee('October 2026')->assertSee('₦146,160');
    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.show', [$this->school, $mine]))
        ->assertOk()->assertSee('Download PDF');
    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.pdf', [$this->school, $mine]))
        ->assertOk()->assertHeader('Content-Type', 'application/pdf');

    // Nobody sees a colleague's payslip, and a voided month disappears.
    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.pdf', [$this->school, $theirs]))->assertNotFound();
    inSchool($this->school, fn () => $run->update(['status' => PayrollRunStatus::Voided, 'voided_at' => now()]));
    $this->actingAs($this->teacher->user)->get(route('school.my-payslips.show', [$this->school, $mine]))->assertNotFound();
});

it('emails each member of staff their payslip as a PDF', function () {
    Notification::fake();
    $this->actingAs($this->bursar)->post(route('school.payroll.store', $this->school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($this->school, fn () => PayrollRun::query()->sole());

    $this->actingAs($this->bursar)->post(route('school.payroll.email', [$this->school, $run]))
        ->assertRedirect()->assertSessionHas('status', '2 payslips are on their way by email.');

    Notification::assertSentOnDemand(PayslipMail::class, function (PayslipMail $mail, array $channels, AnonymousNotifiable $notifiable) {
        $message = $mail->toMail($notifiable);

        return array_key_exists('emeka@greenfield.test', $notifiable->routes['mail'])
            && $mail->month === 'October 2026'
            && str_starts_with($mail->pdf, '%PDF-')
            && $message->rawAttachments[0]['name'] === 'payslip-october-2026-emeka-okonkwo.pdf';
    });
    Notification::assertSentOnDemandTimes(PayslipMail::class, 2);

    expect(inSchool($this->school, fn () => PayrollLine::query()->whereNotNull('emailed_at')->count()))->toBe(2);
});
