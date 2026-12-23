<?php

namespace App\Support\Dashboard;

use App\Enums\ApplicantStatus;
use App\Enums\AttendanceStatus;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentStatus;
use App\Models\AcademicSession;
use App\Models\Applicant;
use App\Models\AssessmentComponent;
use App\Models\AttendanceRecord;
use App\Models\ClassArm;
use App\Models\ClassSubject;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\ResultPublication;
use App\Models\Score;
use App\Models\Term;
use App\Support\Attendance\ClassRegister;
use App\Support\Finance\CashflowPeriod;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The whole school at a glance for the office: today's registers, fees, results and admissions.
 * Each method is one dashboard panel, so a role only pays for the panels it sees.
 */
final class SchoolPulse
{
    /** @var Collection<int, ClassArm>|null */
    private ?Collection $arms = null;

    public function __construct(
        public readonly ?AcademicSession $session,
        public readonly ?Term $term,
    ) {}

    /**
     * Classes with students this session, in school order, with their student counts.
     *
     * @return Collection<int, ClassArm>
     */
    public function arms(): Collection
    {
        return $this->arms ??= ClassArm::query()
            ->with('level')
            ->withCount(['enrolments' => fn ($query) => $query->where('academic_session_id', $this->session->id ?? 0)])
            ->get()
            ->filter(fn (ClassArm $arm) => $arm->enrolments_count > 0)
            ->sortBy(fn (ClassArm $arm) => sprintf('%03d-%s', $arm->level->position, $arm->name))
            ->values();
    }

    /**
     * Today's registers across the school.
     *
     * @return array{date: Carbon, open: bool, classes: int, taken: int, present: int, absent: int, late: int, rate: ?int, waiting: Collection<int, ClassArm>, byClass: array<int, int>}
     */
    public function attendanceToday(): array
    {
        $date = today();
        $open = ClassRegister::isSchoolDay($date);

        $rows = AttendanceRecord::query()->whereDate('date', $date)
            ->selectRaw('class_arm_id, status, count(*) as total')->groupBy('class_arm_id', 'status')->get();
        $byStatus = fn (AttendanceStatus $status) => (int) $rows->filter(fn (AttendanceRecord $row) => $row->status === $status)->sum('total');
        $byClass = $rows->groupBy('class_arm_id')->map(fn (Collection $group) => (int) $group->sum('total'))->all();
        $marked = (int) $rows->sum('total');

        return [
            'date' => $date,
            'open' => $open,
            'classes' => $this->arms()->count(),
            'taken' => count($byClass),
            'present' => $byStatus(AttendanceStatus::Present),
            'late' => $byStatus(AttendanceStatus::Late),
            'absent' => $byStatus(AttendanceStatus::Absent),
            'rate' => $marked ? (int) round(($byStatus(AttendanceStatus::Present) + $byStatus(AttendanceStatus::Late)) / $marked * 100) : null,
            'waiting' => $open ? $this->arms()->reject(fn (ClassArm $arm) => isset($byClass[$arm->id]))->values() : collect(),
            'byClass' => $byClass,
        ];
    }

    /**
     * The share of students in school on each of the last school days with a register.
     * The rate counts only classes that took a register that day.
     *
     * @return Collection<int, array{date: Carbon, rate: int, taken: int, classes: int}>
     */
    public function attendanceTrend(int $days = 10): Collection
    {
        if ($this->term === null) {
            return collect();
        }

        $classes = $this->arms()->count();

        return AttendanceRecord::query()
            ->where('term_id', $this->term->id)
            ->selectRaw('date, class_arm_id, status, count(*) as total')
            ->groupBy('date', 'class_arm_id', 'status')
            ->get()
            ->groupBy(fn (AttendanceRecord $row) => Carbon::parse($row->getRawOriginal('date'))->toDateString())
            ->sortKeys()
            ->take(-$days)
            ->map(function (Collection $group, string $date) use ($classes): array {
                $in = $group->filter(fn (AttendanceRecord $row) => $row->status->isPresent())->sum('total');

                return [
                    'date' => Carbon::parse($date),
                    'rate' => (int) round($in / max(1, $group->sum('total')) * 100),
                    'taken' => $group->pluck('class_arm_id')->unique()->count(),
                    'classes' => $classes,
                ];
            })
            ->values();
    }

