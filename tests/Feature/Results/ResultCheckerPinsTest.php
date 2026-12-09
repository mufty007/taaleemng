<?php

use App\Enums\SchoolRole;
use App\Models\AssessmentComponent;
use App\Models\ClassArm;
use App\Models\ResultPin;
use App\Models\Score;
use App\Models\Term;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'short_code' => 'GFA']);
    $this->bursar = memberOf($this->school, SchoolRole::Bursar);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'])->student;
    $this->musa = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Musa', 'last_name' => 'Yakubu'])->student;

    inSchool($this->school, function () {
        $this->arm = ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole();
        $this->term = Term::current();
        $classSubject = $this->arm->classSubjects()->first();

        foreach ([$this->aisha, $this->musa] as $student) {
            foreach (AssessmentComponent::query()->get() as $component) {
                Score::query()->create([
                    'term_id' => $this->term->id,
                    'enrolment_id' => $student->currentEnrolment->id,
                    'class_subject_id' => $classSubject->id,
                    'assessment_component_id' => $component->id,
                    'score' => $component->max_score - 5,
                ]);
            }
        }
    });

    /** Make PINs as the bursar and return them, oldest first. */
    $this->makePins = function (int $count = 1, int $maxUses = 3, ?int $termId = null) {
        $this->actingAs($this->bursar)
            ->post(route('school.result-pins.store', $this->school), ['count' => $count, 'max_uses' => $maxUses, 'term_id' => $termId])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('school.result-pins.index', $this->school));

        return inSchool($this->school, fn () => ResultPin::query()->orderBy('serial')->get());
    };

    $this->check = fn (string $admissionNo, string $pin, ?int $termId = null) => $this->post(route('results.check.submit', $this->school), [
        'admission_no' => $admissionNo,
        'pin' => $pin,
        'term_id' => $termId ?? $this->term->id,
    ]);

    $this->publish = fn () => $this->actingAs(memberOf($this->school))->post(route('school.results.publish', [$this->school, $this->arm]))->assertRedirect();
});

it('makes a batch of numbered PIN cards, keeps the PINs encrypted and prints them', function () {
    $pins = ($this->makePins)(3);
    ($this->makePins)(2);
    $all = inSchool($this->school, fn () => ResultPin::query()->orderBy('serial')->get());

    expect($pins)->toHaveCount(3)
        ->and($all->pluck('serial')->all())->toBe(['GFA-000001', 'GFA-000002', 'GFA-000003', 'GFA-000004', 'GFA-000005'])
        ->and($all->pluck('batch')->unique())->toHaveCount(2)
        ->and($pins[0]->pin)->toMatch('/^\d{12}$/')
        ->and($pins[0]->pin_hash)->toBe(ResultPin::hashOf($pins[0]->pin));

    $stored = DB::table('result_pins')->where('id', $pins[0]->id)->value('pin');
    expect($stored)->not->toContain($pins[0]->pin);

    $this->actingAs($this->bursar)->get(route('school.result-pins.index', $this->school))->assertOk()->assertSee($pins[0]->batch);
    $this->actingAs($this->bursar)->get(route('school.result-pins.print', [$this->school, 'batch' => $pins[0]->batch]))
        ->assertOk()
        ->assertSee('GFA-000001')
        ->assertSee($pins[0]->formattedPin())
        ->assertDontSee('GFA-000004');
});

it('keeps PIN cards to staff who manage them', function () {
    $teacher = staffOf($this->school)->user;

    $this->actingAs($teacher)->get(route('school.result-pins.index', $this->school))->assertForbidden();
    $this->actingAs($teacher)->post(route('school.result-pins.store', $this->school), ['count' => 5, 'max_uses' => 3])->assertForbidden();
});

it('opens a published report card with a PIN and ties the PIN to that student', function () {
    [$pin] = ($this->makePins)(1, 2);
    ($this->publish)();

    $response = ($this->check)($this->aisha->admission_no, $pin->formattedPin())->assertSessionHasNoErrors();

    expect($response->headers->get('Location'))->toContain('/report/greenfield/'.$this->aisha->ulid.'/'.$this->term->id)->toContain('signature=');
    $this->get($response->headers->get('Location'))->assertOk()->assertSee('Aisha');

    $pin->refresh();
    expect($pin->student_id)->toBe($this->aisha->id)
        ->and($pin->uses)->toBe(1)
        ->and($pin->first_used_at)->not->toBeNull();

    ($this->check)($this->musa->admission_no, $pin->pin)->assertSessionHasErrors(['pin' => 'This PIN has already been used for another student.']);
    ($this->check)($this->aisha->admission_no, $pin->pin)->assertSessionHasNoErrors();
    ($this->check)($this->aisha->admission_no, $pin->pin)->assertSessionHasErrors(['pin' => 'This PIN has been used 2 times, which is all it allows. Buy a new card from the school.']);

    expect($pin->fresh()->uses)->toBe(2);
});

it('does not use up a PIN while results are unpublished', function () {
    [$pin] = ($this->makePins)();

    ($this->check)($this->aisha->admission_no, $pin->pin)->assertSessionHasErrors(['term_id']);

    $pin->refresh();
    expect($pin->uses)->toBe(0)->and($pin->student_id)->toBeNull();
});

it('turns away wrong, voided and other-term PINs without saying which part was wrong', function () {
    $nextTerm = inSchool($this->school, fn () => Term::query()->whereKeyNot($this->term->id)->firstOrFail());
    [$anyTerm, $toVoid] = ($this->makePins)(2);
    [, , $otherTerm] = ($this->makePins)(1, 3, $nextTerm->id);
    ($this->publish)();
    $mismatch = 'That admission number and PIN don’t match our records. Check both and try again.';

    ($this->check)($this->aisha->admission_no, '000000000000')->assertSessionHasErrors(['pin' => $mismatch]);
    ($this->check)('GFA/NOPE/999', $anyTerm->pin)->assertSessionHasErrors(['pin' => $mismatch]);

    $this->actingAs($this->bursar)->post(route('school.result-pins.void', [$this->school, $toVoid]))->assertSessionHas('status');
    auth()->logout();
    ($this->check)($this->aisha->admission_no, $toVoid->pin)->assertSessionHasErrors(['pin' => $mismatch]);

    ($this->check)($this->aisha->admission_no, $otherTerm->pin)->assertSessionHasErrors(['pin']);
    expect(session('errors')->first('pin'))->toStartWith('This PIN is for '.$nextTerm->name);
});

it('does not accept another school’s PIN', function () {
    $other = schoolWithStructure(['slug' => 'other', 'short_code' => 'OTH']);
    $otherBursar = memberOf($other, SchoolRole::Bursar);
    $this->actingAs($otherBursar)->post(route('school.result-pins.store', $other), ['count' => 1, 'max_uses' => 3])->assertSessionHasNoErrors();
    $foreign = inSchool($other, fn () => ResultPin::query()->sole());
    ($this->publish)();
    auth()->logout();

    ($this->check)($this->aisha->admission_no, $foreign->pin)->assertSessionHasErrors(['pin']);
    $this->actingAs($this->bursar)->post(route('school.result-pins.void', [$this->school, $foreign]))->assertNotFound();
});
