<?php

namespace App\Models;

use App\Services\EmailConfigurationService;
use App\Services\EmailTemplateService;
use Database\Factories\UserFactory;
use Illuminate\Auth\MustVerifyEmail as MustVerifyEmailTrait;
use Illuminate\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\URL;

#[Fillable(['name', 'email', 'password', 'is_admin', 'admin_role', 'status'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, MustVerifyEmailTrait, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_admin' => 'boolean',
        ];
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(DownloadJob::class);
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function restrictions(): HasMany
    {
        return $this->hasMany(UserRestriction::class);
    }

    public function isRestricted(): bool
    {
        if ($this->status === 'banned') {
            return true;
        }

        if ($this->status !== 'suspended') {
            return false;
        }

        $restriction = $this->restrictions()->whereNull('lifted_at')->latest()->first();

        return ! $restriction || $restriction->is_permanent || ! $restriction->expires_at?->isPast();
    }

    public function hasAdminPermission(string $permission): bool
    {
        if (! $this->is_admin) {
            return false;
        }

        return in_array($permission, config("admin.roles.{$this->admin_role}", []), true)
            || $this->admin_role === 'super_admin';
    }

    public function sendEmailVerificationNotification(): void
    {
        if (! app(EmailConfigurationService::class)->isReady()) {
            $this->notify(new VerifyEmail);

            return;
        }

        $url = URL::temporarySignedRoute('verification.verify', now()->addMinutes((int) config('auth.verification.expire', 60)), ['id' => $this->getKey(), 'hash' => sha1($this->getEmailForVerification())]);
        app(EmailTemplateService::class)->queue('email_verification', $this->getEmailForVerification(), ['user_name' => $this->name, 'user_email' => $this->getEmailForVerification(), 'verification_url' => $url, 'website_name' => config('app.name'), 'support_email' => config('mail.from.address')], 'Authentication · verification');
    }

    public function sendPasswordResetNotification(#[\SensitiveParameter] $token): void
    {
        if (! app(EmailConfigurationService::class)->isReady()) {
            $this->notify(new ResetPasswordNotification($token));

            return;
        }

        app(EmailTemplateService::class)->queue('password_reset', $this->getEmailForPasswordReset(), ['user_name' => $this->name, 'user_email' => $this->getEmailForPasswordReset(), 'password_reset_url' => route('password.reset', ['token' => $token, 'email' => $this->getEmailForPasswordReset()]), 'website_name' => config('app.name'), 'support_email' => config('mail.from.address')], 'Authentication · password reset');
    }
}
