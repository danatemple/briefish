<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordLoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\EmailDomainController;
use App\Http\Controllers\ImpersonationController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\PeopleController;
use App\Http\Controllers\Profile\PasswordController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\TenantHomeController;
use App\Http\Controllers\TenantPickerController;
use App\Http\Middleware\EnterTenant;
use Illuminate\Support\Facades\Route;

Route::domain(config()->string('tenancy.apex_domain'))->group(function () {
    Route::redirect('/', '/tenants')->name('home');

    Route::get('login', [LoginController::class, 'show'])->name('login');
    Route::post('login/email', [LoginController::class, 'email'])->name('login.email');
    Route::post('login/code/send', [CodeLoginController::class, 'send'])->middleware('throttle:login-code-send')->name('login.code.send');
    Route::post('login/code', [CodeLoginController::class, 'store'])->middleware('throttle:code-check')->name('login.code');
    Route::post('login/password', [PasswordLoginController::class, 'store'])->middleware('throttle:login-password')->name('login.password');

    Route::post('password/forgot', [PasswordResetController::class, 'forgot'])->middleware('throttle:password-reset-send')->name('password.forgot');
    Route::post('password/reset', [PasswordResetController::class, 'reset'])->middleware('throttle:code-check')->name('password.reset');

    // Opened in a logged-out (private) window, so these don't need a login. Refused inside
    // an impersonated session: there is no nested impersonation.
    Route::middleware(['not-impersonating', 'throttle:impersonation-link'])->group(function () {
        Route::get('impersonate/{token}', [ImpersonationController::class, 'show'])->where('token', '[A-Za-z0-9]{64}')->name('impersonation.show');
        Route::post('impersonate/{token}', [ImpersonationController::class, 'start'])->where('token', '[A-Za-z0-9]{64}')->name('impersonation.start');
    });

    Route::middleware('auth')->group(function () {
        Route::post('logout', LogoutController::class)->name('logout');
        Route::get('tenants', [TenantPickerController::class, 'index'])->name('tenants.index');
        Route::get('profile', [ProfileController::class, 'show'])->name('profile.show');
        Route::post('impersonation/end', [ImpersonationController::class, 'end'])->name('impersonation.end');

        Route::middleware('not-impersonating')->group(function () {
            Route::put('profile/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('profile.password.update');
            Route::patch('profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::post('invitations/{membership}/accept', [InvitationController::class, 'accept'])->name('invitations.accept');
            Route::post('invitations/{membership}/decline', [InvitationController::class, 'decline'])->name('invitations.decline');
        });
    });
});

Route::domain('{tenant}.'.config()->string('tenancy.apex_domain'))
    ->where(['tenant' => '[a-z0-9-]+'])
    ->middleware(['auth', EnterTenant::class])
    ->group(function () {
        Route::get('/', TenantHomeController::class)->name('tenant.home');

        Route::middleware('can:'.Permission::TenantSettingsManage->value)->controller(BrandController::class)->group(function () {
            Route::get('/brands', 'index')->name('brands.index');
            Route::post('/brands', 'store')->name('brands.store');
            Route::patch('/brands/{brand}', 'update')->name('brands.update');
            Route::post('/brands/{brand}/archive', 'archive')->name('brands.archive');
            Route::post('/brands/{brand}/unarchive', 'unarchive')->name('brands.unarchive');
        });

        Route::middleware('can:'.Permission::TenantSettingsManage->value)->controller(EmailDomainController::class)->group(function () {
            Route::get('/settings/email-domains', 'index')->name('email-domains.index');
            Route::post('/settings/email-domains', 'store')->name('email-domains.store');
            Route::delete('/settings/email-domains/{emailDomain}', 'destroy')->whereUuid('emailDomain')->name('email-domains.destroy');
        });

        Route::get('/people/{member}', [PeopleController::class, 'show'])->name('people.show');
        Route::post('/people/{member}/impersonation-link', [ImpersonationController::class, 'issue'])
            ->middleware(['can:'.Permission::PeopleImpersonate->value, 'not-impersonating'])
            ->name('people.impersonation-link');

        Route::middleware('can:'.Permission::PeopleManage->value)->controller(PeopleController::class)->group(function () {
            Route::get('/people', 'index')->name('people.index');
            Route::post('/people', 'store')->name('people.store');
            Route::patch('/people/{member}', 'update')->name('people.update');
            Route::delete('/people/{member}', 'destroy')->name('people.destroy');
        });
    });
