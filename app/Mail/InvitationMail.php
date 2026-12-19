<?php

declare(strict_types=1);

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Spatie\Multitenancy\Jobs\NotTenantAware;

/**
 * Spec I1 and I2. The link only opens the login page with the address filled in: no
 * email link carries anything that acts when opened, so mail scanners can't use it up.
 */
class InvitationMail extends Mailable implements NotTenantAware, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $email,
        public string $tenantName,
        public string $invitedByName,
        public bool $accountIsNew,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "You're invited to {$this->tenantName} on ".config()->string('app.name'));
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.invitation', with: [
            'appName' => config()->string('app.name'),
            'loginUrl' => route('login', ['email' => $this->email]),
        ]);
    }
}