    /**
     * Money: what has come in this term, how parents paid it, this term's bills, what is owed overall,
     * and recent collections.
     *
     * "Collected" is the Cashflow page's "Fees in": confirmed payments in the term's cashflow window,
     * whichever term they paid for. The method split comes from the same payments, so it adds up to it.
     * "Paid" is how much of this term's own bills has been settled, which is what the rate measures.
     *
     * @return array{billed: int, paid: int, collected: int, rate: ?int, from: ?Carbon, outstanding: int, debtors: int, today: int, weekly: list<array{label: string, amount: int}>, methods: array<string, int>}
     */
    public function fees(): array
    {
        $termInvoices = Invoice::query()->where('term_id', $this->term->id ?? 0)->where('status', '!=', InvoiceStatus::Void);
        $billed = (int) (clone $termInvoices)->sum('total');
        $paid = (int) (clone $termInvoices)->sum('amount_paid');
        $period = $this->term ? CashflowPeriod::forTerm($this->term) : null;
        $open = Invoice::query()->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::PartPaid]);

        $confirmed = Payment::query()->where('status', PaymentStatus::Confirmed);
        $since = today()->startOfWeek(Carbon::MONDAY)->subWeeks(7);
        $recent = (clone $confirmed)->where('paid_at', '>=', $since)->get(['amount', 'paid_at']);

        $weekly = [];

        for ($week = 0; $week < 8; $week++) {
            $start = $since->copy()->addWeeks($week);
            $weekly[] = [
                'label' => $start->format('j M'),
                'amount' => (int) $recent->filter(fn (Payment $payment) => $payment->paid_at?->betweenIncluded($start, $start->copy()->endOfWeek(Carbon::SUNDAY)))->sum('amount'),
            ];
        }

        return [
            'billed' => $billed,
            'paid' => $paid,
            'collected' => $period?->income() ?? 0,
            'rate' => $billed > 0 ? (int) floor($paid / $billed * 100) : null,
            'from' => $period?->from,
            'outstanding' => (int) ((clone $open)->sum('total') - (clone $open)->sum('amount_paid')),
            'debtors' => (clone $open)->distinct()->count('student_id'),
            'today' => (int) (clone $confirmed)->whereDate('paid_at', today())->sum('amount'),
            'weekly' => $weekly,
            'methods' => $period?->incomeByMethod() ?? [],
        ];
    }

    /**
     * @return Collection<int, Payment>
     */
    public function recentPayments(int $limit = 6): Collection
    {
        return Payment::query()->with('student')->where('status', PaymentStatus::Confirmed)->latest('paid_at')->latest('id')->limit($limit)->get();
    }

    /**
     * How far score entry and result publishing have got this term. A class subject counts as
     * entered only when every student has every CA and exam score, and the rate is scores in
     * against scores expected, the same measure as the broadsheet and the Reports page.
     *
     * @return array{subjects: int, scored: int, rate: ?int, classes: int, published: int, unscored: Collection<int, ClassSubject>}
     */
    public function results(): array
    {
        $classSizes = $this->arms()->pluck('enrolments_count', 'id');
        $classSubjects = ClassSubject::query()->with(['subject', 'classArm.level', 'teacher'])->whereIn('class_arm_id', $classSizes->keys())->get();
        $componentCount = AssessmentComponent::query()->count();
        $entered = Score::query()->where('term_id', $this->term->id ?? 0)->whereIn('class_subject_id', $classSubjects->modelKeys())
            ->selectRaw('class_subject_id, count(*) as total')->groupBy('class_subject_id')->pluck('total', 'class_subject_id');

        $expectedFor = fn (ClassSubject $classSubject): int => (int) ($classSizes[$classSubject->class_arm_id] ?? 0) * $componentCount;
        $enteredFor = fn (ClassSubject $classSubject): int => min((int) ($entered[$classSubject->id] ?? 0), $expectedFor($classSubject));
        $isComplete = fn (ClassSubject $classSubject): bool => $expectedFor($classSubject) > 0 && $enteredFor($classSubject) >= $expectedFor($classSubject);
        $expected = $classSubjects->sum($expectedFor);

        return [
            'subjects' => $classSubjects->count(),
            'scored' => $classSubjects->filter($isComplete)->count(),
            'rate' => $expected > 0 ? (int) floor($classSubjects->sum($enteredFor) / $expected * 100) : null,
            'classes' => $classSizes->count(),
            'published' => ResultPublication::query()->where('term_id', $this->term->id ?? 0)->count(),
            'unscored' => $classSubjects->reject($isComplete)->values(),
        ];
    }

    /**
     * Open applications by stage.
     *
     * @return array<string, int>
     */
    public function admissions(): array
    {
        $counts = Applicant::query()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(['new', 'exam', 'offered'])->mapWithKeys(fn (string $stage) => [
            $stage => (int) collect(ApplicantStatus::inStage($stage))->sum(fn (ApplicantStatus $status) => $counts[$status->value] ?? 0),
        ])->all();
    }
}
