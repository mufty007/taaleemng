<?php

use App\Actions\Fees\GenerateInvoices;
use App\Enums\PaymentStatus;
use App\Enums\SchoolRole;
use App\Models\Announcement;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\ClassLevel;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Models\Period;
use App\Models\SchoolSetting;
use App\Models\Score;
use App\Models\Subject;
use App\Models\Term;
use App\Models\TimetableEntry;
use Illuminate\Support\Carbon;

it('names the next day inside a term, not the next weekday after term ends', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    [$firstEnd, $secondStart] = inSchool($school, function () {
        $first = Term::query()->where('sequence', 1)->sole();
        $second = Term::query()->where('sequence', 2)->sole();

        return [$first->ends_on, $second->starts_on];
    });

    $this->travelTo($firstEnd->copy()->addDays(4)->setTime(10, 0));

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('No school today')
        ->assertSee('Next school day is '.$secondStart->format('l j F').'.')
        ->assertDontSee('Wednesday 23 December');
});

it('says the next term has no dates yet when no later term is set', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);

    inSchool($school, function () {
        Term::query()->where('sequence', '>', 1)->update([
            'starts_on' => '2020-01-06',
            'ends_on' => '2020-03-27',
        ]);
    });

    $this->travelTo(inSchool($school, fn () => Term::query()->where('sequence', 1)->sole()->ends_on->copy()->addDays(4)->setTime(10, 0)));

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('The next term has no dates yet.');
});

it('hides today’s lessons outside the term', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $principal = memberOf($school, SchoolRole::Principal);
    $teacher = staffOf($school, SchoolRole::Teacher, ['first_name' => 'Emeka', 'last_name' => 'Okonkwo']);
    enrol($school, 'JSS 1', 'A');
    $this->actingAs($principal)->post(route('school.timetable.periods.defaults', $school));

    inSchool($school, function () use ($teacher) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $maths = $arm->classSubjects()->where('subject_id', Subject::query()->where('code', 'MTH')->value('id'))->sole();
        $maths->update(['teacher_id' => $teacher->id]);
        TimetableEntry::query()->create([
            'day' => 1,
            'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
            'class_arm_id' => $arm->id,
            'class_subject_id' => $maths->id,
        ]);
    });

    $monday = inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::MONDAY));
    $this->travelTo($monday->copy()->setTime(8, 0));
    $this->actingAs($teacher->user)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Today’s lessons')
        ->assertSee('7:50 – 8:30');

    $afterTerm = inSchool($school, fn () => Term::query()->where('sequence', 1)->sole()->ends_on->copy()->next(Carbon::TUESDAY));
    $this->travelTo($afterTerm->setTime(8, 0));
    $this->actingAs($teacher->user)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('No school today')
        ->assertDontSee('7:50 – 8:30');
});

it('lists every clash and uses the new timetable intro', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $principal = memberOf($school, SchoolRole::Principal);
    $teacher = staffOf($school, SchoolRole::Teacher, ['first_name' => 'Sani', 'last_name' => 'Abubakar', 'email' => 'sani@teachers.test']);
    enrol($school, 'JSS 1', 'A');
    $this->actingAs($principal)->post(route('school.timetable.periods.defaults', $school));

    $other = schoolWithStructure(['slug' => 'alnoor', 'name' => 'Al-Noor Islamiyya']);
    $there = staffOf($other, SchoolRole::Teacher, ['first_name' => 'Sani', 'email' => 'sani@teachers.test']);
    enrol($other, 'JSS 1', 'A');
    $this->actingAs(memberOf($other, SchoolRole::Principal))->post(route('school.timetable.periods.defaults', $other));

    inSchool($school, function () use ($teacher) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $maths = $arm->classSubjects()->where('subject_id', Subject::query()->where('code', 'MTH')->value('id'))->sole();
        $maths->update(['teacher_id' => $teacher->id]);

        foreach ([1, 2, 3] as $day) {
            TimetableEntry::query()->create([
                'day' => $day,
                'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
                'class_arm_id' => $arm->id,
                'class_subject_id' => $maths->id,
            ]);
        }
    });

    inSchool($other, function () use ($there) {
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $subject = $arm->classSubjects()->first();
        $subject->update(['teacher_id' => $there->id]);

        foreach ([1, 2, 3] as $day) {
            TimetableEntry::query()->create([
                'day' => $day,
                'period_id' => Period::query()->where('name', 'Period 1')->value('id'),
                'class_arm_id' => $arm->id,
                'class_subject_id' => $subject->id,
            ]);
        }
    });

    $this->actingAs($principal)->get(route('school.timetable.index', $school))
        ->assertOk()
        ->assertSee('Ta’aleem stops new clashes. Old clashes show below.')
        ->assertDontSee('A teacher is never put in two classes at once')
        ->assertSee('3 lessons clash with a teacher’s other school')
        ->assertSee('Monday')
        ->assertSee('Tuesday')
        ->assertSee('Wednesday');
});

