<?php

use App\Enums\SchoolRole;
use App\Models\AcademicSession;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\ClassLevel;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Score;
use App\Models\Term;
use App\Support\Dashboard\SchoolPulse;
use App\Support\Finance\CashflowPeriod;

it('counts a class subject as scored only when every CA and exam score is in', function () {
    $school = schoolWithStructure();
    $student = enrol($school, 'JSS 1', 'A')->student;

    $results = inSchool($school, function () use ($student) {
        $term = Term::current();
        $enrolment = $student->currentEnrolment;
        $arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $components = AssessmentComponent::query()->orderBy('position')->get();
        $classSubjects = $arm->classSubjects()->get();

        // Both CAs in for every subject, the exam in for one subject only.
        foreach ($classSubjects as $index => $classSubject) {
            foreach ($components as $component) {
                if ($component->short_name === 'Exam' && $index > 0) {
                    continue;
                }

                Score::query()->create(['term_id' => $term->id, 'enrolment_id' => $enrolment->id, 'class_subject_id' => $classSubject->id, 'assessment_component_id' => $component->id, 'score' => 10]);
            }
        }

        return [
            'pulse' => (new SchoolPulse(AcademicSession::current(), $term))->results(),
            'subjects' => $classSubjects->count(),
            'components' => $components->count(),
        ];
    });

    $expected = $results['subjects'] * $results['components'];
    $entered = $results['subjects'] * 2 + 1;

    expect($results['pulse']['scored'])->toBe(1)
        ->and($results['pulse']['unscored'])->toHaveCount($results['subjects'] - 1)
        ->and($results['pulse']['rate'])->toBe((int) floor($entered / $expected * 100))
        ->and($results['pulse']['rate'])->toBeLessThan(100);
});

it('shows the same fees collected this term as the Cashflow page, and a method split that adds up to it', function () {
    $school = schoolWithStructure();
    $bursar = memberOf($school, SchoolRole::Bursar);
    $student = enrol($school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;

    $term = inSchool($school, function () {
        $term = Term::current();
        $tuition = FeeItem::query()->create(['name' => 'Tuition', 'position' => 1]);
        FeeStructure::query()->create(['term_id' => $term->id, 'class_level_id' => ClassLevel::query()->where('name', 'JSS 1')->value('id'), 'fee_item_id' => $tuition->id, 'amount' => 100_000_00]);

        return $term;
    });

    $this->travelTo($term->starts_on->copy()->addWeeks(3));
    $this->actingAs($bursar)->post(route('school.invoices.generate', $school), ['term_id' => $term->id])->assertSessionHasNoErrors();

    // One payment in the holiday before the term, one during it.
    $pay = fn (string $amount, string $method, string $date) => $this->actingAs($bursar)->post(route('school.payments.store', [$school, $student]), [
        'amount' => $amount, 'method' => $method, 'paid_at' => $date, 'reference' => 'REF-'.$amount,
    ])->assertSessionHasNoErrors();
    $pay('30000', 'transfer', $term->starts_on->copy()->subWeek()->toDateString());
    $pay('20000', 'cash', $term->starts_on->copy()->addWeek()->toDateString());

    [$fees, $cashflowIncome] = inSchool($school, fn () => [
        (new SchoolPulse(AcademicSession::current(), $term))->fees(),
        CashflowPeriod::forTerm($term)->income(),
    ]);

    expect($fees['collected'])->toBe(50_000_00)
        ->and($fees['collected'])->toBe($cashflowIncome)
        ->and(array_sum($fees['methods']))->toBe($fees['collected'])
        ->and($fees['paid'])->toBe(50_000_00)
        ->and($fees['rate'])->toBe(50);

    $this->actingAs(memberOf($school, SchoolRole::Principal))->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('₦50,000')
        ->assertSee('50% of this term’s ₦100,000 in bills paid');
});
