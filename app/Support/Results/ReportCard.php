<?php

namespace App\Support\Results;

use App\Models\Enrolment;
use App\Models\Guardian;
use App\Models\ReportTrait;
use App\Models\ResultPublication;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Student;
use App\Models\Term;
use App\Models\TermReport;
use App\Models\User;
use App\Support\Attendance\AttendanceSummary;
use Illuminate\Support\Facades\URL;

/**
 * One student's report card for a term: everything the report card page shows, and the
 * signed link a parent can open (or forward on WhatsApp) to read it without signing in,
 * once the class's results are published.
 */
final class ReportCard
{
    /**
     * How long a shared report card link works. Opening it also asks for the parent's phone
     * number, so a forwarded link alone does not show a child's results.
     */
    public const LINK_DAYS = 14;

    /**
     * The report card page's data, or null when the student was not in a class that session
     * (or, when $publishedOnly, the class's results are not out).
     *
     * @return array<string, mixed>|null
     */
    public static function data(Student $student, Term $term, bool $publishedOnly = false): ?array
    {
        $enrolment = Enrolment::query()
            ->where('student_id', $student->id)
            ->where('academic_session_id', $term->academic_session_id)
            ->with('classArm.level', 'classArm.formTeacher')
            ->first();

        if ($enrolment === null || ($publishedOnly && ! self::isPublished($term, $enrolment->class_arm_id))) {
            return null;
        }

        $calculator = app(ResultCalculator::class);
        $results = $calculator->forClass($enrolment->classArm, $term);
        $row = $results->forStudent($student->id);

        if ($row === null) {
            return null;
        }

        $isFinalTerm = $term->isFinal();

        return [
            'results' => $results,
            'row' => $row,
            'student' => $student->load('guardians'),
            'report' => TermReport::query()->where('term_id', $term->id)->where('enrolment_id', $enrolment->id)->first(),
            'traits' => ReportTrait::query()->orderBy('category')->orderBy('position')->get(),
            'session' => $isFinalTerm ? ($calculator->sessionSoFar($enrolment->classArm, $term, $results)[$enrolment->id] ?? null) : null,
            'sessionTerms' => $isFinalTerm ? Term::query()->where('academic_session_id', $term->academic_session_id)->where('sequence', '<=', $term->sequence)->orderBy('sequence')->get() : collect(),
            'nextLevel' => $isFinalTerm ? $enrolment->classArm->level->nextLevel() : null,
            'register' => AttendanceSummary::forTerm($term, [$enrolment->id])[$enrolment->id],
            'registerDays' => AttendanceSummary::daysTaken($term, $enrolment->class_arm_id),
            'showPositions' => (bool) SchoolSetting::valueFor('show_positions'),
        ];
    }

    public static function isPublished(Term $term, int $classArmId): bool
    {
        return ResultPublication::query()->where('term_id', $term->id)->where('class_arm_id', $classArmId)->exists();
    }

    /**
     * Whether this browser may open the student's report card from a link: it proved it is
     * the family (the parent's phone number, or a result-checker PIN), or it is signed in as
     * the student's parent.
     */
    public static function linkUnlocked(Student $student, ?User $user): bool
    {
        if (session()->get(self::accessKey($student)) === true) {
            return true;
        }

        return $user?->guardianRecord()?->students()->whereKey($student->id)->exists() ?? false;
    }

    /**
     * Let this browser open the student's report card links for the rest of the session.
     */
    public static function unlockLink(Student $student): void
    {
        session()->put(self::accessKey($student), true);
    }

    /**
     * The parents' phone numbers the school has for the student, in +234 form.
     *
     * @return list<string>
     */
    public static function familyPhones(Student $student): array
    {
        return $student->guardians()->pluck('phone')
            ->map(fn (?string $phone) => User::normalisePhone($phone))
            ->filter()->unique()->values()->all();
    }

    private static function accessKey(Student $student): string
    {
        return 'report-card-access.'.$student->ulid;
    }

    /**
     * A link to the report card for parents. It works for LINK_DAYS days, and asks for the
     * parent's phone number before it shows anything.
     */
    public static function link(School $school, Student $student, Term $term): string
    {
        return URL::temporarySignedRoute('report-card.show', now()->addDays(self::LINK_DAYS), [
            'school' => $school->slug,
            'student' => $student->ulid,
            'term' => $term->id,
        ]);
    }

    /**
     * Open WhatsApp on the sender's phone with a message to the parent and the link.
     */
    public static function whatsAppUrl(School $school, Student $student, Term $term, ?Guardian $guardian): ?string
    {
        $phone = User::normalisePhone($guardian?->phone);

        if ($phone === null) {
            return null;
        }

        $greeting = $guardian?->title ? "Dear {$guardian->title} {$guardian->last_name}," : 'Dear Parent,';
        $message = implode("\n", [
            $greeting,
            '',
            "{$student->first_name}’s {$term->name} report card is ready:",
            self::link($school, $student, $term),
            '',
            $school->name,
        ]);

        return 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode($message);
    }
}
