<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Every in-app notification of the Notification Centre. Stored in the
 * notifications table (recipient, type, title, description, related record,
 * received / read timestamps) and optionally emailed.
 */
class SystemNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public const TYPES = [
        'report_received' => 'New report received',
        'report_generated' => 'Report generated',
        'report_delivered' => 'Report delivered',
        'report_failed' => 'Report delivery failed',
        'missing_submission' => 'Missing campus submission',
        'daily_reminder' => 'Daily reminder',
        'correction_request' => 'Correction request',
        'correction_approved' => 'Correction approved',
        'correction_rejected' => 'Correction rejected',
        'record_locked' => 'Record locked',
        'record_rejected' => 'Record returned',
        'approval_required' => 'Approval required',
        'system_alert' => 'System alert',
    ];

    /**
     * @param  array{type?: string, id?: int|string, reference?: string}  $related
     */
    public function __construct(
        public string $category,
        public string $title,
        public string $message,
        public ?string $url = null,
        public array $related = [],
        public bool $sendMail = false,
    ) {
        $this->afterCommit();
    }

    public function via(object $notifiable): array
    {
        return $this->sendMail ? ['database', 'mail'] : ['database'];
    }

    public function databaseType(object $notifiable): string
    {
        return $this->category;
    }

    public function toArray(object $notifiable): array
    {
        return [
            'category' => $this->category,
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'related' => $this->related,
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject($this->title.' · '.config('ksg.system_short_name'))
            ->greeting('Dear '.$notifiable->name.',')
            ->line($this->message);

        if ($this->url) {
            $mail->action('Open in the system', $this->url);
        }

        return $mail->salutation('Regards, '.config('ksg.institution'));
    }
}
