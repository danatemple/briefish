<?php

declare(strict_types=1);

use App\Enums\AuthCodePurpose;
use App\Mail\InvitationMail;
use App\Mail\LoginCodeMail;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Sends real mail through SMTP to the local Mailpit (docker/dev/compose.yaml) and reads it
 * back, to check the Mailables survive a real transport. Skipped where Mailpit isn't running.
 */
function mailpitUrl(): string
{
    $url = env('MAILPIT_URL', 'http://127.0.0.1:8026');

    return is_string($url) ? $url : 'http://127.0.0.1:8026';
}

it('delivers the email through SMTP', function (Closure $mailable, string $expectedText) {
    try {
        Http::timeout(1)->get(mailpitUrl().'/api/v1/info')->throw();
    } catch (Throwable) {
        $this->markTestSkipped('Mailpit is not running at '.mailpitUrl());
    }

    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => '127.0.0.1',
        'mail.mailers.smtp.port' => 1026,
    ]);
    $recipient = 'mailpit-'.Str::lower((string) Str::ulid()).'@example.test';

    Mail::to($recipient)->sendNow($mailable($recipient));

    $found = null;

    foreach (range(1, 20) as $attempt) {
        $found = Http::get(mailpitUrl().'/api/v1/search', ['query' => "to:{$recipient}"])->json('messages.0.ID');

        if ($found !== null) {
            break;
        }

        usleep(100_000);
    }

    expect($found)->not->toBeNull();

    $message = Http::get(mailpitUrl()."/api/v1/message/{$found}")->json();

    expect($message['To'][0]['Address'])->toBe($recipient)
        ->and($message['Text'])->toContain($expectedText);
})->with([
    'invitation' => [fn (string $to) => new InvitationMail($to, 'Acme', 'Admin Ada', accountIsNew: true), 'Admin Ada has added you to Acme'],
    'login code' => [fn () => new LoginCodeMail('123456', AuthCodePurpose::Login), '123456'],
])->group('mailpit');
