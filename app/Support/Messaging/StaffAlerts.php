<?php

namespace App\Support\Messaging;

use App\Enums\AnnouncementAudience;
use App\Enums\SchoolRole;
use App\Models\Announcement;
use App\Models\User;

/**
 * In-app notices for school admins, such as payroll gaps the bursar cannot fix.
 */
final class StaffAlerts
{
    public function notifySchoolAdmins(string $title, string $body): int
    {
        $admins = User::role(SchoolRole::SchoolAdmin->value)->get();
        $sent = 0;

        foreach ($admins as $admin) {
            Announcement::query()->create([
                'title' => mb_substr($title, 0, 150),
                'body' => $body,
                'audience' => AnnouncementAudience::Staff,
                'recipient_user_id' => $admin->id,
                'is_pinned' => false,
                'published_at' => now(),
            ]);
            $sent++;
        }

        return $sent;
    }
}
