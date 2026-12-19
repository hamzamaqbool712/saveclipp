<?php

namespace App\Services;

use App\Models\ContactMessage;
use App\Models\ContactOtp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ContactVerificationService
{
    public function __construct(private readonly ContactSecurityService $security, private readonly EmailTemplateService $emails) {}

    /** @return array{token: string, expires_at: int} */
    public function start(Request $request, array $data): array
    {
        $payload = $this->security->sanitizePayload($data);
        $inspection = $this->security->inspect($request, $payload['email'], $payload['subject'], $payload['message']);
        $this->security->verifyCaptcha($request);

        $settings = $this->security->settings();
        $sessionId = $request->session()->getId();
        $latest = ContactOtp::query()->where('email', $payload['email'])->where('session_id', $sessionId)->whereNull('verified_at')->latest()->first();
        if ($latest && $latest->last_sent_at && $latest->last_sent_at->addSeconds((int) $settings['contact_otp_resend_cooldown'])->isFuture()) {
            throw ValidationException::withMessages(['email' => 'A verification code was sent recently. Please wait before requesting another.']);
        }

        $code = (string) random_int(100000, 999999);
        $token = (string) Str::uuid();
        $expiresAt = now()->addMinutes((int) $settings['contact_otp_expiration']);
        $otp = $latest ?: new ContactOtp;
        $otp->fill(['email' => $payload['email'], 'session_id' => $sessionId, 'code_hash' => Hash::make($code), 'payload' => [...$payload, 'security_flags' => $inspection['flags'], 'spam_score' => $inspection['score'], 'fingerprint' => $inspection['fingerprint']], 'ip_address' => $request->ip(), 'expires_at' => $expiresAt, 'last_sent_at' => now(), 'verified_at' => null, 'attempts' => 0]);
        $otp->save();
        $request->session()->put('contact_verification_token', $token);
        $request->session()->put('contact_verification_otp_id', $otp->id);

        $log = $this->emails->queue('contact_email_verification', $payload['email'], ['user_name' => $payload['name'], 'user_email' => $payload['email'], 'otp_code' => $code, 'otp_expiry_minutes' => (string) $settings['contact_otp_expiration']], 'Website · contact verification');
        if (! $log) {
            $otp->delete();
            $request->session()->forget(['contact_verification_token', 'contact_verification_otp_id']);
            throw ValidationException::withMessages(['email' => 'Email verification is temporarily unavailable. Please try again later.']);
        }

        return ['token' => $token, 'expires_at' => $expiresAt->timestamp];
    }

    public function acceptWithoutVerification(Request $request, array $data): ContactMessage
    {
        $payload = $this->security->sanitizePayload($data);
        $inspection = $this->security->inspect($request, $payload['email'], $payload['subject'], $payload['message']);
        $this->security->verifyCaptcha($request);
        $message = $this->persistMessage($request, [...$payload, 'security_flags' => $inspection['flags'], 'spam_score' => $inspection['score'], 'fingerprint' => $inspection['fingerprint']], false);
        $this->emails->queue('contact_submission_confirmation', $message->email, ['user_name' => $message->name, 'user_email' => $message->email, 'enquiry_reference' => $message->reference, 'subject' => $message->subject], 'Website · contact received');
        $support = config('mail.from.address');
        if (filled($support) && $support !== $message->email) {
            $this->emails->queue('admin_new_contact_enquiry', $support, ['user_name' => $message->name, 'user_email' => $message->email, 'enquiry_reference' => $message->reference, 'subject' => $message->subject, 'message' => $message->message], 'Website · admin enquiry');
        }

        return $message;
    }

    public function verify(Request $request, string $token, string $code): ContactMessage
    {
        $sessionToken = (string) $request->session()->get('contact_verification_token');
        $otpId = (int) $request->session()->get('contact_verification_otp_id');
        if ($token === '' || ! hash_equals($sessionToken, $token) || ! $otpId) {
            throw ValidationException::withMessages(['code' => 'This verification request is no longer valid.']);
        }
        $settings = $this->security->settings();
        $otp = ContactOtp::query()->find($otpId);
        if (! $otp || $otp->verified_at || $otp->expires_at->isPast()) {
            throw ValidationException::withMessages(['code' => 'This verification code has expired. Request a new code.']);
        }
        if ($otp->attempts >= (int) $settings['contact_otp_max_attempts']) {
            throw ValidationException::withMessages(['code' => 'Too many incorrect attempts. Request a new code.']);
        }
        if (! Hash::check($code, $otp->code_hash)) {
            $otp->increment('attempts');
            throw ValidationException::withMessages(['code' => 'That verification code is incorrect.']);
        }

        $message = DB::transaction(function () use ($otp, $request): ContactMessage {
            $message = $this->persistMessage($request, $otp->payload, true);
            $otp->update(['verified_at' => now()]);

            return $message;
        });
        $request->session()->forget(['contact_verification_token', 'contact_verification_otp_id']);
        $this->emails->queue('contact_submission_confirmation', $message->email, ['user_name' => $message->name, 'user_email' => $message->email, 'enquiry_reference' => $message->reference, 'subject' => $message->subject], 'Website · contact received');
        $support = config('mail.from.address');
        if (filled($support) && $support !== $message->email) {
            $this->emails->queue('admin_new_contact_enquiry', $support, ['user_name' => $message->name, 'user_email' => $message->email, 'enquiry_reference' => $message->reference, 'subject' => $message->subject, 'message' => $message->message], 'Website · admin enquiry');
        }

        return $message;
    }

    /** @param array<string, mixed> $payload */
    private function persistMessage(Request $request, array $payload, bool $verified): ContactMessage
    {
        $reference = $this->reference();

        return ContactMessage::create([
            ...$payload,
            'reference' => $reference,
            'email_verified_at' => $verified ? now() : null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 1000, ''),
            'status' => ((int) ($payload['spam_score'] ?? 0)) >= 4 ? 'spam' : 'new',
            'security_flags' => $payload['security_flags'] ?? [],
            'spam_score' => $payload['spam_score'] ?? 0,
            'spam_at' => ((int) ($payload['spam_score'] ?? 0)) >= 4 ? now() : null,
        ]);
    }

    private function reference(): string
    {
        do {
            $reference = 'VD-'.now()->format('ymd').'-'.Str::upper(Str::random(6));
        } while (ContactMessage::query()->where('reference', $reference)->exists());

        return $reference;
    }
}