it('names staff missing payroll IDs and alerts the school admin', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'state' => 'Lagos']);
    $admin = memberOf($school, SchoolRole::SchoolAdmin, ['name' => 'Ngozi Okafor']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $this->travelTo('2026-10-15 12:00:00');

    staffOf($school, attributes: [
        'first_name' => 'Emeka',
        'last_name' => 'Okonkwo',
        'email' => 'emeka@greenfield.test',
        'basic_salary' => 180_000_00,
        'allowances' => 20_000_00,
        'bank_code' => '044',
        'bank_account_number' => '0123456789',
    ]);

    $this->actingAs($bursar)->post(route('school.payroll.store', $school), ['year' => 2026, 'month' => 10])
        ->assertRedirect();

    $run = inSchool($school, fn () => PayrollRun::query()->sole());

    $this->actingAs($bursar)->get(route('school.payroll.show', [$school, $run]))
        ->assertOk()
        ->assertSee('Emeka Okonkwo has PAYE but no tax ID')
        ->assertSee('A school admin can add them on each staff record');

    $this->actingAs($admin)->get(route('school.announcements.index', $school))
        ->assertOk()
        ->assertSee('Payroll needs staff IDs')
        ->assertSee('Emeka Okonkwo');
});

it('keeps a reversed receipt on the parent list with the date and reason', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA']);
    $bursar = memberOf($school, SchoolRole::Bursar);
    $enrolled = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello']);
    $this->travelTo('2026-11-04 10:00:00');

    inSchool($school, function () {
        $term = Term::current();
        $item = FeeItem::query()->create(['name' => 'Tuition']);
        FeeStructure::query()->create([
            'term_id' => $term->id,
            'class_level_id' => ClassLevel::query()->where('name', 'JSS 1')->value('id'),
            'fee_item_id' => $item->id,
            'amount' => 150_000_00,
        ]);
        app(GenerateInvoices::class)->handle($term);
    });

    $this->actingAs($bursar)->post(route('school.payments.store', [$school, $enrolled->student]), [
        'amount' => '150,000',
        'method' => 'cash',
        'paid_at' => now()->toDateString(),
    ]);

    $payment = inSchool($school, fn () => Payment::query()->sole());

    $this->actingAs($bursar)->post(route('school.payments.reverse', [$school, $payment]), ['reason' => 'Cheque bounced'])
        ->assertSessionHasNoErrors();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Reversed);

    $this->actingAs($enrolled->guardian->user)->get(route('school.portal.child', [$school, $enrolled->student]))
        ->assertOk()
        ->assertSee('Reversed')
        ->assertSee('Cheque bounced')
        ->assertSee('4 Nov 2026');
});

it('shows which students block a final publish when a subject has no score', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $enrolled = enrol($school, 'JSS 1', 'A', ['first_name' => 'Abubakar', 'last_name' => 'Bello']);
    $arm = inSchool($school, fn () => ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole());

    inSchool($school, function () use ($enrolled, $arm) {
        $term = Term::current();
        $subjects = $arm->classSubjects()->with('subject')->get();
        $skip = $subjects->firstWhere('subject.code', 'MTH') ?? $subjects->firstWhere('is_compulsory', true);

        foreach ($subjects as $classSubject) {
            if ($classSubject->is($skip)) {
                continue;
            }

            foreach (AssessmentComponent::query()->get() as $component) {
                Score::query()->create([
                    'term_id' => $term->id,
                    'enrolment_id' => $enrolled->student->currentEnrolment->id,
                    'class_subject_id' => $classSubject->id,
                    'assessment_component_id' => $component->id,
                    'score' => $component->max_score - 5,
                ]);
            }
        }
    });

    $missing = 'Mathematics';

    $this->actingAs($admin)->get(route('school.results.show', [$school, $arm]))
        ->assertOk()
        ->assertSee('These students still block a final publish')
        ->assertSee('Abubakar Bello')
        ->assertSee($missing);

    $this->actingAs($admin)->post(route('school.results.publish', [$school, $arm]))->assertRedirect();

    $this->actingAs($enrolled->guardian->user)->get(route('school.portal.child', [$school, $enrolled->student]))
        ->assertOk()
        ->assertSee('Results so far');
});

