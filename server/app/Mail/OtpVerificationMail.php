<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\URL;

class OtpVerificationMail extends Mailable
{
    use Queueable, SerializesModels;

    public $user;
    public $otp;
    public $verificationUrl;

    /**
     * Create a new message instance.
     */
    public function __construct(User $user, string $otp)
    {
        $this->user = $user;
        $this->otp = $otp;
        $this->verificationUrl = $this->generateVerificationUrl($user);
    }

    /**
     * Generate an encrypted, single-use, temporary signed verification URL
     * without exposing user name, email, ID, or OTP in the link.
     */
    protected function generateVerificationUrl(User $user): string
    {
        $previousJti = Cache::pull("email_verify_active_jti_{$user->id}");
        if (is_string($previousJti) && $previousJti !== '') {
            Cache::forget("email_verify_jti_{$previousJti}");
        }

        $jti = bin2hex(random_bytes(20));
        $expiresAt = now()->addMinutes(30);

        Cache::put(
            "email_verify_jti_{$jti}",
            ['user_id' => $user->id],
            $expiresAt
        );
        Cache::put("email_verify_active_jti_{$user->id}", $jti, $expiresAt);

        $encryptedPayload = Crypt::encryptString(json_encode([
            'jti' => $jti,
            'exp' => $expiresAt->timestamp,
        ], JSON_THROW_ON_ERROR));

        $urlSafeToken = rtrim(strtr(base64_encode($encryptedPayload), '+/', '-_'), '=');

        return URL::temporarySignedRoute(
            'email.verify.otp',
            $expiresAt,
            ['token' => $urlSafeToken]
        );
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Email Verification OTP',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            view: 'emails.otp-verification',
            with: [
                'user' => $this->user,
                'otp' => $this->otp,
                'verificationUrl' => $this->verificationUrl,
            ],
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [];
    }
}