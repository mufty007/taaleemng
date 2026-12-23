<?php

namespace App\Http\Controllers\Platform;

use App\Actions\Billing\ApplySchoolInvoicePayment;
use App\Actions\Billing\IssueSchoolInvoice;
use App\Actions\People\SetVicePrincipalRole;
use App\Enums\BillingModel;
use App\Enums\Plan;
use App\Enums\SchoolInvoiceStatus;
use App\Enums\SchoolRole;
use App\Enums\SchoolStatus;
use App\Http\Controllers\Controller;
use App\Models\School;
use App\Models\SchoolAddon;
use App\Models\SchoolInvoice;
use App\Models\User;
use App\Notifications\SchoolInvoiceNotification;
use App\Support\Billing\AddonCatalog;
use App\Support\Billing\InvoiceLines;
use App\Support\Billing\PlanCatalog;
use App\Support\Money;
use App\Support\Platform\Modules;
use App\Support\Platform\SchoolDirectory;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\Rule;

/**
 * What schools pay Ta'aleem: plans and prices, invoices to schools, payments received,
 * and which modules each school has.
 */
class BillingController extends Controller
{
    public function index(): View
    {
        $open = SchoolInvoice::query()->whereIn('status', [SchoolInvoiceStatus::Draft, SchoolInvoiceStatus::Sent]);
        $schools = SchoolDirectory::query()->orderBy('name')->get();
        $payingSchools = $schools->where('status', SchoolStatus::Active);

        return view('platform.billing.index', [
            'stats' => [
                'paidThisMonth' => (int) SchoolInvoice::query()->where('status', SchoolInvoiceStatus::Paid)->where('paid_at', '>=', now()->startOfMonth())->sum('amount'),
                'outstanding' => (int) (clone $open)->sum('amount'),
                'overdue' => (int) SchoolInvoice::query()->where('status', SchoolInvoiceStatus::Sent)->whereDate('due_on', '<', today())->sum('amount'),
                'termly' => (int) $payingSchools->sum(function (School $school): int {
                    return (int) (PlanCatalog::invoiceAmount(
                        $school->plan,
                        $school->billing_model ?? BillingModel::Flat,
                        $school->billing_cycle === 'annual' ? 'termly' : ($school->billing_cycle ?: 'termly'),
                        (int) $school->students_count,
                        $school->price_per_student,
                    ) ?? 0);
                }),
            ],
            'plans' => PlanCatalog::publicPlans(),
            'editablePlans' => PlanCatalog::editable(),
            'byPlan' => School::query()->selectRaw('plan, count(*) as total')->groupBy('plan')->pluck('total', 'plan'),
            'schools' => $schools,
            'openInvoices' => (clone $open)->with('school')->orderBy('due_on')->limit(30)->get(),
            'recentPayments' => SchoolInvoice::query()->where('status', SchoolInvoiceStatus::Paid)->with('school')->latest('paid_at')->limit(8)->get(),
        ]);
    }

    /**
     * Edit one plan in the catalog (name, seats, flat and per-student prices).
     * Existing invoices keep their amounts; the new prices apply on the next bill.
     */
    public function updatePlanDefinition(Request $request, string $plan): RedirectResponse
    {
        $planEnum = Plan::tryFrom($plan);
        abort_unless($planEnum !== null, 404);

        $bag = 'plan_'.$planEnum->value;
        $amount = ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'];
        $data = $request->validateWithBag($bag, [
            'label' => ['required', 'string', 'max:40'],
            'description' => ['nullable', 'string', 'max:255'],
            'max_students' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_staff' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'flat_termly' => $amount,
            'flat_annual' => $amount,
            'per_student' => $amount,
            'features' => ['nullable', 'string', 'max:2000'],
            'notify_schools' => ['sometimes', 'boolean'],
            'email_admins' => ['sometimes', 'boolean'],
            'notice_title' => ['nullable', 'string', 'max:120'],
            'notice_body' => ['nullable', 'string', 'max:2000'],
        ]);

        PlanCatalog::saveOne($planEnum, $data);

        $message = "{$planEnum->label()} saved. New prices apply on each school’s next invoice — open invoices keep the amount they were issued with.";

        if ($request->boolean('notify_schools')) {
            $title = filled($data['notice_title'] ?? null)
                ? trim((string) $data['notice_title'])
                : 'We’re updating Ta’aleem plans';
            $body = filled($data['notice_body'] ?? null)
                ? trim((string) $data['notice_body'])
                : "We’re updating the {$planEnum->label()} plan. Your current invoices stay as they are; the new prices apply on your next bill.";

            PlanCatalog::notifySchools($request->user(), $title, $body, $request->boolean('email_admins'));
            $message .= ' School admins have been notified.';
        }

        activity('platform')->log("updated the {$planEnum->label()} plan in the catalog");

        return redirect()->to(route('platform.billing.index').'#plans')->with('status', $message);
    }

