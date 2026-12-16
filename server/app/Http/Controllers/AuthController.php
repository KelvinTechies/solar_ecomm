<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Mail;
use App\Mail\ResetPasswordMail;
use App\Mail\MobileOTP;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;


class AuthController extends Controller
{
    // User Registration
    public function register(Request $request): JsonResponse
    {
        try {
            $email = strtolower(trim((string) $request->email));
            $request->merge(['email' => $email]);

            $blockedDomains = [
                'example.com', 'example.net', 'example.org', 'test.com',
                'invalid', 'localhost', 'invalid.local', 'test.local',
            ];
            $domain = str_contains($email, '@') ? substr(strrchr($email, '@'), 1) : '';

            if (in_array($domain, $blockedDomains, true)) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'This email address is not allowed.',
                    'errors' => ['email' => ['Use a valid personal or business email address.']],
                ], 422);
            }

            $validator = Validator::make($request->all(), [
                'name' => 'required|string|max:255',
                'email' => 'required|string|email:rfc|max:255|unique:users,email',
                'password' => 'required|string|min:12|confirmed',
                'password_confirmation' => 'required',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $user = User::create([
                'name' => trim((string) $request->name),
                'email' => $email,
                'password' => Hash::make($request->password),
            ]);

            $this->sendOtp($user->id);

            return response()->json([
                'status' => 'success',
                'message' => 'Registration successful. Check your email for a verification code.',
                'data' => [
                    'user' => $user,
                    'verification_required' => true,
                ]
            ], 201);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Registration failed', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => 'error',
                'message' => 'Registration failed',
                'error' => 'An error occurred'
            ], 500);
        }
    }

    // User Login
    public function login(Request $request): JsonResponse
    {
        $request->merge(['email' => strtolower(trim((string) $request->email))]);

        $credentials = $request->validate([
            'email' => 'required|email',
            'password' => 'required'
        ]);

        $attemptKey = 'login_attempts:' . strtolower($credentials['email']) . ':' . $request->ip();
        $lockedUntilKey = $attemptKey . ':locked_until';

        if ($lockedUntil = \Illuminate\Support\Facades\Cache::get($lockedUntilKey)) {
            $seconds = now()->diffInSeconds(Carbon::parse($lockedUntil), false);
            if ($seconds > 0) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Too many login attempts. Try again later.',
                ], 429);
            }
            \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);
        }

        if (!Auth::attempt($credentials)) {
            $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptKey, 0) + 1;
            \Illuminate\Support\Facades\Cache::put($attemptKey, $attempts, now()->addMinutes(15));

            if ($attempts >= 5) {
                \Illuminate\Support\Facades\Cache::put($lockedUntilKey, now()->addMinutes(15), now()->addMinutes(15));
                \Illuminate\Support\Facades\Cache::forget($attemptKey);
                return response()->json([
                    'status' => 'error',
                    'message' => 'Too many login attempts. Try again after 15 minutes.',
                ], 429);
            }

            return response()->json([
                'status' => 'error',
                'message' => 'Invalid credentials',
            ], 401);
        }

        $user = Auth::user();

        if (! $user->email_verified_at) {
            Auth::logout();

            $cooldownKey = "otp_login_cooldown_{$user->id}";
            $recentlySent = \Illuminate\Support\Facades\Cache::has($cooldownKey);
            $sent = false;

            if (! $recentlySent) {
                $sent = $this->sendOtp($user->id);
                if ($sent) {
                    \Illuminate\Support\Facades\Cache::put($cooldownKey, true, now()->addSeconds(60));
                }
            }

            $message = $recentlySent
                ? 'Please verify your email address before logging in. Please check the verification email recently sent to your inbox.'
                : ($sent
                    ? 'Please verify your email address before logging in. A verification email has been sent to your inbox.'
                    : 'Please verify your email address before logging in.');

            return response()->json([
                'status' => 'error',
                'message' => $message,
                'verification_required' => true,
                'email_sent' => $sent,
                'user_id' => $user->id,
            ], 403);
        }

        \Illuminate\Support\Facades\Cache::forget($attemptKey);
        \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);
        $token = $user->createToken('auth_token')->plainTextToken;

        return response()->json([
            'status' => 'success',
            'message' => 'Login successful',
            'data' => [
                'user' => $user,
                'token' => $token,
                'token_type' => 'Bearer'
            ]
        ]);
    }

    // User Logout
        public function logout(Request $request): JsonResponse
        {
            $request->user()->tokens()->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Logged out successfully'
            ]);
        }
        
           public function AllUsers(): JsonResponse
        {
            $users = User::all();

            return response()->json([
                'status' => 'success',
                'users' => $users
            ]);
        }

    // Get Authenticated User
    public function user(): JsonResponse
    {
        if (!Auth::check()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unauthorized'
            ], 401);
        }

        return response()->json([
            'status' => 'success',
            'data' => Auth::user()
        ]);
    }


    public function update(Request $request): JsonResponse
    {
        try {
            $user = Auth::user();

            $validator = Validator::make($request->all(), [
                'name' => 'sometimes|string|max:255',
                'email' => 'sometimes|email|max:255|unique:users,email,' . $user->id,
                'current_password' => 'required_with:password|string',
                'password' => 'sometimes|string|confirmed',
                'phone_number' => 'sometimes',
                'address' => 'sometimes',
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            // Check current password if trying to change password
            if (
                $request->has('password') &&
                !Hash::check($request->current_password, $user->password)
            ) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Current password is incorrect'
                ], 422);
            }

            $updateData = array_filter([
                'name' => $request->name,
                'email' => $request->email,
                'password' => $request->password ? Hash::make($request->password) : null,
 'phone_number' => $request->phone_number ?? null,
    'address' => $request->address ?? null,
                
            ]);

            $user->update($updateData);

            return response()->json([
                'status' => 'success',
                'message' => 'User updated successfully',
                'data' => $user
            ]);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Update failed',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    // Delete User
    public function delete(): JsonResponse
    {
        $user = Auth::user();
        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'User deleted successfully'
        ]);
    }

    public function forgotPassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please enter a valid email address.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $email = strtolower(trim((string) $request->email));
        $user = User::where('email', $email)->first();

        if ($user) {
            $token = Str::random(64);

            DB::table('password_resets')->updateOrInsert(
                ['email' => $email],
                ['token' => $token, 'created_at' => Carbon::now()] 
            );

            Mail::to($email)->send(new ResetPasswordMail([
                'token' => $token,
                'email' => $email,
            ]));
        }

        return response()->json([
            'status' => 'success',
            'message' => 'If the email is registered, password reset instructions have been sent.',
        ]);
    }

    public function resetPassword(Request $request)
    {
        try {
            $request->validate([
                'email' => 'required|email|exists:users',
                'password' => 'required|string|min:12|confirmed',
                'password_confirmation' => 'required',
                'token' => 'required|string'
            ]);

            // Verify token and get reset record
            $passwordReset = DB::table('password_resets')
            ->where('email', $request->email)
            ->where('token', $request->token)
            ->first();

            if (!$passwordReset) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Invalid token'
                ], 422);
            }

            // Check if token is expired (24 hours)
            $createdAt = Carbon::parse($passwordReset->created_at);
            if ($createdAt->addHours(24)->isPast()) {
                DB::table('password_resets')
                ->where('email', $request->email)
                ->delete();

                return response()->json([
                    'status' => 'error',
                    'message' => 'Token has expired'
                ], 422);
            }

            // Update user's password
            $user = User::where('email', $request->email)->first();
            $user->password = Hash::make($request->password);
            $user->save();

            // Revoke existing sessions/tokens after a password change.
            $user->tokens()->delete();

            // Delete the reset record
            DB::table('password_resets')
                ->where('email', $request->email)
                ->delete();

            return response()->json([
                'status' => 'success',
                'message' => 'Password has been reset successfully'
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $e->errors()
            ], 422);
        } catch (\Exception $e) {
            return response()->json([
                'status' => 'error',
                'message' => 'Failed to reset password',
                'error' => $e->getMessage()
            ], 500);
        }
    }
    
    
