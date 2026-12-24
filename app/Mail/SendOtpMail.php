<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

class SendOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $otp,
        public string $purpose,
    ) {}

    public function build(): static
    {
        $subject = $this->purpose === 'registration'
            ? 'Verifikasi Akun Zocco Coffee'
            : 'Reset Password Zocco Coffee';

        return $this->subject($subject)->view('emails.otp-code');
    }
}
