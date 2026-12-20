<?php

use App\Enums\DemoRequestKind;
use App\Models\DemoRequest;
use App\Support\Finance\Payroll\PayCalculator;
use App\Support\Finance\Payroll\PayrollSettings;
use App\Support\Money;

it('shows the landing page with all 27 modules', function () {
    $response = $this->get(route('home'))->assertOk();

    $response->assertSee('Your whole school, from admission to', false)
        ->assertSee('27 modules · one login')
        ->assertSee('Exeats & Sickbay')
        ->assertSee('School Web Page')
        ->assertSee('ID Cards & Certificates')
        ->assertSee('Activity Log')
        ->assertDontSee('Activity Log Sessions')
        ->assertSee('Every core module in every plan.');

    expect(substr_count($response->getContent(), '<article'))->toBeGreaterThanOrEqual(27);
});

it('shows the annual price, the free trial and a per-student example in pricing', function () {
    config(['taaleem.trial_days' => 30]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('30-day free trial')
        ->assertSee('₦250,000')
        ->assertSee('/ year')
        ->assertSee('You save ₦35,000 on three terms')
        ->assertSee('110 × ₦600 = ₦66,000', false)
        ->assertSee('From 159 students, the flat fee costs less.');
});

it('tells buyers what parents can do today and answers the common questions', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Parents see fees and results online')
        ->assertSee('Receipts for every confirmed payment')
        ->assertSee('Nightly backups and role-based access')
        ->assertDontSee('Parents pay fees online')
        ->assertDontSee('paid online by card')
        ->assertDontSee('without clashes')
        ->assertDontSee('a pay link')
        ->assertSeeInOrder([
            'How much does Ta’aleem cost?',
            'Growth is ₦95,000 a term for up to 500 students',
            'Is there a free trial?',
            'Can parents pay school fees online?',
            'Can we reach parents on WhatsApp?',
            'Is there an app for parents?',
            'What happens when the internet is poor?',
            'Is our school’s data safe?',
        ], false);
});

it('uses the same JSS 2A students in the broadsheet, report card and fee list', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Tunde Adeyemi')
        ->assertSee('JSS 2A · POS at the school', false)
        ->assertSee('JSS 2A · reminder sent on WhatsApp', false)
        ->assertDontSee('SS 1B')
        ->assertDontSee('Primary 6 · First Term')
        ->assertSee('411 of 428')
        ->assertSee('36 / 38')
        ->assertSee('38 staff');
});

it('shows payroll figures worked out with the real PAYE and pension rules', function () {
    $principal = PayCalculator::calculate(new PayrollSettings, basic: 248_000_00, housing: 113_000_00, transport: 54_000_00, otherAllowances: 35_000_00);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Mrs. Adebayo')
        ->assertSee(Money::format($principal->paye))
        ->assertSee(Money::format($principal->net()))
        ->assertSee('PAYE to remit')
        ->assertSee('Pension (8% + 10%)')
        ->assertSee('Does payroll handle PAYE, pension and NHF?');
});

it('links the footer to each feature tab, and shows the company details once they are set', function () {
    config([
        'taaleem.marketing.company_name' => 'Example Edtech Ltd',
        'taaleem.marketing.rc_number' => '1234567',
        'taaleem.marketing.phone' => '0803 123 4567',
        'taaleem.marketing.whatsapp_number' => '08091234567',
        'taaleem.marketing.address' => '12 Example Street, Wuse 2, Abuja',
        'taaleem.marketing.socials.instagram' => 'https://instagram.com/example',
    ]);

    $this->get(route('contact'))
        ->assertOk()
        ->assertSee(route('home').'#spot-tab-fees', false)
        ->assertSee(route('home').'#spot-tab-payroll', false)
        ->assertSee('Example Edtech Ltd · RC 1234567', false)
        ->assertSee('tel:+2348031234567', false)
        ->assertSee('https://wa.me/2348091234567', false)
        ->assertSee('12 Example Street, Wuse 2, Abuja')
        ->assertSee('https://instagram.com/example', false);
});

it('hides company details that are not set', function () {
    config(['taaleem.marketing.company_name' => null, 'taaleem.marketing.phone' => null, 'taaleem.marketing.whatsapp_number' => null, 'taaleem.marketing.address' => null]);

    $this->get(route('home'))
        ->assertOk()
        ->assertSee('© '.now()->year.' Ta’aleem. All rights reserved.', false)
        ->assertDontSee('tel:', false)
        ->assertDontSee('wa.me', false);
});

it('sends the pricing address and other section addresses to the home page', function (string $path, string $target) {
    $this->get($path)->assertRedirect($target);
})->with([
    ['/pricing', '/#pricing'],
    ['/features', '/#spotlight'],
    ['/faq', '/#faq'],
    ['/register', '/signup'],
]);

it('shows a branded page for an address that does not exist', function () {
    $this->get('/no-such-page')
        ->assertNotFound()
        ->assertSee('Not Found')
        ->assertSee('Go to the home page')
        ->assertSee('Contact us');
});

