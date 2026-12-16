<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::get('/email/verify/{token}', function (string $token) {
    $failed = function (string $message, int $status = 403) {
        return response()->view('emails.email-verified', [
            'success' => false,
            'message' => $message,
        ], $status);
    };

    if (! request()->hasValidSignature()) {
        return $failed('This verification link is invalid or has expired. Please request a new verification email.', 403);
    }

    $padded = strtr($token, '-_', '+/');
    $remainder = strlen($padded) % 4;
    if ($remainder !== 0) {
        $padded .= str_repeat('=', 4 - $remainder);
    }

    $encrypted = base64_decode($padded, true);
    if ($encrypted === false) {
        return $failed('This verification link is invalid.', 403);
    }

    try {
        $decrypted = \Illuminate\Support\Facades\Crypt::decryptString($encrypted);
        $payload = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);
    } catch (\Throwable $e) {
        return $failed('This verification link is invalid or corrupted.', 403);
    }

    $jti = $payload['jti'] ?? null;
    $exp = $payload['exp'] ?? null;

    if (! is_string($jti) || $jti === '' || ! is_int($exp)) {
        return $failed('This verification link is invalid.', 403);
    }

    if ($exp < now()->timestamp) {
        return $failed('This verification link has expired. Please request a new verification email.', 410);
    }

    // Enforce strict single-use even under concurrent requests
    if (! \Illuminate\Support\Facades\Cache::add("email_verify_used_{$jti}", true, now()->addMinutes(35))) {
        return $failed('This verification link has already been used. Please request a new verification email if needed.', 410);
    }

    $record = \Illuminate\Support\Facades\Cache::pull("email_verify_jti_{$jti}");
    if (! is_array($record) || empty($record['user_id'])) {
        return $failed('This verification link has already been used or has expired.', 410);
    }

    $user = \App\Models\User::find($record['user_id']);
    if (! $user) {
        return $failed('Account not found.', 404);
    }

    if ($user->email_verified_at) {
        \Illuminate\Support\Facades\Cache::forget("otp_user_{$user->id}");
        \Illuminate\Support\Facades\Cache::forget("email_verify_active_jti_{$user->id}");
        return $failed('This verification link has already been used or your email is already verified.', 410);
    }

    $user->email_verified_at = now();
    $user->save();

    \Illuminate\Support\Facades\Cache::forget("otp_user_{$user->id}");
    \Illuminate\Support\Facades\Cache::forget("email_verify_active_jti_{$user->id}");

    return view('emails.email-verified', [
        'success' => true,
        'message' => 'Your email is verified successfully. You can now log in to SolarVast.',
    ]);
})->where('token', '[A-Za-z0-9\-_]+')->name('email.verify.otp');
