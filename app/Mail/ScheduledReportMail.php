<?php

namespace App\Mail;

use App\Models\GeneratedReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Attachment;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;

class ScheduledReportMail extends Mailable
{
    use Queueable, SerializesModels;

    /** @param  Collection<int, GeneratedReport>  $reports */
    public function __construct(public string $scheduleName, public string $periodLabel, public string $recipientName, public Collection $reports) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->scheduleName.' – '.$this->periodLabel);
    }

    public function content(): Content
    {
        return new Content(markdown: 'emails.scheduled-report');
    }

    public function attachments(): array
    {
        return $this->reports
            ->filter(fn (GeneratedReport $r) => $r->path)
            ->map(fn (GeneratedReport $r) => Attachment::fromStorageDisk('local', $r->path)->as(basename($r->path)))
            ->values()
            ->all();
    }
}
