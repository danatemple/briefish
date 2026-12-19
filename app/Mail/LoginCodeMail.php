<?php

declare(strict_types=1);

namespace App\Mail;

use App\Auth\LoginCodes;
use App\Enums\AuthCodePurpose;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use Spatie\Multitenancy\Jobs\NotTenantAware;

class LoginCodeMail extends Mailable implements NotTenantAware, ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public string $code, public AuthCodePurpose $purpose) {}

    public function envelope(): Envelope
    {
        $app = config()->string('app.name');

        return new Envelope(subject: match ($this->purpose) {
            AuthCodePurpose::PasswordReset => "Your {$app} password reset code",
            AuthCodePurpose::Signup => "Your code to join {$app}",
            default => "Your {$app} login code",
        });
    }

    public function content(): Content
    {
        return new Content(markdown: 'mail.login-code', with: [
            'appName' => config()->string('app.name'),
            'minutes' => LoginCodes::MINUTES_VALID,
            'forPasswordReset' => $this->purpose === AuthCodePurpose::PasswordReset,
            'forSignup' => $this->purpose === AuthCodePurpose::Signup,
        ]);
    }
}
