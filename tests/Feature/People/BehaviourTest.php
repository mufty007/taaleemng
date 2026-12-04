<?php

use App\Enums\BehaviourAction;
use App\Enums\BehaviourKind;
use App\Enums\MessageKind;
use App\Enums\SchoolRole;
use App\Models\BehaviourRecord;
use App\Models\ClassArm;
use App\Models\MessageLog;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->teacher = staffOf($this->school);
    $this->principal = memberOf($this->school, SchoolRole::Principal);
    $this->aisha = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'], ['email' => 'amina@family.test']);
    $this->musa = enrol($this->school, 'JSS 2', 'A', ['first_name' => 'Musa', 'last_name' => 'Yakubu']);

    inSchool($this->school, fn () => ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole()->update(['form_teacher_id' => $this->teacher->id]));

    $this->record = fn ($user, array $data = []) => $this->actingAs($user)->post(route('school.behaviour.store', $this->school), [
        'student' => $this->aisha->student->ulid, 'kind' => 'merit', 'category' => 'helpfulness', 'description' => 'Helped a new student find her way.',
        'occurred_on' => today()->toDateString(), ...$data,
    ]);
    $this->records = fn () => inSchool($this->school, fn () => BehaviourRecord::query()->orderBy('id')->get());
});

it('records a merit with its usual points, and an incident with points against', function () {
    ($this->record)($this->teacher->user)->assertSessionHas('status', 'Merit recorded for Aisha Bello.');
    ($this->record)($this->teacher->user, ['kind' => 'incident', 'category' => 'lateness', 'description' => 'Late after break.', 'action' => 'warning']);
    ($this->record)($this->teacher->user, ['kind' => 'incident', 'category' => 'fighting', 'points' => 7, 'description' => 'Fight at the gate.']);

    expect(($this->records)()->pluck('points')->all())->toBe([2, -1, -7])
        ->and(($this->records)()[1]->action)->toBe(BehaviourAction::Warning)
        ->and(($this->records)()[0]->kind)->toBe(BehaviourKind::Merit);

    $this->actingAs($this->teacher->user)->get(route('school.behaviour.index', $this->school))->assertOk()->assertSee('Helped a new student');
    $this->actingAs($this->principal)->get(route('school.students.show', [$this->school, $this->aisha->student]))->assertOk()->assertSee('Fight at the gate.');
});

it('only lets teachers record for students they teach, and only managers suspend', function () {
    ($this->record)($this->teacher->user, ['student' => $this->musa->student->ulid])->assertForbidden();
    ($this->record)($this->teacher->user, ['kind' => 'incident', 'category' => 'fighting', 'action' => 'suspension'])->assertForbidden();
    ($this->record)($this->principal, ['kind' => 'incident', 'category' => 'fighting', 'action' => 'suspension', 'action_until' => today()->addDays(3)->toDateString()])->assertSessionHasNoErrors();

    expect(($this->records)()->sole()->action)->toBe(BehaviourAction::Suspension);
});

it('tells the parents and shows it on the portal only when shared', function () {
    ($this->record)($this->teacher->user);
    ($this->record)($this->teacher->user, ['share_with_parents' => '1', 'description' => 'Top of the class in the maths quiz.', 'category' => 'academic'])
        ->assertSessionHas('status', 'Merit recorded for Aisha Bello. The parents are being told.');

    inSchool($this->school, fn () => expect(MessageLog::query()->sole()->kind)->toBe(MessageKind::Behaviour));

    $parent = $this->aisha->guardian->user;
    $this->actingAs($parent)->get(route('school.portal.child', [$this->school, $this->aisha->student]))
        ->assertOk()->assertSee('Top of the class in the maths quiz.')->assertDontSee('Helped a new student');
});

it('keeps behaviour pages away from staff without the permission', function () {
    $bursar = memberOf($this->school, SchoolRole::Bursar);

    $this->actingAs($bursar)->get(route('school.behaviour.index', $this->school))->assertForbidden();
});
