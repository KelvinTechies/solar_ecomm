<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/email/verify/{user}/{otp}', function ($userId, $otp) {
    if (! request()->hasValidSignature()) {
        abort(403, 'This verification link is invalid or has expired.');
    }

    $user = \App\Models\User::findOrFail($userId);
    $storedOtp = \Illuminate\Support\Facades\Cache::get("otp_user_{$userId}");

    if (! $storedOtp || ! hash_equals((string) $storedOtp, (string) $otp)) {
        return view('emails.email-verified', [
            'success' => false,
            'message' => 'This verification link is invalid or has expired. Open the app and request a new code.',
        ]);
    }

    $user->email_verified_at = now();
    $user->save();

    \Illuminate\Support\Facades\Cache::forget("otp_user_{$userId}");

    return view('emails.email-verified', [
        'success' => true,
        'message' => 'Your email is verified successfully. You can now log in to SolarVast.',
    ]);
})->name('email.verify.otp');
