<?php

use App\Enums\SchoolRole;
use App\Models\User;

it('shows the role tour until Got it is clicked, then keeps it dismissed', function () {
    $school = schoolWithStructure();
    $principal = memberOf($school, SchoolRole::Principal);

    $this->actingAs($principal)
        ->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Welcome, principal')
        ->assertSee('Got it');

    $this->actingAs($principal)
        ->post(route('school.onboarding.complete', $school))
        ->assertRedirect();

    $membership = $principal->fresh()->schools()->where('schools.id', $school->id)->first()?->membership;

    expect($membership?->onboarding_completed_at)->not->toBeNull();

    $this->actingAs($principal)
        ->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertDontSee('Welcome, principal')
        ->assertDontSee('Got it');
});

it('keeps the tour to people in that school only', function () {
    $school = schoolWithStructure();
    $outsider = User::factory()->create();

    $this->actingAs($outsider)
        ->post(route('school.onboarding.complete', $school))
        ->assertNotFound();
});

it('shows the tour once per person, not again in each school they join', function () {
    $first = schoolWithStructure(['slug' => 'greenfield']);
    $second = schoolWithStructure(['slug' => 'al-noor']);
    $teacher = staffOf($first, attributes: ['email' => 'sani@example.com']);
    staffOf($second, attributes: ['email' => 'sani@example.com']);

    $this->actingAs($teacher->user)->post(route('school.onboarding.complete', $first))->assertRedirect();

    $this->actingAs($teacher->user)->get(route('school.dashboard', $second))
        ->assertOk()
        ->assertDontSee('Welcome, teacher');
});

it('does not tell a teacher without a form class to take a register', function () {
    $school = schoolWithStructure();
    $teacher = staffOf($school);

    $this->actingAs($teacher->user)->get(route('school.dashboard', $school))
        ->assertOk()
        ->assertSee('Welcome, teacher')
        ->assertDontSee('Take today’s register for your form class.', escape: false)
        ->assertSee('Enter scores and set classwork from your subjects.');
});
