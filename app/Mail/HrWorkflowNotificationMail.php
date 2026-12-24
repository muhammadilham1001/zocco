<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class HrWorkflowNotificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $heading,
        public string $summary,
        public string $actionUrl,
        public string $actionLabel,
        public array $details,
    ) {}

    public function build(): static
    {
        return $this->subject($this->heading)->view('emails.hr-workflow-notification');
    }
}
