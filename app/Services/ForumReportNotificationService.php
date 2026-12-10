<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\ForumReport;
use App\Models\User;
use App\Notifications\ForumReportNotification;

class ForumReportNotificationService
{
    // FR-L35, FR-A15: send one database notification per pending report to every active Admin.
    public function notifyAdmins(ForumReport $report): void
    {
        User::query()
            ->where('role', Role::Admin->value)
            ->each(function (User $admin) use ($report): void {
                $alreadyNotified = $admin->notifications()
                    ->where('type', ForumReportNotification::class)
                    ->where('data->report_id', $report->id)
                    ->exists();

                if (! $alreadyNotified) {
                    $admin->notify(new ForumReportNotification($report));
                }
            });
    }
}
