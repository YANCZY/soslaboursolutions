<?php

namespace App\Mail\Approvals;

use Barryvdh\DomPDF\Facade\Pdf;
use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ApprovalSubmissionMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly string $kind,
        public readonly string $company,
        public readonly string $submittedBy,
        public readonly array $dates,
        public readonly array $rows,
        public readonly string $approvalUrl,
        public readonly ?int $totalWorkingSeconds = null,
        public readonly ?float $totalCost = null,
        public readonly ?array $timesheet = null,
    ) {}

    public function envelope(): Envelope
    {
        $first = Carbon::parse($this->dates[0])->format('d M Y');
        $last = Carbon::parse($this->dates[array_key_last($this->dates)])->format('d M Y');
        $period = $first === $last ? $first : "{$first} to {$last}";

        return new Envelope(subject: "{$this->kind} for approval - {$this->company} ({$period})");
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.approvals.submission',
            with: [
                'totalWorkingSeconds' => $this->totalWorkingSeconds ?? null,
                'totalCost' => $this->totalCost ?? null,
            ],
        );
    }

    public function attachments(): array
    {
        if (($this->timesheet ?? null) === null) {
            return [];
        }

        $name = trim((string) preg_replace('/[^A-Za-z0-9_-]+/', '_', $this->timesheet['name']), '_');
        $filename = ($name !== '' ? $name : 'Employee').'_Timesheet.pdf';

        return [Attachment::fromData(
            fn () => Pdf::loadView('pdf.approvals.attendance-timesheet', [
                'timesheet' => $this->timesheet,
            ])->setPaper('a4', 'landscape')->output(),
            $filename,
        )->withMime('application/pdf')];
    }
}
