<?php

use App\Models\SchoolSetting;
use App\Support\Schools\SchoolSite;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->school = schoolWithStructure([
        'name' => 'Greenfield Academy',
        'slug' => 'greenfield',
        'state' => 'Lagos',
        'lga' => 'Ikeja',
        'address' => '12 Allen Avenue, Ikeja',
        'phone' => '+2348031234567',
        'email' => 'info@greenfield.test',
    ]);
    $this->admin = memberOf($this->school);
    $this->page = route('site.show', $this->school);

    $this->save = fn (array $overrides = []) => $this->actingAs($this->admin)->put(route('school.web-page.update', $this->school), [
        'published' => '1',
        'theme' => 'maroon',
        'founded' => '2009',
        'welcome' => 'Every child is known by name.',
        'welcome_name' => 'Mrs Funke Adebayo',
        'welcome_title' => 'Principal',
        'tagline' => 'A caring school in the heart of Ikeja',
        'about' => "We opened in 2009.\n\nToday we teach Nursery 1 to SSS 3.",
        'highlights' => "Small classes\n\nStrong WAEC results\n",
        'hours' => 'Mon to Fri, 7:30am to 3:30pm',
        'whatsapp' => '0803 765 4321',
        'show_results' => '1',
        ...$overrides,
    ]);
});

it('keeps the page hidden until the school publishes it, with a preview for its admins', function () {
    $this->get($this->page)->assertNotFound();
    $this->actingAs(memberOf(schoolWithRoles(['slug' => 'other'])))->get($this->page)->assertNotFound();

    $this->actingAs($this->admin)->get($this->page)->assertOk()->assertSee('Preview.')->assertSee('Welcome to Greenfield Academy');
});

it('publishes the school’s page with its story, classes, admissions, results and contacts', function () {
    ($this->save)()->assertSessionHasNoErrors()->assertSessionHas('status', 'Saved. Your web page is live.');

    $site = inSchool($this->school, fn () => SchoolSite::current());
    expect($site->highlights)->toBe(['Small classes', 'Strong WAEC results'])
        ->and($site->whatsapp)->toBe('+2348037654321')
        ->and($site->paragraphs())->toBe(['We opened in 2009.', 'Today we teach Nursery 1 to SSS 3.']);

    auth()->logout();
    $this->get($this->page)
        ->assertOk()
        ->assertDontSee('Preview.')
        ->assertSee('A caring school in the heart of Ikeja')
        ->assertSee('Ikeja, Lagos State')
        ->assertSee('Strong WAEC results')
        ->assertSee('Junior Secondary')
        ->assertSee('JSS 3')
        ->assertSee('--school: #8a1c2b', false)
        ->assertSee('Every child is known by name.')
        ->assertSee('Mrs Funke Adebayo')
        ->assertSee('2009')
        ->assertSee('property="og:title" content="Greenfield Academy"', false)
        ->assertSee('Apply for admission')
        ->assertSee(route('apply.show', $this->school))
        ->assertSee(route('results.check', $this->school))
        ->assertSee('https://wa.me/2348037654321')
        ->assertSee('tel:+2348031234567', false)
        ->assertSee('See report cards, attendance and fees')
        ->assertDontSee('and pay online');
});

it('leaves out the admission and result buttons when they are off', function () {
    ($this->save)(['show_results' => '0']);
    inSchool($this->school, fn () => SchoolSetting::store('admissions_open', false));
    auth()->logout();

    $this->get($this->page)->assertOk()->assertDontSee('Apply for admission')->assertDontSee('Check results');
});

it('hides the page again when unpublished, or when the module is switched off', function () {
    ($this->save)();
    ($this->save)(['published' => '0'])->assertSessionHas('status', 'Saved. Your web page is hidden until you publish it.');
    auth()->logout();
    $this->get($this->page)->assertNotFound();

    ($this->save)();
    $this->school->update(['disabled_modules' => ['web-page']]);
    auth()->logout();
    $this->get($this->page)->assertNotFound();
});

it('checks the highlights and WhatsApp number', function () {
    ($this->save)(['highlights' => implode("\n", range(1, 7)), 'whatsapp' => '12345'])
        ->assertSessionHasErrors([
            'highlights' => 'Keep it to 6 highlights, one per line.',
            'whatsapp' => 'Enter a valid Nigerian phone number, e.g. 0803 123 4567.',
        ]);
});

it('lets only staff who manage the school edit the page', function () {
    $teacher = staffOf($this->school)->user;

    $this->actingAs($teacher)->get(route('school.web-page.edit', $this->school))->assertForbidden();
    $this->actingAs($teacher)->put(route('school.web-page.update', $this->school), ['published' => '1'])->assertForbidden();
    $this->actingAs($this->admin)->get(route('school.web-page.edit', $this->school))->assertOk()->assertSee($this->page);
});

it('adds a cover photo and gallery photos, and removes them again', function () {
    Storage::fake('public');

    ($this->save)([
        'cover' => UploadedFile::fake()->image('cover.png', 1200, 800),
        'photos' => [UploadedFile::fake()->image('a.png', 900, 600), UploadedFile::fake()->image('b.png', 900, 600)],
    ])->assertSessionHasNoErrors();

    $site = inSchool($this->school, fn () => SchoolSite::current());
    expect($site->photos)->toHaveCount(2)->and($site->cover)->not->toBeNull();
    Storage::disk('public')->assertExists([$site->cover, ...$site->photos]);

    auth()->logout();
    $this->get($this->page)->assertOk()->assertSee($site->coverUrl())->assertSee($site->photoUrls()[1])->assertSee('Life at Greenfield Academy');

    ($this->save)(['remove_cover' => '1', 'remove_photos' => [$site->photos[0]]])->assertSessionHasNoErrors();

    $after = inSchool($this->school, fn () => SchoolSite::current());
    expect($after->cover)->toBeNull()->and($after->photos)->toBe([$site->photos[1]]);
    Storage::disk('public')->assertMissing([$site->cover, $site->photos[0]]);

    ($this->save)(['cover' => UploadedFile::fake()->image('small.png', 400, 300)])
        ->assertSessionHasErrors(['cover' => 'Use a photo at least 800 pixels wide, taken in landscape.']);
});
