<?php

use App\Enums\AttendanceStatus;
use App\Enums\Plan;
use App\Enums\SchoolInvoiceStatus;
use App\Enums\SchoolRole;
use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\SchoolAddon;
use App\Models\SchoolInvoice;
use App\Models\Term;
use App\Support\Dashboard\SchoolPulse;
use Illuminate\Support\Carbon;

it('bills Growth at 95,000 a term and lists hostel and bus add-ons on the overdue invoice', function () {
    config([
        'taaleem.plans.standard.flat_termly' => '95000',
        'taaleem.addons.hostel.monthly' => '5000',
        'taaleem.addons.transport.monthly' => '5000',
        'services.paystack.secret_key' => null,
    ]);

    $school = schoolWithStructure(['slug' => 'greenfield', 'plan' => Plan::Standard, 'billing_model' => 'flat', 'billing_cycle' => 'termly']);
    $admin = memberOf($school, SchoolRole::SchoolAdmin);
    $teacher = memberOf($school, SchoolRole::Teacher);
    enrol($school, 'JSS 1', 'A');

    SchoolAddon::query()->create(['school_id' => $school->id, 'module' => 'hostel', 'active_until' => today()->addYear(), 'renews' => true]);
    SchoolAddon::query()->create(['school_id' => $school->id, 'module' => 'transport', 'active_until' => today()->addYear(), 'renews' => true]);

    $this->actingAs($admin)->post(route('school.settings.subscription.checkout', $school), [
        'plan' => 'standard',
        'billing_model' => 'flat',
        'billing_cycle' => 'termly',
    ])->assertRedirect();

    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->amount)->toBe(135_000_00)
        ->and(collect($invoice->items())->pluck('amount')->all())->toBe([95_000_00, 20_000_00, 20_000_00]);

    $invoice->update(['due_on' => today()->subDay()]);

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Your Ta’aleem invoice '.$invoice->number.' is overdue')
        ->assertSee('₦95,000 Growth plan')
        ->assertSee('₦20,000 Hostels')
        ->assertSee('₦20,000 School bus');

    $this->actingAs($admin)->get(route('school.settings.edit', $school))
        ->assertOk()
        ->assertSee('Hostels add-on')
        ->assertSee('School bus add-on')
        ->assertSee('₦95,000');

    $this->actingAs($admin)->get(route('school.settings.subscription.invoice', [$school, $invoice]))
        ->assertOk()
        ->assertSee('Ta’aleem Growth plan')
        ->assertSee('Hostels add-on')
        ->assertSee('School bus add-on')
        ->assertSee('₦95,000')
        ->assertSee('₦135,000');

    $this->actingAs($teacher)->get(route('school.settings.subscription.invoice', [$school, $invoice]))->assertForbidden();
});

it('bills a Growth plan invoice with no add-ons at 95,000 a term', function () {
    config([
        'taaleem.plans.standard.flat_termly' => '95000',
        'services.paystack.secret_key' => null,
    ]);

    $school = schoolWithStructure(['slug' => 'greenfield', 'plan' => Plan::Standard, 'billing_model' => 'flat', 'billing_cycle' => 'termly']);
    $admin = memberOf($school);
    enrol($school, 'JSS 1', 'A');

    $this->actingAs($admin)->post(route('school.settings.subscription.checkout', $school), [
        'plan' => 'standard',
        'billing_model' => 'flat',
        'billing_cycle' => 'termly',
    ])->assertRedirect();

    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->amount)->toBe(95_000_00)
        ->and($invoice->coversPlan())->toBeTrue();

    $invoice->update(['due_on' => today()->subDay()]);

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('₦95,000 for Growth plan')
        ->assertDontSee('₦135,000');
});

it('lists the Growth fee and add-ons when an older invoice stored only the 135,000 total', function () {
    config([
        'taaleem.plans.standard.flat_termly' => '95000',
        'taaleem.addons.hostel.monthly' => '5000',
        'taaleem.addons.transport.monthly' => '5000',
    ]);

    $school = schoolWithStructure(['slug' => 'greenfield', 'plan' => Plan::Standard, 'billing_model' => 'flat', 'billing_cycle' => 'termly']);
    $admin = memberOf($school);
    SchoolAddon::query()->create(['school_id' => $school->id, 'module' => 'hostel', 'active_until' => today()->addYear(), 'renews' => true]);
    SchoolAddon::query()->create(['school_id' => $school->id, 'module' => 'transport', 'active_until' => today()->addYear(), 'renews' => true]);

    $invoice = SchoolInvoice::query()->create([
        'school_id' => $school->id,
        'number' => 'TAL-2026-0002',
        'period' => 'Growth plan · First Term 2026/2027',
        'plan' => Plan::Standard,
        'billing_model' => 'flat',
        'billing_cycle' => 'termly',
        'students' => 1,
        'unit_price' => 135_000_00,
        'amount' => 135_000_00,
        'status' => SchoolInvoiceStatus::Sent,
        'issued_on' => today()->subDays(20),
        'due_on' => today()->subDay(),
    ]);

    expect(collect($invoice->items())->pluck('amount')->all())->toBe([95_000_00, 20_000_00, 20_000_00]);

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('₦95,000 Growth plan')
        ->assertSee('₦20,000 Hostels')
        ->assertSee('₦20,000 School bus');
});

it('hides another school’s Ta’aleem invoice', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $other = schoolWithStructure(['slug' => 'alnoor']);
    $invoice = SchoolInvoice::query()->create([
        'school_id' => $other->id,
        'number' => 'TAL-2026-0099',
        'period' => 'First Term',
        'students' => 1,
        'unit_price' => 95_000_00,
        'amount' => 95_000_00,
        'status' => SchoolInvoiceStatus::Sent,
        'issued_on' => today(),
        'due_on' => today()->addWeek(),
    ]);

    $this->actingAs($admin)->get(route('school.settings.subscription.invoice', [$school, $invoice]))->assertNotFound();
});

it('counts in-school figures only from classes that took a register and shows how many took one', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $principal = memberOf($school, SchoolRole::Principal);
    $jss1 = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;
    enrol($school, 'JSS 2', 'A', ['first_name' => 'Chidi', 'last_name' => 'Okafor']);

    [$term, $day, $arm] = inSchool($school, function () {
        $term = Term::current();

        return [$term, $term->starts_on->copy()->next(Carbon::TUESDAY), ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole()];
    });

    $this->travelTo($day->copy()->setTime(10, 0));

    inSchool($school, function () use ($term, $day, $arm, $jss1, $principal) {
        AttendanceRecord::query()->create([
            'term_id' => $term->id,
            'class_arm_id' => $arm->id,
            'enrolment_id' => $jss1->currentEnrolment->id,
            'date' => $day,
            'status' => AttendanceStatus::Present,
            'recorded_by' => $principal->id,
        ]);
    });

    $trend = inSchool($school, fn () => (new SchoolPulse($term->academicSession, $term))->attendanceTrend());
    expect($trend)->toHaveCount(1)
        ->and($trend[0]['rate'])->toBe(100)
        ->and($trend[0]['taken'])->toBe(1)
        ->and($trend[0]['classes'])->toBe(2);

    $this->actingAs($principal)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Each figure counts only classes that took a register.')
        ->assertSee('1 of 2 classes took a register')
        ->assertSee('1/2');
});
