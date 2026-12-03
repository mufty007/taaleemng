<?php

namespace App\Support\Admissions;

use App\Enums\ApplicantStatus;
use App\Models\Applicant;
use App\Models\FeeStructure;
use App\Models\School;
use App\Models\SchoolSetting;
use App\Models\Term;
use App\Models\User;
use App\Notifications\AdmissionLetterNotification;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

/**
 * An offer of admission: the letter the school prints or sends (its wording, the first
 * term's fees for the class, the date to accept by and who signs it), and the signed link
 * a family opens to read and accept it without signing in.
 *
 * @phpstan-type FeeRow array{name: string, amount: int, optional: bool}
 */
final class AdmissionLetter
{
    /** How long the family's link to the letter works. */
    public const LINK_DAYS = 60;

    /**
     * @param  list<string>  $paragraphs
     * @param  Collection<int, FeeRow>  $fees
     */
    public function __construct(
        public readonly Applicant $applicant,
        public readonly array $paragraphs,
        public readonly Collection $fees,
        public readonly ?Term $feeTerm,
        public readonly Carbon $date,
        public readonly Carbon $acceptBy,
        public readonly ?Carbon $resumption,
        public readonly ?string $signatoryName,
        public readonly string $signatoryTitle,
    ) {}

    /**
     * Applicants who can be sent a letter: offered a place, accepted it, or since enrolled.
     */
    public static function applies(Applicant $applicant): bool
    {
        return in_array($applicant->status, [ApplicantStatus::Offered, ApplicantStatus::Accepted, ApplicantStatus::Enrolled], true);
    }

    public static function for(Applicant $applicant, School $school): self
    {
        $applicant->loadMissing(['classLevel', 'academicSession']);

        $date = ($applicant->offered_at ?? now())->copy();
        $acceptBy = $date->copy()->addDays(max(1, (int) SchoolSetting::valueFor('letter_accept_days')));
        $resumption = filled(SchoolSetting::valueFor('letter_resumption_date')) ? Carbon::parse((string) SchoolSetting::valueFor('letter_resumption_date')) : null;
        $feeTerm = Term::query()->where('academic_session_id', $applicant->academic_session_id)->orderBy('sequence')->first() ?? Term::current();

        $replacements = [
            '{name}' => $applicant->fullName(),
            '{first_name}' => $applicant->first_name,
            '{class}' => $applicant->classLevel->name,
            '{session}' => $applicant->academicSession->name,
            '{resumption_date}' => $resumption?->format('l j F Y') ?? 'the date the school will confirm',
            '{accept_by}' => $acceptBy->format('l j F Y'),
            '{school}' => $school->name,
            '{parent}' => $applicant->guardianName(),
        ];

        $body = strtr((string) SchoolSetting::valueFor('letter_body'), $replacements);
        $paragraphs = array_values(array_filter(array_map('trim', preg_split('/\R{2,}/', $body) ?: [])));

        return new self(
            applicant: $applicant,
            paragraphs: $paragraphs,
            fees: $feeTerm ? self::fees($feeTerm, $applicant->class_level_id) : collect(),
            feeTerm: $feeTerm,
            date: $date,
            acceptBy: $acceptBy,
            resumption: $resumption,
            signatoryName: SchoolSetting::valueFor('letter_signatory_name'),
            signatoryTitle: (string) (SchoolSetting::valueFor('letter_signatory_title') ?: 'Principal'),
        );
    }

    /**
     * The first term's fees for the class, compulsory items first.
     *
     * @return Collection<int, FeeRow>
     */
    public static function fees(Term $term, int $classLevelId): Collection
    {
        return FeeStructure::query()
            ->with('feeItem')
            ->where('term_id', $term->id)
            ->where('class_level_id', $classLevelId)
            ->where('amount', '>', 0)
            ->whereHas('feeItem', fn ($query) => $query->where('is_active', true))
            ->get()
            ->sortBy(fn (FeeStructure $row) => [(int) $row->feeItem->is_optional, $row->feeItem->position])
            ->map(fn (FeeStructure $row): array => ['name' => $row->feeItem->name, 'amount' => $row->amount, 'optional' => (bool) $row->feeItem->is_optional])
            ->values();
    }

    /**
     * Compulsory fees only: what the family must pay to take up the place.
     */
    public function total(): int
    {
        return (int) $this->fees->where('optional', false)->sum('amount');
    }

    /**
     * The link the family opens to read (and accept) the letter. No sign-in needed.
     */
    public static function link(School $school, Applicant $applicant): string
    {
        return URL::temporarySignedRoute('offer.show', now()->addDays(self::LINK_DAYS), ['school' => $school->slug, 'applicant' => $applicant->ulid]);
    }

    public static function message(School $school, Applicant $applicant): string
    {
        $greeting = $applicant->guardian_title ? "Dear {$applicant->guardian_title} {$applicant->guardian_last_name}" : "Dear {$applicant->guardian_first_name}";

        return implode("\n", [
            $greeting.',',
            '',
            "Congratulations! {$applicant->first_name} has been offered admission into {$applicant->classLevel->name} at {$school->name}.",
            '',
            'Read and accept the admission letter here:',
            self::link($school, $applicant),
            '',
            $school->name,
        ]);
    }

    public static function whatsAppUrl(School $school, Applicant $applicant): ?string
    {
        $phone = User::normalisePhone($applicant->guardian_phone);

        return $phone ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode(self::message($school, $applicant)) : null;
    }

    /**
     * Email the letter's link to the parent, if the application has an email address.
     */
    public static function email(School $school, Applicant $applicant): bool
    {
        if (blank($applicant->guardian_email)) {
            return false;
        }

        $letter = self::for($applicant, $school);

        Notification::route('mail', [(string) $applicant->guardian_email => $applicant->guardianName()])
            ->notify(new AdmissionLetterNotification(
                schoolName: $school->name,
                childName: $applicant->fullName(),
                className: $applicant->classLevel->name,
                sessionName: $applicant->academicSession->name,
                acceptBy: $letter->acceptBy->format('l j F Y'),
                fees: $letter->total() > 0 ? Money::format($letter->total()) : null,
                link: self::link($school, $applicant),
                parentName: trim(($applicant->guardian_title ? $applicant->guardian_title.' ' : '').$applicant->guardian_last_name) ?: null,
                schoolEmail: $school->email,
            ));

        $applicant->update(['letter_sent_at' => now()]);

        return true;
    }
}