private function generateAlphanumericOtp(int $length = 6): string
{
    $upper = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ';
    $lower = 'abcdefghijklmnopqrstuvwxyz';
    $digits = '0123456789';
    $all = $upper . $lower . $digits;

    $chars = [
        $upper[random_int(0, strlen($upper) - 1)],
        $lower[random_int(0, strlen($lower) - 1)],
        $digits[random_int(0, strlen($digits) - 1)],
    ];

    for ($i = 3; $i < $length; $i++) {
        $chars[] = $all[random_int(0, strlen($all) - 1)];
    }

    for ($i = count($chars) - 1; $i > 0; $i--) {
        $j = random_int(0, $i);
        [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
    }

    return implode('', $chars);
}

private function sendOtp($userId): bool
{
    // Generate a 6-character case-sensitive alphanumeric OTP
    $otp = $this->generateAlphanumericOtp(6);
    
    // Store OTP in database or cache
    \Illuminate\Support\Facades\Cache::put("otp_user_{$userId}", $otp, now()->addMinutes(10));
    
    // Get user
    $user = User::findOrFail($userId);
    
    try {
        // Send OTP via email - Check if OtpVerificationMail class exists
        if (class_exists('\App\Mail\OtpVerificationMail')) {
            \Illuminate\Support\Facades\Mail::to($user->email)
                ->send(new \App\Mail\OtpVerificationMail($user, $otp));
        } else {
            // Fallback: Send OTP using raw email
            \Illuminate\Support\Facades\Mail::raw("Your OTP verification code is: {$otp}", function ($message) use ($user) {
                $message->to($user->email)
                       ->subject('Email Verification OTP');
            });
        }
        
        // Log successful email sending
        \Illuminate\Support\Facades\Log::info('OTP email sent successfully', [
            'user_id' => $userId,
            'email' => $user->email,
        ]);

        return true;
    } catch (\Exception $e) {
        // Log email sending failure
        \Illuminate\Support\Facades\Log::error('Failed to send OTP email', [
            'user_id' => $userId,
            'email' => $user->email,
            'error' => $e->getMessage()
        ]);
        
        // Don't throw exception here to avoid breaking registration/login response
        return false;
    }
}
    
    public function verifyOtp(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_id' => 'required|integer|exists:users,id',
                'otp' => ['required', 'string', 'size:6', 'regex:/^[a-zA-Z0-9]{6}$/'],
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Please enter a valid 6-character alphanumeric verification code.',
                    'errors' => $validator->errors()
                ], 422);
            }

            $userId = (int) $request->user_id;
            $inputOtp = trim((string) $request->otp);
            $attemptKey = "otp_verify_attempts:{$userId}";
            $lockedUntilKey = "{$attemptKey}:locked_until";

            if ($lockedUntil = \Illuminate\Support\Facades\Cache::get($lockedUntilKey)) {
                $seconds = now()->diffInSeconds(Carbon::parse($lockedUntil), false);
                if ($seconds > 0) {
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Too many incorrect OTP attempts. Try again after 15 minutes.',
                    ], 429);
                }
                \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);
            }

            $storedOtp = \Illuminate\Support\Facades\Cache::get("otp_user_{$userId}");

            if (! $storedOtp) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Your verification code has expired. Resend it and try again.'
                ], 404);
            }

            if (! hash_equals((string) $storedOtp, $inputOtp)) {
                $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptKey, 0) + 1;
                \Illuminate\Support\Facades\Cache::put($attemptKey, $attempts, now()->addMinutes(15));

                if ($attempts >= 5) {
                    \Illuminate\Support\Facades\Cache::put($lockedUntilKey, now()->addMinutes(15), now()->addMinutes(15));
                    \Illuminate\Support\Facades\Cache::forget($attemptKey);
                    return response()->json([
                        'status' => 'error',
                        'message' => 'Too many incorrect OTP attempts. Try again after 15 minutes.',
                    ], 429);
                }

                $remaining = 5 - $attempts;
                return response()->json([
                    'status' => 'error',
                    'message' => "Invalid verification code. {$remaining} attempt(s) remaining.",
                    'remaining_attempts' => $remaining,
                ], 400);
            }

            $user = User::findOrFail($userId);
            $user->email_verified_at = now();
            $user->save();

            \Illuminate\Support\Facades\Cache::forget("otp_user_{$userId}");
            \Illuminate\Support\Facades\Cache::forget($attemptKey);
            \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);

            if ($activeJti = \Illuminate\Support\Facades\Cache::pull("email_verify_active_jti_{$userId}")) {
                \Illuminate\Support\Facades\Cache::forget("email_verify_jti_{$activeJti}");
                \Illuminate\Support\Facades\Cache::put("email_verify_used_{$activeJti}", true, now()->addMinutes(35));
            }

            return response()->json([
                'status' => 'success',
                'message' => 'Email verified successfully. You can now log in.',
                'data' => [
                    'user' => [
                        'id' => $user->id,
                        'name' => $user->name,
                        'email' => $user->email,
                        'email_verified_at' => $user->email_verified_at,
                    ]
                ]
            ], 200);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('OTP verification failed', ['error' => $e->getMessage()]);
            return response()->json([
                'status' => 'error',
                'message' => 'OTP verification failed',
            ], 500);
        }
    }

    /**
     * Resend OTP
     * 
     * @param Request $request
     * @return JsonResponse
     */
    public function resendOtp(Request $request): JsonResponse
    {
        try {
            $validator = Validator::make($request->all(), [
                'user_id' => 'required|integer|exists:users,id'
            ]);

            if ($validator->fails()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Validation failed',
                    'errors' => $validator->errors()
                ], 422);
            }

            $userId = $request->user_id;
            $user = User::findOrFail($userId);

            // Check if email is already verified
            if ($user->email_verified_at) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Email is already verified'
                ], 400);
            }

            // Generate new OTP and reset wrong-attempt counters.
            $this->sendOtp((int) $userId);
            \Illuminate\Support\Facades\Cache::forget("otp_verify_attempts:" . (int) $userId);
            \Illuminate\Support\Facades\Cache::forget("otp_verify_attempts:" . (int) $userId . ":locked_until");

            return response()->json([
                'status' => 'success',
                'message' => 'OTP resent successfully',
                'data' => [
                  
                ]
            ], 200);

        } catch (\Exception $e) {
            \Illuminate\Support\Facades\Log::error('Resend OTP failed', [
                'error' => $e->getMessage(),
                'request_data' => $request->all()
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'Failed to resend OTP',
                'error' => 'An error occurred'
            ], 500);
        }
    }

