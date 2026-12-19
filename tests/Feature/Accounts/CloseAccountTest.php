<?php

declare(strict_types=1);

use App\Actions\Accounts\CloseAccount;
use Illuminate\Support\Facades\DB;

it('X3: closes an account: scrubs the email, removes the password, ends its sessions, keeps the name', function () {
    $cai = account('creator.cai@acme.test');
    $ada = account('admin.ada@acme.test');
    DB::connection('landlord')->table('sessions')->insert([
        ['id' => 'cai-session', 'user_id' => $cai->id, 'payload' => '', 'last_activity' => now()->getTimestamp()],
        ['id' => 'ada-session', 'user_id' => $ada->id, 'payload' => '', 'last_activity' => now()->getTimestamp()],
    ]);

    app(CloseAccount::class)->handle($cai, closedBy: account('super.sam@briefish.test'));

    expect($cai->refresh())
        ->email->toBe("closed-{$cai->id}@closed.invalid")
        ->password->toBeNull()
        ->name->toBe('Creator Cai')
        ->closed_by->toBe(account('super.sam@briefish.test')->id)
        ->and($cai->isClosed())->toBeTrue()
        ->and(DB::connection('landlord')->table('sessions')->pluck('id')->all())->toBe(['ada-session']);
});

it('X3: closing an account twice changes nothing the second time', function () {
    $cai = account('creator.cai@acme.test');
    app(CloseAccount::class)->handle($cai);
    $closedAt = $cai->refresh()->closed_at;

    $this->travel(1)->day();
    app(CloseAccount::class)->handle($cai, closedBy: account('super.sam@briefish.test'));

    expect($cai->refresh())
        ->closed_at->toEqual($closedAt)
        ->closed_by->toBeNull();
});
