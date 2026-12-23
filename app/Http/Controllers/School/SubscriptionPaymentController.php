<?php

namespace App\Http\Controllers\School;

use App\Actions\Billing\BuyAddons;
use App\Actions\Billing\ChooseSchoolPlan;
use App\Actions\Billing\ConfirmSchoolSubscriptionPayment;
use App\Actions\Billing\StartSchoolSubscriptionPayment;
use App\Enums\BillingModel;
use App\Enums\Plan;
use App\Http\Controllers\Controller;
use App\Models\SchoolInvoice;
use App\Support\Billing\AddonCatalog;
use App\Support\Marketing\CompanyDetails;
use App\Support\Money;
use App\Support\Payments\Paystack;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * School admins pay Ta'aleem subscription invoices online with Paystack, choose a plan,
 * and add paid add-ons (hostels, the school bus…) for a month, a term or a year.
 * Without online payment, choosing a plan or add-ons issues an invoice to pay by transfer.
 */
class SubscriptionPaymentController extends Controller
{
    public function pay(
        Request $request,
        SchoolInvoice $invoice,
        CurrentSchool $currentSchool,
        StartSchoolSubscriptionPayment $start,
        Paystack $paystack,
    ): RedirectResponse {
        abort_unless($invoice->school_id === $currentSchool->getOrFail()->id, 404);
        abort_unless($request->user()->can('school.manage'), 403);
        abort_unless($paystack->isConfigured(), 404);

        try {
            return redirect()->away($start->handle($invoice, $request->user()));
        } catch (ValidationException $exception) {
            return back()->with('status', $exception->validator->errors()->first())->with('status_tone', 'danger');
        } catch (RequestException|ConnectionException) {
            return back()->with('status', 'Online payment is not available right now. Try again shortly, or pay by transfer.')->with('status_tone', 'danger');
        }
    }

    /**
     * The school picks a plan and is sent to Paystack to pay for it.
     */
    public function checkout(
        Request $request,
        CurrentSchool $currentSchool,
        ChooseSchoolPlan $choosePlan,
        StartSchoolSubscriptionPayment $start,
        Paystack $paystack,
    ): RedirectResponse {
        $data = $request->validate([
            'plan' => ['required', Rule::in(array_map(fn (Plan $plan) => $plan->value, Plan::publicTiers()))],
            'billing_model' => ['required', Rule::enum(BillingModel::class)],
            'billing_cycle' => ['required', Rule::in(['termly', 'annual'])],
        ]);

        $invoice = $choosePlan->handle(
            $currentSchool->getOrFail(),
            Plan::from($data['plan']),
            BillingModel::from($data['billing_model']),
            $data['billing_cycle'],
            $request->user(),
        );

        // Without online payment the invoice waits for a transfer; the plan switches once it is recorded.
        if (! $paystack->isConfigured()) {
            return redirect()->to(route('school.settings.edit').'#subscription')
                ->with('status', "Invoice {$invoice->number} for ".Money::format($invoice->amount).' is ready. '.CompanyDetails::transferInstructions().' Your plan switches as soon as the payment is recorded.');
        }

        try {
            return redirect()->away($start->handle($invoice, $request->user()));
        } catch (RequestException|ConnectionException) {
            return redirect()->to(route('school.settings.edit').'#subscription')
                ->with('status', 'Paystack could not be reached. Your invoice '.$invoice->number.' is saved — try “Pay online” again shortly.')
                ->with('status_tone', 'danger');
        }
    }

    /**
     * The school picks add-ons and how many months to pay for. With Paystack switched on it
     * goes straight to checkout; otherwise the invoice waits for a transfer.
     */
    public function addons(
        Request $request,
        CurrentSchool $currentSchool,
        BuyAddons $buyAddons,
        StartSchoolSubscriptionPayment $start,
        Paystack $paystack,
    ): RedirectResponse {
        $data = $request->validateWithBag('addons', [
            'modules' => ['required', 'array', 'min:1'],
            'modules.*' => [Rule::in(AddonCatalog::keys())],
            'months' => ['required', 'integer', Rule::in(array_keys(AddonCatalog::PERIODS))],
        ], ['modules.required' => 'Choose at least one add-on.']);

        $invoice = $buyAddons->handle($currentSchool->getOrFail(), array_values(array_unique($data['modules'])), (int) $data['months'], $request->user());
        $back = redirect()->to(route('school.settings.edit').'#subscription');

        if (! $paystack->isConfigured()) {
            return $back->with('status', "Invoice {$invoice->number} for ".Money::format($invoice->amount).' is ready. '.CompanyDetails::transferInstructions().' The add-ons switch on as soon as the payment is recorded.');
        }

        try {
            return redirect()->away($start->handle($invoice, $request->user()));
        } catch (RequestException|ConnectionException) {
            return $back->with('status', 'Paystack could not be reached. Your invoice '.$invoice->number.' is saved. Try “Pay online” again shortly.')
                ->with('status_tone', 'danger');
        }
    }

    /**
     * Keep an add-on on the plan's invoices, or let it run out when its paid months end.
     */
    public function renew(Request $request, CurrentSchool $currentSchool, string $module): RedirectResponse
    {
        $addon = $currentSchool->getOrFail()->addonFor($module);
        abort_if($addon === null || ! AddonCatalog::isAddon($module), 404);

        $addon->update(['renews' => ! $addon->renews]);
        activity('settings')->log(($addon->renews ? 'kept renewing ' : 'stopped renewing ').$addon->label());

        return redirect()->to(route('school.settings.edit').'#subscription')->with('status', $addon->renews
            ? "{$addon->label()} will be on your next plan invoice."
            : "{$addon->label()} won’t renew. It stays on until ".($addon->active_until?->format('j M Y') ?? 'its paid time ends').'.');
    }

    public function print(Request $request, SchoolInvoice $invoice, CurrentSchool $currentSchool): View
    {
        abort_unless($invoice->school_id === $currentSchool->getOrFail()->id, 404);
        abort_unless($request->user()->can('school.manage'), 403);

        return view('platform.billing.invoice', ['invoice' => $invoice->load('school')]);
    }

    public function callback(Request $request, Paystack $paystack, ConfirmSchoolSubscriptionPayment $confirm): RedirectResponse
    {
        $reference = (string) $request->query('reference');

        try {
            $invoice = $confirm->handle($reference, $paystack->verify($reference));
        } catch (RequestException) {
            $invoice = null;
        }

        return redirect()->to(route('school.settings.edit').'#subscription')->with('status', match (true) {
            $invoice?->status->value === 'paid' => 'Thank you. '.Money::format($invoice->amount).' received for '.$invoice->number.'.',
            default => 'We are waiting for Paystack to confirm the payment. It will show here within a few minutes.',
        });
    }
}
