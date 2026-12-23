<?php

use App\Actions\People\SetVicePrincipalRole;
use App\Enums\Plan;
use App\Enums\SchoolRole;
use App\Models\ClassArm;
use App\Models\User;
use App\Support\Permissions\VicePrincipalRights;
use Spatie\Permission\Models\Role;

it('keeps the vice principal role off until a super admin turns it on', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    $platform = User::factory()->platformAdmin()->create();

    $this->actingAs($admin)->post(route('school.members.role', [$school, staffOf($school)->user->ulid]), ['role' => 'vice-principal'])
        ->assertSessionHasErrors('role');

    $this->actingAs($platform)->get(route('platform.schools.show', $school))
        ->assertOk()
        ->assertSee('Vice principal role')
        ->assertSee('The role is currently')
        ->assertSee('off');

    $this->actingAs($platform)->put(route('platform.schools.vice-principal', $school), ['vice_principal_enabled' => 1])
        ->assertRedirect();

    expect($school->fresh()->vice_principal_enabled)->toBeTrue();

    $teacher = staffOf($school);
    $this->actingAs($admin)->post(route('school.members.role', [$school, $teacher->user->ulid]), ['role' => 'vice-principal'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    inSchool($school, fn () => expect($teacher->user->fresh()->hasRole(SchoolRole::VicePrincipal))->toBeTrue());
});

it('refuses the vice principal role on a Starter school', function () {
    $school = schoolWithStructure(['slug' => 'greenfield', 'plan' => Plan::Basic]);
    $platform = User::factory()->platformAdmin()->create();

    $this->actingAs($platform)->put(route('platform.schools.vice-principal', $school), ['vice_principal_enabled' => 1])
        ->assertSessionHasErrors('vice_principal_enabled');

    expect($school->fresh()->vice_principal_enabled)->toBeFalse();
});

it('lets the school admin set shared rights and reset them', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    app(SetVicePrincipalRole::class)->enable($school);

    $this->actingAs($admin)->get(route('school.members.vice-principal.edit', $school))
        ->assertOk()
        ->assertSee('See academic, attendance and admissions reports')
        ->assertSee('Publish or unpublish results');

    $payload = collect(VicePrincipalRights::defaults())->map(fn (bool $on) => $on ? '1' : '0')->all();
    $payload['publish_results'] = '1';
    $payload['see_reports'] = '0';

    $this->actingAs($admin)->put(route('school.members.vice-principal.update', $school), $payload)
        ->assertRedirect()
        ->assertSessionHas('status', 'Vice principal rights saved.');

    $school->refresh();
    inSchool($school, function () {
        expect(VicePrincipalRights::forSchool()['publish_results'])->toBeTrue()
            ->and(VicePrincipalRights::forSchool()['see_reports'])->toBeFalse();
    });

    $this->actingAs($admin)->post(route('school.members.vice-principal.reset', $school))
        ->assertRedirect();

    $school->refresh();
    inSchool($school, function () {
        expect(VicePrincipalRights::forSchool())->toBe(VicePrincipalRights::defaults());
    });

    $this->assertDatabaseHas('activity_log', ['school_id' => $school->id, 'description' => 'changed vice principal rights']);
});

it('stops a vice principal from changing their own rights or publishing by default', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    app(SetVicePrincipalRole::class)->enable($school);
    $vp = staffOf($school, SchoolRole::VicePrincipal, ['first_name' => 'Ibrahim', 'last_name' => 'Danjuma']);
    $arm = inSchool($school, fn () => ClassArm::query()->whereHas('level', fn ($query) => $query->where('name', 'JSS 1'))->where('name', 'A')->sole());
    enrol($school, 'JSS 1', 'A');

    $this->actingAs($vp->user)->get(route('school.members.vice-principal.edit', $school))->assertForbidden();
    $this->actingAs($vp->user)->post(route('school.results.publish', [$school, $arm]))->assertForbidden();
    $this->actingAs($vp->user)->post(route('school.timetable.rebuild-all', $school))->assertForbidden();
    $this->actingAs($vp->user)->get(route('school.staff.index', $school))->assertForbidden();
});

it('moves vice principals to Teacher when the super admin turns the role off', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school, SchoolRole::SchoolAdmin, ['name' => 'Ngozi Okafor']);
    $platform = User::factory()->platformAdmin()->create();
    app(SetVicePrincipalRole::class)->enable($school);
    $vp = staffOf($school, SchoolRole::VicePrincipal, ['first_name' => 'Ibrahim', 'last_name' => 'Danjuma']);

    $this->actingAs($platform)->put(route('platform.schools.vice-principal', $school), ['vice_principal_enabled' => 0])
        ->assertRedirect();

    expect($school->fresh()->vice_principal_enabled)->toBeFalse();
    inSchool($school, fn () => expect($vp->user->fresh()->hasRole(SchoolRole::Teacher))->toBeTrue()
        ->and($vp->user->fresh()->hasRole(SchoolRole::VicePrincipal))->toBeFalse());

    $this->actingAs($admin)->get(route('school.announcements.index', $school))
        ->assertOk()
        ->assertSee('Vice principal role is off')
        ->assertSee($vp->user->name);
});

it('lets a vice principal post staff notices but not parent notices by default', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    app(SetVicePrincipalRole::class)->enable($school);
    $vp = staffOf($school, SchoolRole::VicePrincipal);

    $this->actingAs($vp->user)->post(route('school.announcements.store', $school), [
        'title' => 'Staff briefing',
        'body' => 'Monday 8am.',
        'audience' => 'staff',
    ])->assertSessionHasNoErrors();

    $this->actingAs($vp->user)->post(route('school.announcements.store', $school), [
        'title' => 'Parents evening',
        'body' => 'Saturday.',
        'audience' => 'parents',
    ])->assertSessionHasErrorsIn('announcement', 'audience');
});

it('caps a school at three vice principals', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $admin = memberOf($school);
    app(SetVicePrincipalRole::class)->enable($school);

    foreach (range(1, 3) as $index) {
        staffOf($school, SchoolRole::VicePrincipal, ['email' => "vp{$index}@greenfield.test"]);
    }

    $teacher = staffOf($school);
    $this->actingAs($admin)->post(route('school.members.role', [$school, $teacher->user->ulid]), ['role' => 'vice-principal'])
        ->assertSessionHasErrors('role');
});

it('opens a school plan page even when the vice principal role has not been seeded yet', function () {
    $school = schoolWithStructure(['slug' => 'greenfield']);
    $platform = User::factory()->platformAdmin()->create();

    inSchool($school, function () {
        Role::query()->where('name', SchoolRole::VicePrincipal->value)->delete();
    });

    $this->actingAs($platform)->get(route('platform.schools.show', $school))
        ->assertOk()
        ->assertSee('Vice principal role');
});
