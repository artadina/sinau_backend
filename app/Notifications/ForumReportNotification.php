<?php

namespace App\Notifications;

use App\Models\ForumReport;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class ForumReportNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly ForumReport $report) {}

    // FR-A15: deliver forum report notifications through the existing database inbox.
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    // FR-L35, FR-A15: notify Admin without copying reporter or learner data into notification payloads.
    public function toArray(object $notifiable): array
    {
        return [
            'event' => 'forum_report',
            'message' => 'Learner melaporkan posting forum. Mohon tinjau laporan.',
            'report_id' => $this->report->id,
            'post_id' => $this->report->post_id,
            'module_id' => $this->report->post?->module_id,
        ];
    }
}
