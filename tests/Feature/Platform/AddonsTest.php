<?php

use App\Actions\Billing\BuyAddons;
use App\Actions\Billing\ConfirmSchoolSubscriptionPayment;
use App\Enums\SchoolInvoiceStatus;
use App\Enums\SchoolRole;
use App\Enums\SchoolStatus;
use App\Models\SchoolAddon;
use App\Models\SchoolInvoice;
use App\Models\User;
use App\Support\Billing\AddonCatalog;

beforeEach(function () {
    config([
        'taaleem.addons' => [
            'hostel' => ['monthly' => '5000', 'pitch' => 'Boarding.'],
            'transport' => ['monthly' => '4000', 'pitch' => 'Buses.'],
            'library' => ['monthly' => '3000', 'pitch' => 'Books.'],
        ],
        'taaleem.plans.standard.flat_termly' => '95000',
    ]);
    $this->admin = User::factory()->platformAdmin()->create();
    $this->school = schoolWithStructure(['slug' => 'greenfield', 'name' => 'Greenfield Academy', 'plan' => 'standard', 'billing_model' => 'flat', 'billing_cycle' => 'termly']);
    $this->owner = memberOf($this->school, SchoolRole::SchoolAdmin);
    $this->teacher = staffOf($this->school)->user;
});

it('keeps paid add-ons closed until the school has them, and shows them to its admins', function () {
    $this->actingAs($this->owner)->get(route('school.hostels.index', $this->school))->assertForbidden()->assertSee('Hostels is a paid add-on')->assertSee('₦5,000 a month')->assertSee('Add Hostels');
    $this->actingAs($this->owner)->get(route('school.dashboard', $this->school))->assertSee(route('school.hostels.index', $this->school))->assertSee('Add-on');
    $this->actingAs($this->teacher)->get(route('school.dashboard', $this->school))->assertDontSee(route('school.hostels.index', $this->school));

    $this->school->update(['status' => SchoolStatus::Trial, 'trial_ends_at' => now()->addWeek()]);
    $this->actingAs($this->owner)->get(route('school.hostels.index', $this->school))->assertOk();
});

it('lets a school admin order add-ons, and switches them on when Ta’aleem records the payment', function () {
    $this->actingAs($this->owner)->get(route('school.settings.edit', $this->school))->assertOk()->assertSee('Add-ons')->assertSee('₦5,000')->assertSee('Get an invoice');

    $this->actingAs($this->owner)->post(route('school.settings.subscription.addons', $this->school), ['modules' => ['hostel', 'transport'], 'months' => 4])
        ->assertSessionHas('status', fn (string $status) => str_contains($status, '₦36,000 is ready'));

    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->status)->toBe(SchoolInvoiceStatus::Sent)
        ->and($invoice->amount)->toBe(36_000_00)
        ->and($invoice->coversPlan())->toBeFalse()
        ->and(collect($invoice->lines)->pluck('module')->all())->toBe(['hostel', 'transport']);

    // Ordering the same again reuses the invoice; a different order replaces it.
    $this->actingAs($this->owner)->post(route('school.settings.subscription.addons', $this->school), ['modules' => ['hostel', 'transport'], 'months' => 4]);
    expect(SchoolInvoice::query()->count())->toBe(1);

    $this->actingAs($this->admin)->post(route('platform.school-invoices.paid', $invoice), ['payment_method' => 'Bank transfer', 'paid_on' => today()->toDateString()])->assertRedirect();

    expect(SchoolAddon::query()->where('school_id', $this->school->id)->pluck('active_until', 'module')->map->toDateString()->all())
        ->toBe(['hostel' => today()->addMonths(4)->toDateString(), 'transport' => today()->addMonths(4)->toDateString()]);
    $this->actingAs($this->owner)->get(route('school.hostels.index', $this->school))->assertOk();
    $this->actingAs($this->admin)->get(route('platform.school-invoices.print', $invoice))->assertSee('Hostels add-on · 4 months')->assertSee('₦36,000');
});

