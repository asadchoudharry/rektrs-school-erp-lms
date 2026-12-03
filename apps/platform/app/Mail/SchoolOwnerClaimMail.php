<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;

final class SchoolOwnerClaimMail extends Mailable
{
    public function __construct(public readonly string $claimUrl) {}

    public function build(): self
    {
        return $this->subject('Claim your school owner account')->view('mail.school-owner-claim');
    }
}
