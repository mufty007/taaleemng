<?php

use App\Actions\Fees\GenerateInvoices;
use App\Enums\PaymentStatus;
use App\Models\ClassLevel;
use App\Models\FeeItem;
use App\Models\FeeStructure;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\SchoolSetting;
use App\Models\Term;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    config(['services.paystack.secret_key' => 'sk_test_secret', 'services.paystack.base_url' => 'https://api.paystack.test']);

    $this->school = schoolWithStructure(['slug' => 'greenfield']);
    $this->enrolled = enrol($this->school, 'JSS 1', 'A', ['first_name' => 'Aisha', 'last_name' => 'Bello'], ['email' => 'amina@family.test']);
    $this->parent = $this->enrolled->guardian->user;

    $this->invoice = inSchool($this->school, function () {
        SchoolSetting::store('paystack_subaccount', 'ACCT_school123');
        $term = Term::current();
        $item = FeeItem::query()->create(['name' => 'Tuition']);
        FeeStructure::query()->create(['term_id' => $term->id, 'class_level_id' => ClassLevel::query()->where('name', 'JSS 1')->value('id'), 'fee_item_id' => $item->id, 'amount' => 150_000_00]);
        app(GenerateInvoices::class)->handle($term);

        return Invoice::query()->sole();
    });

    $this->verifyOverrides = [];
    $this->fakePaystack = fn () => Http::fake([
        'api.paystack.test/transaction/initialize' => Http::response(['status' => true, 'data' => ['authorization_url' => 'https://checkout.paystack.com/abc123', 'access_code' => 'abc123', 'reference' => 'x']]),
        'api.paystack.test/transaction/verify/*' => fn (HttpRequest $request) => Http::response(['status' => true, 'data' => [
            'status' => 'abandoned', 'reference' => basename($request->url()), 'amount' => 150_000_00, 'currency' => 'NGN', ...$this->verifyOverrides,
        ]]),
    ]);
});

it('confirms a waiting Paystack payment when verify says it succeeded', function () {
    ($this->fakePaystack)();
    $this->actingAs($this->parent)->post(route('school.portal.invoices.pay', [$this->school, $this->invoice]))->assertRedirect();
    $this->verifyOverrides = ['status' => 'success', 'paid_at' => now()->toIso8601String(), 'channel' => 'card', 'gateway_response' => 'Approved'];

    $this->artisan('taaleem:settle-pending-payments')->assertSuccessful();

    expect(inSchool($this->school, fn () => Payment::query()->sole()->status))->toBe(PaymentStatus::Confirmed);
    $this->actingAs($this->parent)->get(route('school.portal', $this->school))->assertOk()->assertSee('Payment received');
});

it('closes a waiting Paystack payment after 24 hours and tells the parent', function () {
    ($this->fakePaystack)();
    $this->actingAs($this->parent)->post(route('school.portal.invoices.pay', [$this->school, $this->invoice]))->assertRedirect();
    $payment = inSchool($this->school, fn () => Payment::query()->sole());
    $payment->forceFill(['created_at' => now()->subHours(25)])->save();

    $this->artisan('taaleem:settle-pending-payments')->assertSuccessful();

    expect($payment->fresh()->status)->toBe(PaymentStatus::Failed);
    $this->actingAs($this->parent)->get(route('school.portal', $this->school))
        ->assertOk()
        ->assertSee('Online payment was not confirmed');
});
