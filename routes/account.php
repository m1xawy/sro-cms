<?php

use App\Http\Controllers\Account\AccountController;
use App\Http\Controllers\Account\DonateController;
use App\Http\Controllers\Account\ReferralController;
use App\Http\Controllers\Account\TicketController;
use App\Http\Controllers\Account\VoteController;
use App\Http\Controllers\Account\VoucherController;
use Illuminate\Support\Facades\Route;

Route::middleware(array_filter(['auth', config('global.register_confirm') ? 'verified' : null]))->group(function () {
    Route::get('/account', [AccountController::class, 'index'])->name('account');

    Route::prefix('account')->name('account.')->group(function () {
        Route::redirect('/edit', '/account/settings')->name('settings.legacy');
        Route::get('/settings', [AccountController::class, 'settings'])->name('settings');
        Route::patch('/settings', [AccountController::class, 'update'])->middleware('throttle:10,1')->name('update');
        Route::delete('/settings', [AccountController::class, 'destroy'])->middleware('throttle:10,1')->name('destroy');

        Route::post('/settings/general', [AccountController::class, 'updateSettings'])->middleware('throttle:20,1')->name('settings.update');
        Route::post('/settings/send-verify-code', [AccountController::class, 'sendVerifyCode'])->middleware('throttle:5,1')->name('resend.verify.code');
        Route::post('/settings/reset-secondary-password', [AccountController::class, 'secondaryPasswordReset'])->middleware('throttle:10,1')->name('reset.secondary.password');

        Route::get('/donate', [DonateController::class, 'index'])->name('donate');
        Route::get('/donate/history', [DonateController::class, 'history'])->name('donate.history');
        Route::get('/donate/{method}', [DonateController::class, 'show'])->name('donate.show');
        Route::post('/donate/{method}/process', [DonateController::class, 'process'])->middleware('throttle:5,1')->name('donate.process');

        Route::get('/tickets', [TicketController::class, 'index'])->name('tickets');
        Route::get('/tickets/create', [TicketController::class, 'create'])->name('ticket.create');
        Route::get('/tickets/{ticket}', [TicketController::class, 'show'])->name('ticket.show');
        Route::post('/tickets/send', [TicketController::class, 'send'])->middleware('throttle:10,1')->name('ticket.send');

        Route::get('/voucher', [VoucherController::class, 'index'])->name('voucher');
        Route::post('/voucher/redeem', [VoucherController::class, 'redeem'])->middleware('throttle:10,1')->name('voucher.redeem');

        Route::get('/referral', [ReferralController::class, 'index'])->name('referral');
        Route::post('/referral-redeem', [ReferralController::class, 'redeem'])->middleware('throttle:10,1')->name('referral.redeem');

        Route::get('/vote', [VoteController::class, 'index'])->name('vote');
        Route::get('/vote/{id}', [VoteController::class, 'voting'])->name('vote.voting');
    });
});
