<?php

namespace App\Support\Admissions;

use App\Models\Applicant;
use App\Models\EntranceExamSitting;
use App\Models\School;
use App\Models\User;
use App\Notifications\EntranceExamInvitation;
use Illuminate\Support\Facades\Notification;

/**
 * Telling a family about an entrance exam: the school's exam room link and the
 * applicant's code, written once for WhatsApp (sent from the staff member's own
 * phone) and for email (sent by Ta'aleem).
 */
final class ExamInvite
{
    /**
     * The page every candidate opens and types their code into: at home, or on the
     * school's computers on exam day.
     */
    public static function roomLink(School $school): string
    {
        return route('exam.show', ['school' => $school->slug]);
    }

    public static function message(School $school, EntranceExamSitting $sitting): string
    {
        $applicant = $sitting->applicant;
        $exam = $sitting->exam;
        $when = $applicant->exam_at ? ' on '.$applicant->exam_at->format('l j F, g:ia') : '';

        $lines = [
            self::greeting($applicant).',',
            '',
            "{$applicant->first_name} is booked for {$school->name}’s entrance exam ({$exam->title}){$when}.",
        ];

        if ($exam->isOnline()) {
            array_push($lines,
                '',
                'Open '.self::roomLink($school),
                'and type this code: '.$sitting->displayCode(),
                '',
                'The code works until '.$sitting->code_expires_at->format('j F').' and can be used once.',
            );
        } else {
            array_push($lines, '', 'It is written on paper at the school. Exam code: '.$sitting->displayCode());
        }

        $lines[] = '';
        $lines[] = $school->name;

        return implode("\n", $lines);
    }

    public static function whatsAppUrl(School $school, EntranceExamSitting $sitting): ?string
    {
        $phone = User::normalisePhone($sitting->applicant->guardian_phone);

        return $phone ? 'https://wa.me/'.ltrim($phone, '+').'?text='.rawurlencode(self::message($school, $sitting)) : null;
    }

    /**
     * Email the parent, if the application has an email address. Returns whether it went.
     */
    public static function email(School $school, EntranceExamSitting $sitting): bool
    {
        $applicant = $sitting->applicant;

        if (blank($applicant->guardian_email)) {
            return false;
        }

        Notification::route('mail', [(string) $applicant->guardian_email => $applicant->guardianName()])
            ->notify(new EntranceExamInvitation(
                schoolName: $school->name,
                childName: $applicant->first_name,
                examTitle: $sitting->exam->title,
                examAt: $applicant->exam_at?->format('l j F, g:ia'),
                online: $sitting->exam->isOnline(),
                link: self::roomLink($school),
                code: $sitting->displayCode(),
                codeExpires: $sitting->code_expires_at->format('l j F'),
                parentName: trim(($applicant->guardian_title ? $applicant->guardian_title.' ' : '').$applicant->guardian_last_name) ?: null,
                schoolEmail: $school->email,
            ));

        return true;
    }

    private static function greeting(Applicant $applicant): string
    {
        return $applicant->guardian_title ? "Dear {$applicant->guardian_title} {$applicant->guardian_last_name}" : "Dear {$applicant->guardian_first_name}";
    }
}
