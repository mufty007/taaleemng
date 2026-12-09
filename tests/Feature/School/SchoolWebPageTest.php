<?php

use App\Models\SchoolSetting;
use App\Support\Schools\SchoolSite;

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
        ->assertSee('JSS 1 to JSS 3')
        ->assertSee('Apply for admission')
        ->assertSee(route('apply.show', $this->school))
        ->assertSee(route('results.check', $this->school))
        ->assertSee('https://wa.me/2348037654321')
        ->assertSee('tel:+2348031234567', false);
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