// For Mobile

public function MobileForgotPassword(Request $request)
{
    $validator = Validator::make($request->all(), [
        'email' => 'required|email',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => 'error',
            'message' => 'Please enter a valid email address.',
            'errors' => $validator->errors(),
        ], 422);
    }

    $email = strtolower(trim((string) $request->email));
    $user = User::where('email', $email)->first();

    if ($user) {
        $token = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        DB::table('password_reset_otps')->updateOrInsert(
            ['email' => $email],
            [
                'email' => $email,
                'otp' => $token,
                'created_at' => Carbon::now(),
                'expires_at' => Carbon::now()->addMinutes(10),
                'verified_at' => null,
            ]
        );

        Mail::to($email)->send(new MobileOTP([
            'token' => $token,
            'email' => $email,
        ]));
    }

    return response()->json([
        'status' => 'success',
        'message' => 'If the email is registered, a reset OTP has been sent.',
    ]);
}

/**
 * Verify OTP for password reset
 */
public function MobileVerifyResetOtp(Request $request)
{
    $validator = Validator::make($request->all(), [
        'email' => 'required|email',
        'otp' => 'required|string|size:6',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'status' => 'error',
            'message' => 'Please enter a valid 6-digit OTP.',
            'errors' => $validator->errors(),
        ], 422);
    }

    $email = strtolower(trim((string) $request->email));
    $attemptKey = 'mobile_reset_attempts:' . $email;
    $lockedUntilKey = $attemptKey . ':locked_until';

    if ($lockedUntil = \Illuminate\Support\Facades\Cache::get($lockedUntilKey)) {
        $seconds = now()->diffInSeconds(Carbon::parse($lockedUntil), false);
        if ($seconds > 0) {
            return response()->json([
                'status' => 'error',
                'message' => 'Too many incorrect OTP attempts. Try again after 15 minutes.',
            ], 429);
        }
        \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);
    }

    $resetRecord = DB::table('password_reset_otps')
        ->where('email', $email)
        ->where('otp', (string) $request->otp)
        ->where('expires_at', '>', Carbon::now())
        ->first();

    if (! $resetRecord) {
        $attempts = (int) \Illuminate\Support\Facades\Cache::get($attemptKey, 0) + 1;
        \Illuminate\Support\Facades\Cache::put($attemptKey, $attempts, now()->addMinutes(15));

        if ($attempts >= 5) {
            \Illuminate\Support\Facades\Cache::put($lockedUntilKey, now()->addMinutes(15), now()->addMinutes(15));
            \Illuminate\Support\Facades\Cache::forget($attemptKey);
            return response()->json([
                'status' => 'error',
                'message' => 'Too many incorrect OTP attempts. Try again after 15 minutes.',
            ], 429);
        }

        $remaining = 5 - $attempts;
        return response()->json([
            'status' => 'error',
            'message' => "Invalid or expired OTP. {$remaining} attempt(s) remaining.",
            'remaining_attempts' => $remaining,
        ], 422);
    }

    DB::table('password_reset_otps')
        ->where('email', $email)
        ->where('otp', (string) $request->otp)
        ->update(['verified_at' => Carbon::now()]);

    \Illuminate\Support\Facades\Cache::forget($attemptKey);
    \Illuminate\Support\Facades\Cache::forget($lockedUntilKey);

    return response()->json([
        'status' => 'success',
        'message' => 'OTP verified successfully',
        'data' => [
            'email' => $email,
            'verified' => true,
        ],
    ]);
}

