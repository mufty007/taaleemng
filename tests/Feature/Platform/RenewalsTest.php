<?php

use App\Enums\BillingModel;
use App\Enums\Plan;
use App\Enums\SchoolInvoiceStatus;
use App\Enums\SchoolRole;
use App\Enums\SchoolStatus;
use App\Models\SchoolInvoice;
use App\Models\User;
use App\Notifications\SchoolInvoiceNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    Notification::fake();
    config([
        'taaleem.renewal_days' => 14,
        'taaleem.plans.standard.label' => 'Growth',
        'taaleem.plans.standard.flat_termly' => '95000',
        'taaleem.plans.standard.per_student' => '600',
        'taaleem.plans.premium.flat_termly' => '150000',
    ]);
    $this->school = schoolWithStructure([
        'slug' => 'renewing', 'email' => 'office@renewing.test', 'plan' => Plan::Standard, 'status' => SchoolStatus::Active,
        'billing_model' => BillingModel::Flat, 'billing_cycle' => 'termly', 'paid_until' => today()->addDays(10),
    ]);
    $this->schoolAdmin = memberOf($this->school, SchoolRole::SchoolAdmin, ['email' => 'owner@renewing.test']);
    enrol($this->school, 'JSS 1', 'A');
    enrol($this->school, 'JSS 1', 'A');
    $this->platformAdmin = User::factory()->platformAdmin()->create();
    $this->pay = fn (SchoolInvoice $invoice) => $this->actingAs($this->platformAdmin)->post(route('platform.school-invoices.paid', $invoice), [
        'payment_method' => 'Bank transfer', 'paid_on' => today()->toDateString(),
    ])->assertRedirect();
});

it('bills a standard-price school once, tells it, and carries on from its paid-up date', function () {
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();

    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->amount)->toBe(95_000_00)
        ->and($invoice->status)->toBe(SchoolInvoiceStatus::Sent)
        ->and($invoice->due_on->toDateString())->toBe(today()->addDays(10)->toDateString());
    Notification::assertSentToTimes($this->schoolAdmin, SchoolInvoiceNotification::class, 1);
    Notification::assertSentOnDemand(SchoolInvoiceNotification::class);
    $this->actingAs($this->schoolAdmin)->get(route('school.dashboard', $this->school))->assertOk()->assertSee('Your Ta’aleem renewal is due');

    ($this->pay)($invoice);
    expect($this->school->fresh()->paid_until->toDateString())->toBe(today()->addDays(10)->addMonths(4)->toDateString());
});

it('keeps a per-student school’s agreed price, yearly billing, add-ons and seat limit', function () {
    $this->school->update(['billing_model' => BillingModel::PerStudent, 'billing_cycle' => 'annual', 'price_per_student' => 500_00, 'max_students' => 50]);
    $this->school->addons()->create(['module' => 'hostel', 'active_until' => today()->addDays(10), 'renews' => true, 'monthly_price' => 1_000_00]);

    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();

    // 2 students × ₦500 × 3 terms, and 12 months of hostels at ₦1,000.
    $invoice = SchoolInvoice::query()->sole();
    expect($invoice->amount)->toBe(3_000_00 + 12_000_00);

    ($this->pay)($invoice);
    expect($this->school->fresh())
        ->billing_model->toBe(BillingModel::PerStudent)
        ->billing_cycle->toBe('annual')
        ->price_per_student->toBe(500_00)
        ->max_students->toBe(50);
});

it('leaves out schools that should not be billed', function (array $changes) {
    $this->school->update($changes);

    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();

    expect(SchoolInvoice::query()->count())->toBe(0);
    Notification::assertNothingSent();
})->with([
    'paid well ahead' => [fn () => ['paid_until' => today()->addDays(15)]],
    'ran out long ago' => [fn () => ['paid_until' => today()->subDays(8)]],
    'never paid' => [fn () => ['paid_until' => null]],
    'suspended' => [fn () => ['status' => SchoolStatus::Suspended]],
    'renewal switched off' => [fn () => ['auto_renew' => false]],
]);

it('bills nobody when switched off or only listing', function () {
    $this->artisan('taaleem:renew-subscriptions --dry-run')->expectsOutputToContain($this->school->name)->assertSuccessful();
    config(['taaleem.renewal_days' => 0]);
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();

    expect(SchoolInvoice::query()->count())->toBe(0);
});

it('does not bill on top of an invoice Ta’aleem already made, or bring back a voided renewal', function () {
    $this->actingAs($this->platformAdmin)->post(route('platform.schools.invoices.store', $this->school), [
        'period' => 'Second Term', 'due_on' => today()->addWeek()->toDateString(),
    ])->assertRedirect();
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();
    $manual = SchoolInvoice::query()->sole();

    $this->actingAs($this->platformAdmin)->post(route('platform.school-invoices.void', $manual))->assertRedirect();
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();
    $renewal = SchoolInvoice::query()->whereNotNull('renews_from')->sole();

    $this->actingAs($this->platformAdmin)->post(route('platform.school-invoices.void', $renewal))->assertRedirect();
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();
    expect(SchoolInvoice::query()->count())->toBe(2);
});

it('emails the invoice a school already started in Settings, and replaces a renewal when it picks another plan', function () {
    config(['services.paystack.secret_key' => null]);
    $choose = fn (string $plan) => $this->actingAs($this->schoolAdmin)->post(route('school.settings.subscription.checkout', $this->school), [
        'plan' => $plan, 'billing_model' => 'flat', 'billing_cycle' => 'termly',
    ])->assertRedirect();

    $choose('standard');
    $this->artisan('taaleem:renew-subscriptions')->assertSuccessful();
    $renewal = SchoolInvoice::query()->sole();
    expect($renewal->renews_from->toDateString())->toBe(today()->addDays(10)->toDateString());
    Notification::assertSentTo($this->schoolAdmin, SchoolInvoiceNotification::class);

    $choose('premium');
    expect($renewal->fresh()->status)->toBe(SchoolInvoiceStatus::Void)
        ->and(SchoolInvoice::query()->where('status', SchoolInvoiceStatus::Sent)->sole()->plan)->toBe(Plan::Premium);
});

it('lets a super admin switch a school’s automatic renewal off', function () {
    $this->actingAs($this->platformAdmin)->put(route('platform.schools.plan', $this->school), [
        'plan' => 'standard', 'billing_model' => 'flat', 'billing_cycle' => 'termly', 'auto_renew' => '0',
    ])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->school->fresh()->auto_renew)->toBeFalse();
    $this->actingAs($this->platformAdmin)->get(route('platform.schools.show', $this->school))->assertOk()->assertSee('Send the renewal invoice automatically');
});