    public function updatePlan(Request $request, School $school): RedirectResponse
    {
        $data = $request->validateWithBag('plan', [
            'plan' => ['required', Rule::enum(Plan::class)],
            'billing_model' => ['required', Rule::enum(BillingModel::class)],
            'price_per_student' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'billing_cycle' => ['required', Rule::in(['termly', 'annual'])],
            'max_students' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_staff' => ['nullable', 'integer', 'min:1', 'max:10000'],
            'paid_until' => ['nullable', 'date'],
            'billing_notes' => ['nullable', 'string', 'max:1000'],
            'apply_modules' => ['boolean'],
        ]);
        $plan = Plan::from($data['plan']);
        $billingModel = BillingModel::from($data['billing_model']);

        $school->update([
            'plan' => $plan,
            'billing_model' => $billingModel,
            'price_per_student' => filled($data['price_per_student'] ?? null) ? Money::toKobo($data['price_per_student']) : null,
            'billing_cycle' => $data['billing_cycle'],
            'max_students' => $data['max_students'] ?? null,
            'max_staff' => $data['max_staff'] ?? null,
            'paid_until' => $data['paid_until'] ?? null,
            'billing_notes' => $data['billing_notes'] ?? null,
            ...($request->boolean('apply_modules') ? ['disabled_modules' => $plan->disabledModules()] : []),
        ]);

        $this->log($school, "set the plan to {$plan->label()} ({$billingModel->label()})");

        return $this->backTo($school, 'billing', "{$school->name} is on the {$plan->label()} plan.");
    }

    public function updateVicePrincipal(Request $request, School $school, SetVicePrincipalRole $setVicePrincipalRole): RedirectResponse
    {
        $data = $request->validateWithBag('vice_principal', [
            'vice_principal_enabled' => ['required', 'boolean'],
        ]);

        if ($request->boolean('vice_principal_enabled')) {
            $setVicePrincipalRole->enable($school);

            return $this->backTo($school, 'billing', 'The vice principal role is on for '.$school->name.'.');
        }

        $holders = $setVicePrincipalRole->vicePrincipals($school);
        $setVicePrincipalRole->disable($school, $request->user());
        $message = $holders->isEmpty()
            ? 'The vice principal role is off for '.$school->name.'.'
            : 'The vice principal role is off. '.$holders->pluck('name')->join(', ').' '.($holders->count() === 1 ? 'is' : 'are').' now Teacher.';

        return $this->backTo($school, 'billing', $message);
    }

    /**
     * Switch the modules every plan includes on or off for one school. Paid add-ons are
     * switched with updateAddon instead, so a manual switch on one of those is kept.
     */
    public function updateModules(Request $request, School $school): RedirectResponse
    {
        $included = array_values(array_diff(array_keys(Modules::ALL), AddonCatalog::keys()));
        $on = array_values(array_intersect((array) $request->input('modules', []), $included));
        $off = array_values(array_merge(
            array_diff($included, $on),
            array_intersect($school->disabled_modules ?? [], AddonCatalog::keys()),
        ));

        $school->update(['disabled_modules' => $off]);
        $this->log($school, 'changed the modules'.($off === [] ? ' (all on)' : ' (off: '.implode(', ', $off).')'));

        return $this->backTo($school, 'modules', 'Modules saved for '.$school->name.'.');
    }

