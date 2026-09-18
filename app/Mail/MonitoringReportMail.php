<?php

namespace App\Mail;

use App\Models\MonitoringReport;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class MonitoringReportMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly MonitoringReport $report) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Report PC '.$this->report->period_start->format('m/Y').' - '.$this->report->customer->name,
        );
    }

    public function content(): Content
    {
        return new Content(htmlString: (string) $this->report->html);
    }
}
