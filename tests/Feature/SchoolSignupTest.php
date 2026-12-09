<?php

use App\Enums\BillingModel;
use App\Enums\ClassStructure;
use App\Enums\Plan;
use App\Enums\SchoolStatus;
use App\Enums\SchoolType;
use App\Models\School;
use App\Models\User;
use App\Support\Academic\NigerianCurriculum;
use Spatie\Activitylog\Models\Activity;

it('lets a proprietor start a trial school from the public signup page', function () {
    $this->get(route('signup'))->assertOk()->assertSee('Start free trial')->assertSee('Starter');

    $this->post(route('signup.store'), [
        'school_name' => 'Crescent College',
        'school_type' => 'secondary',
        'state' => 'Lagos',
        'plan' => 'standard',
        'billing_model' => 'flat',
        'billing_cycle' => 'termly',
        'class_structure' => 'arms',
        'admin_name' => 'Amina Bello',
        'admin_email' => 'amina@crescent.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'terms' => '1',
    ])->assertRedirect();

    $school = School::query()->where('slug', 'like', 'crescent-college%')->first();
    expect($school)->not->toBeNull()
        ->and($school->status)->toBe(SchoolStatus::Trial)
        ->and($school->plan)->toBe(Plan::Standard)
        ->and($school->billing_model)->toBe(BillingModel::Flat)
        ->and($school->class_structure)->toBe(ClassStructure::Arms);

    $this->assertAuthenticatedAs(User::query()->where('email', 'amina@crescent.test')->first());
});

function signupForm(array $overrides = []): array
{
    return [
        'school_name' => 'Crescent College',
        'school_type' => 'secondary',
        'state' => 'Lagos',
        'plan' => 'standard',
        'billing_model' => 'flat',
        'billing_cycle' => 'termly',
        'class_structure' => 'arms',
        'admin_name' => 'Amina Bello',
        'admin_email' => 'amina@crescent.test',
        'password' => 'Password1!',
        'password_confirmation' => 'Password1!',
        'terms' => '1',
        ...$overrides,
    ];
}

it('asks the proprietor to agree to the terms and privacy policy, and records it', function () {
    $this->get(route('signup'))->assertOk()
        ->assertSee(route('terms'), false)
        ->assertSee(route('privacy'), false)
        ->assertSee('Choose state')
        ->assertSee('Conventional + Islamiyya');

    $this->post(route('signup.store'), signupForm(['terms' => null]))->assertSessionHasErrors('terms');
    expect(School::query()->count())->toBe(0);

    $this->post(route('signup.store'), signupForm(['phone' => '0803 123 4567']))->assertRedirect();

    $school = School::query()->sole();
    expect($school->phone)->toBe('+2348031234567')
        ->and(Activity::query()->where('description', 'accepted the terms of service and privacy policy')->where('subject_id', $school->id)->exists())->toBeTrue();
});

it('only accepts a Nigerian state and phone number', function () {
    $this->post(route('signup.store'), signupForm(['state' => 'Atlantis', 'phone' => '123']))
        ->assertSessionHasErrors(['state', 'phone']);
});

it('sets up a conventional and Islamiyya school with Islamiyya subjects from nursery to SSS', function () {
    $sections = NigerianCurriculum::sectionsFor(SchoolType::IntegratedIslamiyya);
    $codes = array_column(NigerianCurriculum::subjectsFor(SchoolType::IntegratedIslamiyya), 'code');

    expect($sections)->toHaveCount(4)
        ->and($codes)->toContain('QUR', 'ARB', 'HDF')
        ->not->toContain('CRS')
        ->and(array_column(NigerianCurriculum::subjectsFor(SchoolType::Combined), 'code'))->not->toContain('QUR');
});