/**
 * Reset password using OTP
 */
public function MobileResetPassword(Request $request)
{
    try {
        $request->validate([
            'email' => 'required|email|exists:users,email',
            'otp' => 'required|string|size:6',
            'password' => 'required|string|min:12|confirmed'
        ]);

        // Verify OTP is valid and not expired
        $resetRecord = DB::table('password_reset_otps')
            ->where('email', $request->email)
            ->where('otp', $request->otp)
            ->where('expires_at', '>', Carbon::now())
            ->first();

        if (!$resetRecord) {
            return response()->json([
                'status' => 'error',
                'message' => 'Invalid or expired OTP'
            ], 422);
        }

        // Find the user and update password
        $user = User::where('email', $request->email)->first();
        
        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not found'
            ], 404);
        }

        // Update user password
        $user->password = Hash::make($request->password);
        $user->save();

        // Delete the used OTP record
        DB::table('password_reset_otps')
            ->where('email', $request->email)
            ->where('otp', $request->otp)
            ->delete();

        // Optional: Revoke all existing tokens for security
        $user->tokens()->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Password reset successfully'
        ]);

    } catch (ValidationException $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Validation failed',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Password reset failed',
            'error' => $e->getMessage()
        ], 500);
    }
}

/**
 * Resend OTP for password reset
 */