it('treats a missing optional subject as complete when every compulsory subject is scored', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $enrolled = enrol($school, 'JSS 1', 'A', ['first_name' => 'Abubakar', 'last_name' => 'Bello', 'religion' => 'Islam']);
    $arm = inSchool($school, fn () => ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole());

    inSchool($school, function () use ($enrolled, $arm) {
        $term = Term::current();

        foreach ($arm->classSubjects()->where('is_compulsory', true)->get() as $classSubject) {
            foreach (AssessmentComponent::query()->get() as $component) {
                Score::query()->create([
                    'term_id' => $term->id,
                    'enrolment_id' => $enrolled->student->currentEnrolment->id,
                    'class_subject_id' => $classSubject->id,
                    'assessment_component_id' => $component->id,
                    'score' => $component->max_score - 5,
                ]);
            }
        }
    });

    $this->actingAs($admin)->get(route('school.results.show', [$school, $arm]))
        ->assertOk()
        ->assertDontSee('These students still block a final publish');

    $this->actingAs($admin)->post(route('school.results.publish', [$school, $arm]))->assertRedirect();

    $this->actingAs($enrolled->guardian->user)->get(route('school.portal.child', [$school, $enrolled->student]))
        ->assertOk()
        ->assertSee('Report card')
        ->assertDontSee('Results so far');
});

it('blocks online fees until the school has a payout account and tells the admin', function () {
    config(['services.paystack.secret_key' => 'sk_test_secret', 'services.paystack.base_url' => 'https://api.paystack.test']);

    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $enrolled = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello']);

    inSchool($school, function () {
        $term = Term::current();
        $item = FeeItem::query()->create(['name' => 'Tuition']);
        FeeStructure::query()->create([
            'term_id' => $term->id,
            'class_level_id' => ClassLevel::query()->where('name', 'JSS 1')->value('id'),
            'fee_item_id' => $item->id,
            'amount' => 150_000_00,
        ]);
        app(GenerateInvoices::class)->handle($term);
        SchoolSetting::store('paystack_subaccount', null);
    });

    $invoice = inSchool($school, fn () => Invoice::query()->sole());

    $this->actingAs($enrolled->guardian->user)->post(route('school.portal.invoices.pay', [$school, $invoice]))
        ->assertRedirect()
        ->assertSessionHas('status', fn (string $status) => str_contains($status, 'payouts'));

    $this->actingAs($admin)->get(route('school.settings.edit', $school))
        ->assertOk()
        ->assertSee('Parents cannot pay online until this school has a payout account');

    $this->actingAs($admin)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Parents cannot pay fees online yet');
});

it('unpins a notice after the date the author sets, defaulting to term end', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $principal = memberOf($school, SchoolRole::Principal);
    $parent = enrol($school, 'JSS 1', 'A')->guardian->user;
    $this->travelTo(inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::MONDAY)->setTime(10, 0)));
    $termEnd = inSchool($school, fn () => Term::current()->ends_on->toDateString());

    $this->actingAs($principal)->post(route('school.announcements.store', $school), [
        'title' => 'Exam timetable is out',
        'body' => 'See the board.',
        'audience' => 'everyone',
        'is_pinned' => '1',
    ])->assertSessionHasNoErrors();

    $notice = inSchool($school, fn () => Announcement::query()->where('title', 'Exam timetable is out')->sole());
    expect($notice->pinned_until?->toDateString())->toBe($termEnd);

    $this->actingAs($parent)->get(route('school.announcements.index', $school))
        ->assertOk()
        ->assertSee('Pinned');

    $this->travelTo(Carbon::parse($termEnd)->addDay()->setTime(10, 0));

    $this->actingAs($parent)->get(route('school.announcements.index', $school))
        ->assertOk()
        ->assertSee('Exam timetable is out')
        ->assertDontSee('Pinned');
});

it('unpins an older notice that had no unpin date once the term has ended', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $parent = enrol($school, 'JSS 1', 'A')->guardian->user;
    $termEnd = inSchool($school, fn () => Term::current()->ends_on);
    $this->travelTo(inSchool($school, fn () => Term::current()->starts_on->copy()->next(Carbon::MONDAY)->setTime(10, 0)));

    inSchool($school, function () {
        Announcement::query()->create([
            'title' => 'Exam timetable is out',
            'body' => 'See the board.',
            'audience' => 'everyone',
            'is_pinned' => true,
            'pinned_until' => null,
            'published_at' => now(),
        ]);
    });

    $this->travelTo($termEnd->copy()->addDay()->setTime(10, 0));

    $this->actingAs($parent)->get(route('school.announcements.index', $school))
        ->assertOk()
        ->assertSee('Exam timetable is out')
        ->assertDontSee('Pinned');
});
