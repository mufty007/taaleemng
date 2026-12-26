<?php

use App\Enums\SchoolRole;
use App\Models\PayrollRun;
use App\Models\Student;

it('saves a staff NIN and state of residence', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $staff = staffOf($school, attributes: ['first_name' => 'Emeka', 'last_name' => 'Okonkwo', 'email' => 'emeka@greenfield.test']);

    $this->actingAs($admin)->put(route('school.staff.update', [$school, $staff]), [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'gender' => 'male',
        'email' => 'emeka@greenfield.test',
        'designation' => 'Mathematics Teacher',
        'employment_type' => 'full_time',
        'status' => 'active',
        'role' => 'teacher',
        'nin' => '12345678901',
        'state_of_residence' => 'Kano',
    ])->assertSessionHasNoErrors();

    expect($staff->fresh()->nin)->toBe('12345678901')
        ->and($staff->fresh()->state_of_residence)->toBe('Kano');

    $this->actingAs($admin)->get(route('school.staff.show', [$school, $staff]))
        ->assertOk()
        ->assertSee('12345678901')
        ->assertSee('Kano');
});

it('splits PAYE by state of residence and downloads one pension file for each administrator', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'state' => 'Lagos']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $this->travelTo('2026-10-15 12:00:00');

    staffOf($school, attributes: [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'email' => 'emeka@greenfield.test',
        'basic_salary' => 180_000_00,
        'allowances' => 20_000_00,
        'pays_pension' => true,
        'pension_administrator' => 'Premium Pension',
        'pension_pin' => 'PEN100000000001',
        'nin' => '12345678901',
        'tax_id' => 'TIN001',
        'state_of_residence' => 'Kano',
        'bank_code' => '044',
        'bank_account_number' => '0123456789',
    ]);
    staffOf($school, attributes: [
        'first_name' => 'Amina',
        'last_name' => 'Yusuf',
        'email' => 'amina.staff@greenfield.test',
        'basic_salary' => 150_000_00,
        'pays_pension' => true,
        'pension_administrator' => 'Stanbic IBTC Pension Managers',
        'pension_pin' => 'PEN100000000002',
        'nin' => '10987654321',
        'tax_id' => 'TIN002',
        'state_of_residence' => 'Lagos',
        'bank_code' => '044',
        'bank_account_number' => '0123456788',
    ]);

    $this->actingAs($bursar)->post(route('school.payroll.store', $school), ['year' => 2026, 'month' => 10]);
    $run = inSchool($school, fn () => PayrollRun::query()->sole());

    $this->actingAs($bursar)->get(route('school.payroll.show', [$school, $run]))
        ->assertOk()
        ->assertSee('Due 10 Nov 2026')
        ->assertSee('Kano State Internal Revenue Service')
        ->assertSee('Lagos State Internal Revenue Service')
        ->assertSee('Premium Pension')
        ->assertSee('Stanbic IBTC Pension Managers');

    $kano = $this->actingAs($bursar)->get(route('school.payroll.schedule', [$school, $run, 'paye', 'state' => 'Kano']))
        ->assertOk()->assertDownload('paye-kano-2026-10.csv')->streamedContent();
    expect($kano)->toContain('Emeka Okonkwo')->not->toContain('Amina Yusuf');

    $premium = $this->actingAs($bursar)->get(route('school.payroll.schedule', [$school, $run, 'pension', 'pfa' => 'Premium Pension']))
        ->assertOk()->assertDownload('pension-premium-pension-2026-10.csv')->streamedContent();
    expect($premium)->toContain('Emeka Okonkwo')->not->toContain('Amina Yusuf');
});

