<?php

namespace App\Console\Commands;

use App\Enums\MessageChannel;
use App\Enums\MessageKind;
use App\Enums\MessageStatus;
use App\Models\Enrolment;
use App\Models\MessageLog;
use App\Models\ResultPublication;
use App\Models\School;
use App\Models\Term;
use App\Support\Messaging\Sms\Sms;
use App\Support\Results\ReportCard;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * When mail only goes to the log, the message list must not say Sent.
 */
#[Signature('taaleem:reconcile-message-log')]
#[Description('Mark logged emails and texts as not sent when the mailer or SMS account cannot deliver them')]
class ReconcileMessageLog extends Command
{
    public const NOT_SENT = 'Email is not set up on this server, so the message was not sent.';

    public const SMS_NOT_SENT = 'SMS is not set up on the platform.';

    public function handle(CurrentSchool $currentSchool): int
    {
        $emails = 0;
        $texts = 0;
        $links = 0;

        foreach (School::query()->cursor() as $school) {
            $currentSchool->run($school, function () use ($school, &$emails, &$texts, &$links): void {
                if (self::mailGoesNowhere()) {
                    $emails += MessageLog::query()
                        ->where('channel', MessageChannel::Email)
                        ->where(function ($query): void {
                            $query->where('status', MessageStatus::Sent)
                                ->orWhere(function ($query): void {
                                    $query->where('status', MessageStatus::Failed)
                                        ->where(function ($query): void {
                                            $query->where('error', 'like', '%Termii%')
                                                ->orWhere('error', 'like', '%Insufficient balance%')
                                                ->orWhere('error', self::SMS_NOT_SENT);
                                        });
                                });
                        })
                        ->update([
                            'status' => MessageStatus::Failed,
                            'error' => self::NOT_SENT,
                            'sent_at' => null,
                        ]);
                }

                if (! Sms::configured()) {
                    $texts += MessageLog::query()
                        ->where('channel', MessageChannel::Sms)
                        ->where('status', MessageStatus::Sent)
                        ->update([
                            'status' => MessageStatus::Failed,
                            'error' => self::SMS_NOT_SENT,
                            'sent_at' => null,
                        ]);
                }

                $links += $this->fillResultsLinks($school);
            });
        }

        $this->info("Marked {$emails} emails and {$texts} texts as not sent.");
        $this->info("Added {$links} report-card links to results messages.");

        return self::SUCCESS;
    }

    /**
     * Seeded and older results messages may lack the signed report-card link.
     */
    private function fillResultsLinks(School $school): int
    {
        $filled = 0;

        MessageLog::query()
            ->with('student')
            ->where('kind', MessageKind::ResultsPublished)
            ->where(function ($query): void {
                $query->where(function ($query): void {
                    $query->where('channel', MessageChannel::Email)->whereNull('action_url');
                })->orWhere(function ($query): void {
                    $query->where('channel', MessageChannel::Sms)->where('body', 'not like', '%/report/%');
                });
            })
            ->each(function (MessageLog $message) use ($school, &$filled): void {
                $student = $message->student;
                $term = $student === null ? null : $this->latestPublishedTerm($student->id);

                if ($student === null || $term === null) {
                    return;
                }

                $link = ReportCard::link($school, $student, $term);

                if ($message->channel === MessageChannel::Email) {
                    $message->update([
                        'action_text' => 'Open the report card',
                        'action_url' => $link,
                    ]);
                } else {
                    $message->update([
                        'body' => rtrim((string) $message->body).' View: '.$link,
                    ]);
                }

                $filled++;
            });

        return $filled;
    }

    /**
     * The newest term whose class results are out for this student.
     */
    private function latestPublishedTerm(int $studentId): ?Term
    {
        $enrolments = Enrolment::query()->where('student_id', $studentId)->get(['class_arm_id', 'academic_session_id']);

        if ($enrolments->isEmpty()) {
            return null;
        }

        $publication = ResultPublication::query()
            ->whereIn('class_arm_id', $enrolments->pluck('class_arm_id'))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->get()
            ->first(function (ResultPublication $publication) use ($enrolments): bool {
                $term = Term::query()->find($publication->term_id);

                return $term !== null && $enrolments->contains(
                    fn (Enrolment $enrolment): bool => (int) $enrolment->class_arm_id === (int) $publication->class_arm_id
                        && (int) $enrolment->academic_session_id === (int) $term->academic_session_id,
                );
            });

        return $publication === null ? null : Term::query()->with('academicSession')->find($publication->term_id);
    }

    public static function mailGoesNowhere(): bool
    {
        $mailer = (string) config('mail.default');

        return $mailer === 'log' || ($mailer === 'smtp' && blank(config('mail.mailers.smtp.host')));
    }
}
