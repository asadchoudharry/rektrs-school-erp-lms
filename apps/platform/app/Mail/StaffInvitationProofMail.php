<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\SerializesModels;

final class StaffInvitationProofMail extends Mailable
{
    use Queueable;
    use SerializesModels;

    public function __construct(
        public readonly string $verificationProof,
        public readonly string $expiresAt,
    ) {}

    public function build(): self
    {
        return $this->subject('Verify your school staff invitation')
            ->view('mail.staff-invitation-proof');
    }
}
