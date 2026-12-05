<?php

namespace App\Support\Inbox;

use App\Enums\InboxTopic;
use App\Models\ClassArm;
use App\Models\Enrolment;
use App\Models\InboxMessage;
use App\Models\InboxThread;
use App\Models\User;
use App\Notifications\InboxReplyMail;
use App\Support\Realtime\Live;
use App\Support\Tenancy\CurrentSchool;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Parents' messages to the school, and who on the staff answers them:
 * - inbox.manage (school admin, principal, head teacher): every message;
 * - the bursary (finance.view): messages about fees;
 * - a form teacher: messages about the children in their class.
 */
final class Inbox
{
    public function __construct(private CurrentSchool $currentSchool) {}

    /**
     * Whether this member of staff answers any parents' messages.
     */
    public static function answers(User $user): bool
    {
        return $user->canAny(['inbox.manage', 'finance.view']) || (bool) $user->staffRecord()?->formClasses()->exists();
    }

    /**
     * The threads this member of staff can read and answer.
     *
     * @return Builder<InboxThread>
     */
    public function visibleTo(User $user): Builder
    {
        $query = InboxThread::query();

        if ($user->can('inbox.manage')) {
            return $query;
        }

        $arms = $user->staffRecord()?->formClasses()->pluck('id')->all() ?? [];
        $finance = $user->can('finance.view');

        if ($arms === [] && ! $finance) {
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $query) use ($arms, $finance): void {
            if ($finance) {
                $query->orWhere('topic', InboxTopic::Fees);
            }

            if ($arms !== []) {
                $query->orWhereIn('student_id', Enrolment::query()->whereIn('class_arm_id', $arms)
                    ->whereHas('academicSession', fn (Builder $query) => $query->where('is_current', true))
                    ->select('student_id'));
            }
        });
    }

    public function canSee(InboxThread $thread, User $user): bool
    {
        return $this->visibleTo($user)->whereKey($thread->id)->exists();
    }

    /**
     * Open threads where the family wrote last: the sidebar badge for staff.
     */
    public function awaiting(User $user): int
    {
        return $this->visibleTo($user)->whereNull('closed_at')->where('last_from_school', false)->count();
    }

    /**
     * Replies from the school the parent hasn't opened: the badge in the portal.
     */
    public function unreadForFamily(User $user): int
    {
        $guardian = $user->guardianRecord();

        return $guardian === null ? 0 : InboxThread::query()
            ->where('guardian_id', $guardian->id)
            ->where('last_from_school', true)
            ->where(fn (Builder $query) => $query->whereNull('family_read_at')->orWhereColumn('family_read_at', '<', 'last_message_at'))
            ->count();
    }

    /**
     * Add a message to the thread (from the family or the school) and tell whoever has it open.
     */
    public function post(InboxThread $thread, User $user, string $body, bool $fromSchool): InboxMessage
    {
        $message = DB::transaction(function () use ($thread, $user, $body, $fromSchool): InboxMessage {
            $message = $thread->messages()->create(['user_id' => $user->id, 'from_school' => $fromSchool, 'body' => trim($body)]);

            $thread->update([
                'last_message_at' => $message->created_at,
                'last_from_school' => $fromSchool,
                // A parent's new message reopens a closed thread; a reply leaves it as it is.
                'closed_at' => $fromSchool ? $thread->closed_at : null,
                'closed_by' => $fromSchool ? $thread->closed_by : null,
                'family_read_at' => $fromSchool ? null : now(),
            ]);

            return $message;
        });

        if ($fromSchool) {
            $this->emailFamily($thread, $message, $user);
        }

        $this->ping($thread);

        return $message;
    }

    /**
     * Push "this thread changed" to the parent and every member of staff who can see it.
     */
    public function ping(InboxThread $thread): void
    {
        $school = $this->currentSchool->getOrFail();

        Live::ping('inbox', [...$this->staffIds($thread), $thread->user_id ?? 0], ['school' => $school->id, 'thread' => $thread->ulid]);
    }

    /**
     * User ids of the staff who can see this thread.
     *
     * @return list<int>
     */
    public function staffIds(InboxThread $thread): array
    {
        $ids = User::query()->permission('inbox.manage')->pluck('id');

        if ($thread->topic === InboxTopic::Fees) {
            $ids = $ids->merge(User::query()->permission('finance.view')->pluck('id'));
        }

        if ($thread->student_id) {
            $arm = Enrolment::query()->where('student_id', $thread->student_id)
                ->whereHas('academicSession', fn (Builder $query) => $query->where('is_current', true))
                ->value('class_arm_id');
            $teacher = $arm ? ClassArm::query()->with('formTeacher')->find($arm)?->formTeacher?->user_id : null;
            $ids = $teacher ? $ids->push($teacher) : $ids;
        }

        return $ids->map(fn ($id) => (int) $id)->unique()->values()->all();
    }

    /**
     * The parent hears about the reply by email, with a link back to the conversation.
     */
    private function emailFamily(InboxThread $thread, InboxMessage $message, User $by): void
    {
        $thread->loadMissing('guardian');
        $email = $thread->guardian?->email;

        if (blank($email)) {
            return;
        }

        $school = $this->currentSchool->getOrFail();

        Notification::route('mail', [(string) $email => $thread->guardian->fullName()])->notify(new InboxReplyMail(
            schoolName: $school->name,
            schoolEmail: $school->email,
            parentName: $thread->guardian->fullName(),
            subject: $thread->subject,
            staffName: $by->name,
            body: $message->body,
            url: route('school.portal.messages.show', ['school' => $school->slug, 'thread' => $thread]),
        ));
    }
}
