<?php

namespace App\Actions\Billing;

use App\Enums\SchoolInvoiceStatus;
use App\Enums\SchoolRole;
use App\Models\School;
use App\Models\SchoolInvoice;
use App\Models\User;
use App\Notifications\SchoolInvoiceNotification;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * Email a Ta'aleem invoice to the school's admins and the school's own address.
 */
class SendSchoolInvoice
{
    public function handle(SchoolInvoice $invoice): void
    {
        $school = $invoice->school;
        $admins = $this->schoolAdmins($school);
        Notification::send($admins, new SchoolInvoiceNotification($invoice));

        if (filled($school->email) && ! $admins->contains('email', $school->email)) {
            Notification::route('mail', $school->email)->notify(new SchoolInvoiceNotification($invoice));
        }

        $invoice->update(['status' => SchoolInvoiceStatus::Sent]);
    }

    /**
     * @return Collection<int, User>
     */
    private function schoolAdmins(School $school): Collection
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
}