    /**
     * Bill a school: the plan fee for a term or year (flat, or students × price per student),
     * paid add-ons for a number of months, or both on one invoice.
     */
    public function storeInvoice(Request $request, School $school, IssueSchoolInvoice $issueInvoice): RedirectResponse
    {
        $data = $request->validateWithBag('invoice', [
            'period' => ['required', 'string', 'max:80'],
            'due_on' => ['required', 'date', 'after_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'plan_fee' => ['boolean'],
            'addons' => ['array'],
            'addons.*' => [Rule::in(AddonCatalog::keys())],
            'months' => ['nullable', 'integer', 'between:1,24'],
        ]);

        $model = $school->billing_model ?? BillingModel::Flat;
        $cycle = $school->billing_cycle ?: 'termly';
        $students = (int) (SchoolDirectory::query()->whereKey($school->id)->value('students_count') ?? 0);
        $lines = [];
        $unit = 0;

        if ($request->boolean('plan_fee', true)) {
            $amount = PlanCatalog::invoiceAmount($school->plan, $model, $cycle, $students, $school->price_per_student);

            if ($amount === null) {
                return $this->backTo($school, 'billing', 'Set a plan price (flat fee or per student) for this school first.');
            }

            $unit = $model === BillingModel::PerStudent ? ($school->pricePerStudent() ?? 0) : $amount;
            $lines[] = InvoiceLines::plan($school->plan, $model, $students, $amount, $data['period']);
        }

        $months = (int) ($data['months'] ?? InvoiceLines::monthsFor($cycle));
        $lines = [...$lines, ...InvoiceLines::addons($school, $data['addons'] ?? [], $months)];

        if ($lines === []) {
            return $this->backTo($school, 'billing', 'Choose the plan fee or an add-on that has a price.');
        }

        $total = InvoiceLines::total($lines);
        $planOnly = count($lines) === 1 && $lines[0]['type'] === 'plan';

        $invoice = $issueInvoice->handle([
            'school_id' => $school->id,
            'period' => $data['period'],
            'billing_model' => $model->value,
            'billing_cycle' => $cycle,
            'students' => $lines[0]['type'] === 'plan' ? $students : 0,
            'unit_price' => $lines[0]['type'] === 'plan' ? $unit : $total,
            'amount' => $total,
            'lines' => $planOnly ? null : $lines,
            'status' => SchoolInvoiceStatus::Draft,
            'due_on' => $data['due_on'],
            'notes' => $data['notes'] ?? null,
            'created_by' => $request->user()->id,
        ]);

        $this->log($school, "issued invoice {$invoice->number} for ".Money::format($invoice->amount));

        return $this->backTo($school, 'billing', "Invoice {$invoice->number} for ".Money::format($invoice->amount).' created. Send it when ready.');
    }

    /**
     * Email the invoice to the school's admins (and the school's own email).
     */
    public function send(SchoolInvoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status->isOpen(), 422, 'Only an open invoice can be sent.');

        $school = $invoice->school;
        $admins = $this->schoolAdmins($school);
        Notification::send($admins, new SchoolInvoiceNotification($invoice));

        if (filled($school->email) && ! $admins->contains('email', $school->email)) {
            Notification::route('mail', $school->email)->notify(new SchoolInvoiceNotification($invoice));
        }

        $invoice->update(['status' => SchoolInvoiceStatus::Sent]);
        $this->log($school, "sent invoice {$invoice->number}");

        return $this->backTo($school, 'billing', "Invoice {$invoice->number} sent to {$school->name}’s admins.");
    }