it('switches add-ons on after Paystack confirms, without touching the plan', function () {
    $this->school->update(['paid_until' => today()->addMonth()]);
    $invoice = app(BuyAddons::class)->handle($this->school, ['library'], 12, $this->owner);
    $invoice->update(['paystack_reference' => 'tal-sub-test']);

    app(ConfirmSchoolSubscriptionPayment::class)->handle('tal-sub-test', ['status' => 'success', 'amount' => 36_000_00, 'currency' => 'NGN']);

    expect($invoice->fresh()->status)->toBe(SchoolInvoiceStatus::Paid)
        ->and($this->school->fresh()->paid_until->toDateString())->toBe(today()->addMonth()->toDateString())
        ->and($this->school->fresh()->hasModule('library'))->toBeTrue()
        ->and($this->school->fresh()->hasModule('hostel'))->toBeFalse();
});

it('puts renewing add-ons on the plan invoice, and lets the school stop renewing', function () {
    SchoolAddon::query()->create(['school_id' => $this->school->id, 'module' => 'hostel', 'active_until' => today()->addMonth(), 'monthly_price' => 4_500_00]);

    $this->actingAs($this->admin)->post(route('platform.schools.invoices.store', $this->school), ['period' => 'Second Term', 'due_on' => today()->addWeek()->toDateString(), 'addons' => ['hostel']])->assertRedirect();
    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->amount)->toBe(95_000_00 + 4 * 4_500_00)->and($invoice->coversPlan())->toBeTrue();

    $this->actingAs($this->owner)->post(route('school.settings.subscription.renew', [$this->school, 'hostel']))->assertRedirect();
    expect(SchoolAddon::query()->sole()->renews)->toBeFalse();
});

it('lets a super admin give a school an add-on free, until a date, or take it away', function () {
    $save = fn (array $data) => $this->actingAs($this->admin)->put(route('platform.schools.addons', [$this->school, 'transport']), $data)->assertSessionHasNoErrors();

    $save(['access' => 'free']);
    expect($this->school->fresh()->hasModule('transport'))->toBeTrue();

    $save(['access' => 'paid', 'active_until' => today()->addMonths(2)->toDateString(), 'monthly_price' => '3,500', 'renews' => '1']);
    expect(SchoolAddon::query()->sole())->complimentary->toBeFalse()->monthly_price->toBe(3_500_00);

    $save(['access' => 'off']);
    expect($this->school->fresh()->hasModule('transport'))->toBeFalse();
    $this->actingAs($this->admin)->get(route('platform.schools.show', $this->school))->assertOk()->assertSee('Paid add-ons')->assertSee('School bus');
});

it('lets a super admin choose the add-ons and switch a module off for every school', function () {
    $other = schoolWithRoles(['slug' => 'al-noor']);

    $this->actingAs($this->admin)->put(route('platform.modules.addons'), ['addons' => [
        'hostel' => ['paid' => '0'],
        'payroll' => ['paid' => '1', 'monthly' => '2,000', 'pitch' => 'Payslips.'],
    ]])->assertSessionHasNoErrors();
    expect(AddonCatalog::keys())->toBe(['payroll'])->and(AddonCatalog::monthlyPrice('payroll'))->toBe(2_000_00);
    expect($this->school->fresh()->hasModule('hostel'))->toBeTrue()->and($this->school->fresh()->hasModule('payroll'))->toBeFalse();

    $this->actingAs($this->admin)->post(route('platform.modules.switch', 'chat'), ['on' => '0'])->assertRedirect();
    expect($this->school->fresh()->disabled_modules)->toContain('chat')->and($other->fresh()->disabled_modules)->toContain('chat');

    $this->actingAs($this->admin)->get(route('platform.modules.index'))->assertOk()->assertSee('Staff chat')->assertSee('Add-on · ₦2,000/month');
    $this->actingAs($this->owner)->get(route('platform.modules.index'))->assertNotFound();
});