public function MobileResendResetOtp(Request $request)
{
    try {
        $request->validate([
            'email' => 'required|email|exists:users,email'
        ]);

        // Check if user hasn't requested too many OTPs recently (rate limiting)
        $recentOtp = DB::table('password_reset_otps')
            ->where('email', $request->email)
            ->where('created_at', '>', Carbon::now()->subMinutes(2))
            ->first();

        if ($recentOtp) {
            return response()->json([
                'status' => 'error',
                'message' => 'Please wait 2 minutes before requesting another OTP'
            ], 429);
        }

        // Generate new OTP
        $token = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        
        // Update or insert new OTP
        DB::table('password_reset_otps')->updateOrInsert(
            ['email' => $request->email],
            [
                'email' => $request->email,
                'otp' => $token,
                'created_at' => Carbon::now(),
                'expires_at' => Carbon::now()->addMinutes(10),
                'verified_at' => null // Reset verification status
            ]
        );
        
        // Send new OTP
        Mail::to($request->email)->send(new MobileOTP([
            'token' => $token,
            'email' => $request->email
        ]));

        return response()->json([
            'status' => 'success',
            'message' => 'New OTP sent to your email'
        ]);

    } catch (ValidationException $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Email not found in our records',
            'errors' => $e->errors()
        ], 422);
    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Failed to resend OTP',
            'error' => $e->getMessage()
        ], 500);
    }
    
}

public function deleteByEmail(Request $request): JsonResponse
{
    try {
        $validator = Validator::make($request->all(), [
            'email' => 'required|email|exists:users,email'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'status' => 'error',
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $user = User::where('email', $request->email)->first();

        if (!$user) {
            return response()->json([
                'status' => 'error',
                'message' => 'User not found'
            ], 404);
        }

        $user->tokens()->delete();
        $user->delete();

        return response()->json([
            'status' => 'success',
            'message' => 'Account deleted successfully'
        ]);

    } catch (\Exception $e) {
        return response()->json([
            'status' => 'error',
            'message' => 'Failed to delete account',
            'error' => $e->getMessage()
        ], 500);
    }
}

// End of AuthController
}