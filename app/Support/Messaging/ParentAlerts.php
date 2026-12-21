<?php

namespace App\Support\Messaging;

use App\Enums\AnnouncementAudience;
use App\Models\Announcement;
use App\Models\Guardian;
use App\Models\Student;

/**
 * In-app notices for a student's parents. These show in the notice bell even
 * when email or SMS cannot be delivered.
 */
final class ParentAlerts
{
    public function send(Student $student, string $title, string $body): int
    {
        if (ParentMessenger::isMuted()) {
            return 0;
        }

        $userIds = $student->guardians()
            ->whereNotNull('user_id')
            ->orderByDesc('guardian_student.is_primary')
            ->orderBy('guardians.id')
            ->pluck('user_id')
            ->unique()
            ->values();

        $sent = 0;

        foreach ($userIds as $userId) {
            Announcement::query()->create([
                'title' => mb_substr($title, 0, 150),
                'body' => $body,
                'audience' => AnnouncementAudience::Parents,
                'recipient_user_id' => $userId,
                'is_pinned' => false,
                'published_at' => now(),
            ]);
            $sent++;
        }

        return $sent;
    }

    /**
     * How many parent logins would get a message for this class.
     *
     * @param  list<int>  $studentIds
     */
    public static function parentCount(array $studentIds): int
    {
        if ($studentIds === []) {
            return 0;
        }

        return Guardian::query()
            ->whereNotNull('user_id')
            ->whereHas('students', fn ($query) => $query->whereIn('students.id', $studentIds))
            ->pluck('user_id')
            ->unique()
            ->count();
    }
}
