<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * To the moderators (config mail.moderation_address, info@climbing.ge) on every
 * new content report. Apple expects a report to be acted on within 24 hours.
 * Docs: docs/FUNCTIONS_DOCS/user/content_reports.md
 */
class ContentReportedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public array $info)
    {
    }

    // Sent by the supervisor queue worker, not inside the web request.
    public function viaQueues(): array
    {
        return ['mail' => 'emails'];
    }

    public function via($notifiable)
    {
        return ['mail'];
    }

    public function toMail($notifiable)
    {
        $type = str_replace('_', ' ', $this->info['type']);

        return (new MailMessage)
            ->subject('🚩 Reported ' . $type . ' #' . $this->info['content_id'] . ': ' . str_replace('_', ' ', $this->info['reason']))
            ->markdown('emails.content_report.admin_content_report', [
                'info'      => $this->info,
                'type_name' => $type,
            ]);
    }

    public function toArray($notifiable)
    {
        return $this->info;
    }
}
