<?php

declare(strict_types=1);

use App\Enums\Permission;
use App\Http\Controllers\Auth\CodeLoginController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\LogoutController;
use App\Http\Controllers\Auth\PasswordLoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\Profile\PasswordController;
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

    Route::middleware('auth')->group(function () {
        Route::post('logout', LogoutController::class)->name('logout');
        Route::get('tenants', [TenantPickerController::class, 'index'])->name('tenants.index');
        Route::put('profile/password', [PasswordController::class, 'update'])->middleware('throttle:6,1')->name('profile.password.update');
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
    });