    /**
     * Record a payment by transfer, cash or cheque. It counts the same as a Paystack payment:
     * add-ons on the invoice switch on, and a plan invoice moves the school onto its plan.
     */
    public function markPaid(Request $request, SchoolInvoice $invoice, ApplySchoolInvoicePayment $applyPayment): RedirectResponse
    {
        abort_unless($invoice->status->isOpen(), 422, 'This invoice is already settled.');

        $data = $request->validateWithBag('payment', [
            'payment_method' => ['required', Rule::in(['Bank transfer', 'Cash', 'Cheque', 'Paystack', 'Other'])],
            'payment_reference' => ['nullable', 'string', 'max:80'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
        ]);

        $invoice->update([
            'status' => SchoolInvoiceStatus::Paid,
            'paid_at' => $data['paid_on'],
            'payment_method' => $data['payment_method'],
            'payment_reference' => $data['payment_reference'] ?? null,
        ]);
        $applyPayment->handle($invoice, Carbon::parse($data['paid_on']));
        $this->log($invoice->school, "recorded payment of {$invoice->number} (".Money::format($invoice->amount).", {$data['payment_method']})");

        return $this->backTo($invoice->school, 'billing', "{$invoice->number} marked as paid.");
    }

    public function void(SchoolInvoice $invoice): RedirectResponse
    {
        abort_unless($invoice->status->isOpen(), 422, 'Only an open invoice can be voided.');

        $invoice->update(['status' => SchoolInvoiceStatus::Void]);
        $this->log($invoice->school, "voided invoice {$invoice->number}");

        return $this->backTo($invoice->school, 'billing', "{$invoice->number} voided.");
    }

    /**
     * Give one school a paid add-on: paid up to a date, free, or off. The school's own price
     * replaces the catalogue's when set, and "renews" puts it on the next plan invoice.
     */
    public function updateAddon(Request $request, School $school, string $module): RedirectResponse
    {
        abort_unless(AddonCatalog::isAddon($module), 404);

        $data = $request->validateWithBag('addon_'.$module, [
            'access' => ['required', Rule::in(['off', 'paid', 'free'])],
            'active_until' => ['nullable', 'required_if:access,paid', 'date'],
            'monthly_price' => ['nullable', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'renews' => ['boolean'],
        ], ['active_until.required_if' => 'Pick the date it is paid up to.']);

        $addon = SchoolAddon::query()->firstOrNew(['school_id' => $school->id, 'module' => $module]);
        $endsNow = $addon->active_until !== null && $addon->active_until->isAfter(today()->subDay()) ? today()->subDay() : $addon->active_until;

        $addon->fill([
            'complimentary' => $data['access'] === 'free',
            'active_until' => match ($data['access']) {
                'paid' => $data['active_until'],
                'off' => $endsNow,
                default => $addon->active_until,
            },
            'monthly_price' => filled($data['monthly_price'] ?? null) ? Money::toKobo((string) $data['monthly_price']) : null,
            'renews' => $data['access'] !== 'off' && $request->boolean('renews'),
        ])->save();

        // Paying, or Ta'aleem's say-so here, is what decides an add-on: drop any old manual switch.
        $school->update(['disabled_modules' => array_values(array_diff($school->disabled_modules ?? [], [$module]))]);

        $label = Modules::ALL[$module]['label'];
        $this->log($school, match ($data['access']) {
            'free' => "gave {$label} free",
            'paid' => "set {$label} paid up to ".$addon->active_until->format('j M Y'),
            default => "switched {$label} off",
        });

        return $this->backTo($school, 'modules', "{$label} saved for {$school->name}.");
    }

    public function print(SchoolInvoice $invoice): View
    {
        return view('platform.billing.invoice', ['invoice' => $invoice->load('school')]);
    }

    /**
     * @return EloquentCollection<int, User>
     */
    private function schoolAdmins(School $school): EloquentCollection
    {
        return $school->users()
            ->whereNotNull('users.email')
            ->whereIn('users.id', DB::table('model_has_roles')
                ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
                ->where('model_has_roles.school_id', $school->id)
                ->where('roles.name', SchoolRole::SchoolAdmin->value)
                ->select('model_has_roles.model_id'))
            ->get();
    }

    private function log(School $school, string $description): void
    {
        activity('platform')->performedOn($school)->tap(fn ($activity) => $activity->school_id = $school->id)->log($description);
    }

    private function backTo(School $school, string $tab, string $message): RedirectResponse
    {
        return redirect()->to(route('platform.schools.show', $school).'#'.$tab)->with('status', $message);
    }
}