it('downloads the annual PAYE return for the year', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'state' => 'Lagos']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $this->travelTo('2026-10-15 12:00:00');

    staffOf($school, attributes: [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'email' => 'emeka@greenfield.test',
        'basic_salary' => 180_000_00,
        'allowances' => 20_000_00,
        'nin' => '12345678901',
        'tax_id' => 'TIN001',
        'state_of_residence' => 'Kano',
        'bank_code' => '044',
        'bank_account_number' => '0123456789',
    ]);

    $this->actingAs($bursar)->post(route('school.payroll.store', $school), ['year' => 2026, 'month' => 10]);

    $this->actingAs($bursar)->get(route('school.payroll.index', $school))
        ->assertOk()
        ->assertSee('Annual PAYE return')
        ->assertSee('31 January 2027');

    $file = $this->actingAs($bursar)->get(route('school.payroll.annual', [$school, 2026]))
        ->assertOk()->assertDownload('annual-paye-2026.csv')->streamedContent();

    expect($file)->toContain('Emeka Okonkwo')
        ->toContain('12345678901')
        ->toContain('Kano');
});

it('shows the school census with the DNEMIS code and learner LIN', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $head = memberOf($school, SchoolRole::HeadTeacher);
    $student = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;

    $this->actingAs($admin)->put(route('school.profile.update', $school), [
        'name' => $school->name,
        'dnemis_code' => 'FCT-001',
    ])->assertSessionHasNoErrors();

    $this->actingAs($admin)->put(route('school.students.update', [$school, $student]), [
        'first_name' => 'Aisha',
        'last_name' => 'Bello',
        'gender' => 'female',
        'status' => 'active',
        'lin' => 'LIN-1001',
    ])->assertSessionHasNoErrors();

    expect($school->fresh()->dnemis_code)->toBe('FCT-001')
        ->and(inSchool($school, fn () => Student::query()->sole()->lin))->toBe('LIN-1001');

    $this->actingAs($head)->get(route('school.reports.show', [$school, 'census']))
        ->assertOk()
        ->assertSee('School census')
        ->assertSee('FCT-001')
        ->assertSee('With a LIN');

    $csv = $this->actingAs($head)->get(route('school.reports.show', [$school, 'census', 'export' => 'csv']))
        ->assertOk()->streamedContent();
    expect($csv)->toContain('FCT-001')->toContain('LIN-1001')->toContain('Aisha');

    $this->actingAs(memberOf($school, SchoolRole::Teacher))->get(route('school.reports.show', [$school, 'census']))
        ->assertForbidden();
});

it('puts IDs added after payroll was prepared on that month’s schedules and the annual return', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'state' => 'FCT']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $this->travelTo('2026-11-25 12:00:00');

    $staff = staffOf($school, attributes: [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'email' => 'emeka@greenfield.test',
        'basic_salary' => 180_000_00,
        'allowances' => 20_000_00,
        'pays_pension' => true,
    ]);

    $this->actingAs($bursar)->post(route('school.payroll.store', $school), ['year' => 2026, 'month' => 11]);
    $run = inSchool($school, fn () => PayrollRun::query()->sole());

    $this->actingAs($bursar)->get(route('school.payroll.show', [$school, $run]))
        ->assertSee('Emeka Okonkwo has PAYE but no tax ID')
        ->assertSee('the FCT Internal Revenue Service');

    inSchool($school, fn () => $staff->update([
        'tax_id' => 'TIN001', 'nin' => '12345678901', 'state_of_residence' => 'Nasarawa',
        'pension_pin' => 'PEN100000000001', 'pension_administrator' => 'Premium Pension',
    ]));

    $this->actingAs($bursar)->get(route('school.payroll.show', [$school, $run]))
        ->assertDontSee('Emeka Okonkwo has PAYE but no tax ID')
        ->assertDontSee('has pension but no RSA PIN')
        ->assertSee('Nasarawa State Internal Revenue Service')
        ->assertSee('Premium Pension');

    $file = $this->actingAs($bursar)->get(route('school.payroll.annual', [$school, 2026]))->assertOk()->streamedContent();
    expect($file)->toContain('TIN001')->toContain('12345678901')->toContain('Nasarawa')
        ->and(inSchool($school, fn () => $run->lines()->sole()->tax_id))->toBeNull();
});
