<?php

namespace App\Http\Controllers\School;

use App\Actions\Fees\AllocatePayments;
use App\Actions\Fees\ApplyConcessions;
use App\Enums\ConcessionKind;
use App\Enums\InvoiceStatus;
use App\Http\Controllers\Controller;
use App\Models\FeeConcession;
use App\Models\FeeItem;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Models\Student;
use App\Models\Term;
use App\Support\Money;
use App\Support\People\StudentPicker;
use App\Support\Tenancy\TenantRule;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Standing discounts and scholarships: given once, taken off every invoice the student
 * gets until they end, so the bursary no longer edits invoices by hand each term.
 */
class FeeConcessionController extends Controller
{
    public const FILTERS = ['active' => 'Active', 'discount' => 'Discounts', 'scholarship' => 'Scholarships', 'ended' => 'Ended'];

    /** Names schools use most, offered as suggestions. */
    public const SUGGESTIONS = ['Sibling discount', 'Staff child', 'Scholarship', 'Academic scholarship', 'Sports scholarship', 'Orphan support', 'Clergy / Imam’s child', 'Proprietor’s waiver'];

    public function index(Request $request): View
    {
        $filter = array_key_exists((string) $request->query('show'), self::FILTERS) ? (string) $request->query('show') : 'active';
        $term = Term::current();

        $concessions = FeeConcession::query()
            ->with(['student.currentEnrolment.classArm.level', 'feeItem', 'granter'])
            ->when($filter === 'ended', fn (Builder $query) => $query->where(fn (Builder $query) => $query->whereNotNull('ended_at')->orWhereDate('ends_on', '<', today())))
            ->when($filter !== 'ended', fn (Builder $query) => $query->activeOn())
            ->when(in_array($filter, ['discount', 'scholarship'], true), fn (Builder $query) => $query->where('kind', $filter))
            ->latest('id')
            ->paginate(40)
            ->withQueryString();

        $active = FeeConcession::query()->activeOn()->get(['kind', 'student_id']);
        $givenThisTerm = $term ? (int) -InvoiceLine::query()
            ->whereNotNull('fee_concession_id')
            ->whereIn('invoice_id', Invoice::query()->where('term_id', $term->id)->where('status', '!=', InvoiceStatus::Void)->select('id'))
            ->sum('amount') : 0;

        return view('school.fees.concessions', [
            'filter' => $filter,
            'filters' => self::FILTERS,
            'term' => $term,
            'concessions' => $concessions,
            'stats' => [
                'discounts' => $active->where('kind', ConcessionKind::Discount)->count(),
                'scholarships' => $active->where('kind', ConcessionKind::Scholarship)->count(),
                'students' => $active->pluck('student_id')->unique()->count(),
                'given' => Money::format($givenThisTerm),
            ],
            'students' => StudentPicker::options($request->user())
                ->flatMap(fn (array $students, string $class) => collect($students)->map(fn (string $name, string $ulid) => ['ulid' => $ulid, 'name' => $name, 'class' => $class])->values())
                ->values(),
            'preselected' => array_values(array_filter([(string) $request->query('student')])),
            'feeItems' => FeeItem::query()->where('is_active', true)->orderBy('position')->pluck('name', 'id'),
            'suggestions' => self::SUGGESTIONS,
        ]);
    }

    public function store(Request $request, ApplyConcessions $apply, AllocatePayments $allocate): RedirectResponse
    {
        $data = $request->validateWithBag('concession', [
            'students' => ['required', 'array', 'min:1', 'max:300'],
            'students.*' => ['string', 'size:26'],
            'kind' => ['required', Rule::enum(ConcessionKind::class)],
            'name' => ['required', 'string', 'max:80'],
            'sponsor' => ['nullable', 'string', 'max:120'],
            'basis' => ['required', Rule::in(['percent', 'amount'])],
            'percent' => ['nullable', 'required_if:basis,percent', 'integer', 'between:1,100'],
            'amount' => ['nullable', 'required_if:basis,amount', 'string', 'max:20', 'regex:/^[₦\s\d,]*(\.\d{1,2})?$/u'],
            'fee_item_id' => ['nullable', 'integer', TenantRule::exists('fee_items', 'id')],
            'ends_on' => ['nullable', 'date', 'after_or_equal:today'],
            'note' => ['nullable', 'string', 'max:500'],
            'apply_now' => ['boolean'],
        ], [
            'students.required' => 'Choose at least one student.',
            'percent.required_if' => 'Enter the percentage off.',
            'amount.required_if' => 'Enter the amount off each term.',
            'amount.regex' => 'Enter an amount like 20,000.',
        ]);

        $students = Student::query()->whereIn('ulid', $data['students'])->get();
        abort_if($students->count() !== count(array_unique($data['students'])), 422, 'One of those students is not in this school.');

        $term = Term::current();
        $applied = 0;

        foreach ($students as $student) {
            $concession = FeeConcession::query()->create([
                'student_id' => $student->id,
                'kind' => $data['kind'],
                'name' => trim($data['name']),
                'sponsor' => $data['kind'] === ConcessionKind::Scholarship->value ? ($data['sponsor'] ?? null) : null,
                'percent' => $data['basis'] === 'percent' ? (int) $data['percent'] : null,
                'amount' => $data['basis'] === 'amount' ? Money::toKobo($data['amount']) : null,
                'fee_item_id' => $data['fee_item_id'] ?? null,
                'ends_on' => $data['ends_on'] ?? null,
                'note' => $data['note'] ?? null,
                'granted_by' => $request->user()->id,
            ])->load('feeItem');

            $invoice = ($data['apply_now'] ?? false) && $term
                ? Invoice::query()->where('student_id', $student->id)->where('term_id', $term->id)->where('status', '!=', InvoiceStatus::Void)->first()
                : null;

            if ($invoice && $apply->handle($invoice, $concession) > 0) {
                $allocate->rebalance($invoice->fresh());
                $applied++;
            }

            activity('fees')->performedOn($concession)->log("gave {$student->fullName()} “{$concession->name}” ({$concession->value()})");
        }

        $count = $students->count();
        $message = ($count === 1 ? $students->first()->fullName().' now has' : "{$count} students now have")." “{$data['name']}”. It comes off every invoice from now on.";

        if ($applied > 0) {
            $message .= " Taken off {$applied} ".str('invoice')->plural($applied).' for '.$term->name.' too.';
        }

        return to_route('school.concessions.index')->with('status', $message);
    }

    /**
     * Stop it for invoices issued from now on. Invoices that already have it keep it.
     */
    public function end(Request $request, FeeConcession $feeConcession): RedirectResponse
    {
        abort_if($feeConcession->ended_at !== null, 409);

        $feeConcession->update(['ended_at' => now(), 'ended_by' => $request->user()->id]);
        $feeConcession->load('student');

        activity('fees')->performedOn($feeConcession)->log("ended {$feeConcession->student->fullName()}’s “{$feeConcession->name}”");

        return back()->with('status', "{$feeConcession->student->fullName()}’s {$feeConcession->name} has ended. Invoices already issued keep it; remove the line on an invoice to take it off.");
    }
}