it('shows plan prices once they are configured', function () {
    config(['taaleem.plans.standard.per_student' => '1500', 'taaleem.plans.premium.flat_termly' => null]);

    $this->get(route('home'))->assertSee('₦1,500')->assertSee('Get a quote');
});

it('lists the paid add-ons with their monthly prices', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee('Every core module in every plan.')
        ->assertSeeInOrder(['Optional add-ons', 'Hostels', '₦5,000 / month', 'Library', '₦3,000 / month'])
        ->assertSee('Add-on');

    $this->get(route('signup'))->assertOk()->assertSee('are optional monthly add-ons', false);
});

it('shows the contact page with the chosen enquiry type', function () {
    $this->get(route('contact', ['kind' => 'trial']))
        ->assertOk()
        ->assertSee('Let’s get your school', false)
        ->assertSee('Start my free trial');
});

it('saves a demo request from the hero form with the phone number normalised', function () {
    $this->post(route('demo-requests.store'), ['source' => 'hero', 'kind' => 'demo', 'contact' => '0803 123 4567'])
        ->assertRedirect(route('home').'#hero')
        ->assertSessionHas('demo_sent', 'hero');

    expect(DemoRequest::query()->sole())
        ->phone->toBe('+2348031234567')
        ->email->toBeNull()
        ->kind->toBe(DemoRequestKind::Demo);
});

it('saves a demo request with an email address from the closing call to action', function () {
    $this->post(route('demo-requests.store'), ['source' => 'cta', 'contact' => 'Bursar@School.org'])
        ->assertRedirect(route('home').'#cta');

    expect(DemoRequest::query()->sole()->email)->toBe('bursar@school.org');
});

it('rejects a contact that is neither an email nor a Nigerian phone number', function () {
    $this->post(route('demo-requests.store'), ['source' => 'hero', 'contact' => 'call me'])
        ->assertSessionHasErrorsIn('hero', 'contact');

    expect(DemoRequest::query()->count())->toBe(0);
});

it('saves a full enquiry from the contact page', function () {
    $this->post(route('demo-requests.store'), [
        'source' => 'contact',
        'kind' => 'trial',
        'name' => 'Fatima Ahmed',
        'email' => 'fatima@alnoor.org',
        'school_name' => 'Al-Noor Weekend School',
        'student_count' => '151–500',
        'message' => 'We run on weekends.',
    ])->assertRedirect(route('contact'));

    expect(DemoRequest::query()->sole())
        ->kind->toBe(DemoRequestKind::Trial)
        ->school_name->toBe('Al-Noor Weekend School')
        ->student_count->toBe('151–500');

    $this->get(route('contact'))->assertSee('Your message is with our team.');
});

it('requires a name and an email or phone number on the contact page', function () {
    $this->post(route('demo-requests.store'), ['source' => 'contact'])
        ->assertSessionHasErrorsIn('contact', ['name', 'email']);

    $this->post(route('demo-requests.store'), ['source' => 'contact', 'name' => 'Musa', 'phone' => '12345'])
        ->assertSessionHasErrorsIn('contact', ['phone']);
});

it('takes an enquiry from the contact page with only a phone number', function () {
    $this->post(route('demo-requests.store'), [
        'source' => 'contact',
        'kind' => 'demo',
        'name' => 'Musa Ibrahim',
        'phone' => '0803 123 4567',
        'student_count' => 'Up to 150',
    ])->assertRedirect(route('contact'));

    expect(DemoRequest::query()->sole())
        ->phone->toBe('+2348031234567')
        ->email->toBeNull()
        ->student_count->toBe('Up to 150');
});

it('offers student bands that match the plan limits on the contact page', function () {
    $this->get(route('contact'))
        ->assertOk()
        ->assertSeeInOrder(['Up to 150', '151–500', '501–2,000', 'Over 2,000'])
        ->assertSee('Phone or WhatsApp');
});

it('quietly drops submissions that fill the hidden spam field', function () {
    $this->post(route('demo-requests.store'), ['source' => 'hero', 'contact' => 'bot@spam.test', 'website' => 'http://spam.test'])
        ->assertSessionHas('demo_sent', 'hero');

    expect(DemoRequest::query()->count())->toBe(0);
});

it('shows the full legal pages, each with its own text', function () {
    $this->get(route('privacy'))
        ->assertOk()
        ->assertSee('Privacy policy')
        ->assertSee('Nigeria Data Protection Act 2023')
        ->assertSee('Your rights')
        ->assertDontSee('Draft.')
        ->assertDontSee('is being finalised');

    $this->get(route('terms'))
        ->assertOk()
        ->assertSee('Terms of service')
        ->assertSee('Plans, prices and payment')
        ->assertSee('Governing law and disputes')
        ->assertDontSee('how we handle your school’s data', false)
        ->assertDontSee('is being finalised');
});

it('names the company in the legal pages once it is set', function () {
    config(['taaleem.marketing.company_name' => 'Example Edtech Ltd', 'taaleem.marketing.rc_number' => 'RC 1234567']);

    $this->get(route('terms'))->assertOk()->assertSee('Example Edtech Ltd (RC 1234567)');
});
