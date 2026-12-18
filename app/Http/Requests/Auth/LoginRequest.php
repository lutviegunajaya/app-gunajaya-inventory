<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class LoginRequest extends FormRequest
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'username' => ['required', 'string'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        $username = trim((string) $this->input('username'));
        $password = (string) $this->input('password');

        /** @var User|null $user */
        $user = User::where('username', $username)->first();

        if ($user !== null) {
            if (! $user->is_active) {
                throw ValidationException::withMessages([
                    'username' => 'Akun Anda tidak aktif. Silakan hubungi Admin.',
                ]);
            }

            if ($user->locked_until !== null && $user->locked_until->isFuture()) {
                $minutes = max(1, (int) ceil(now()->diffInSeconds($user->locked_until) / 60));

                throw ValidationException::withMessages([
                    'username' => "Akun terkunci karena 5 kali percobaan gagal. Coba lagi dalam {$minutes} menit.",
                ]);
            }

            // Reset stale lock if lockout window has already expired
            if ($user->locked_until !== null && $user->locked_until->isPast()) {
                $user->forceFill([
                    'failed_login_attempts' => 0,
                    'locked_until' => null,
                ])->save();
            }

            if (! Hash::check($password, $user->password)) {
                $attempts = $user->failed_login_attempts + 1;
                $remaining = self::MAX_ATTEMPTS - $attempts;

                if ($attempts >= self::MAX_ATTEMPTS) {
                    $user->forceFill([
                        'failed_login_attempts' => $attempts,
                        'locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES),
                    ])->save();

                    RateLimiter::hit($this->throttleKey(), self::LOCKOUT_MINUTES * 60);
                    event(new Lockout($this));

                    throw ValidationException::withMessages([
                        'username' => 'Terlalu banyak percobaan gagal (5 kali). Akun dikunci selama 15 menit.',
                    ]);
                }

                $user->forceFill([
                    'failed_login_attempts' => $attempts,
                ])->save();

                RateLimiter::hit($this->throttleKey(), self::LOCKOUT_MINUTES * 60);

                throw ValidationException::withMessages([
                    'username' => "Username atau password salah. Sisa percobaan: {$remaining} kali sebelum akun dikunci 15 menit.",
                ]);
            }

            $user->forceFill([
                'failed_login_attempts' => 0,
                'locked_until' => null,
            ])->save();

            Auth::login($user, $this->boolean('remember'));
            RateLimiter::clear($this->throttleKey());

            return;
        }

        // Unknown username: track via RateLimiter to prevent brute-force enumeration
        RateLimiter::hit($this->throttleKey(), self::LOCKOUT_MINUTES * 60);
        $attempts = RateLimiter::attempts($this->throttleKey());
        $remaining = max(0, self::MAX_ATTEMPTS - $attempts);

        if ($remaining === 0) {
            event(new Lockout($this));

            throw ValidationException::withMessages([
                'username' => 'Terlalu banyak percobaan gagal (5 kali). Silakan coba lagi dalam 15 menit.',
            ]);
        }

        throw ValidationException::withMessages([
            'username' => "Username atau password salah. Sisa percobaan: {$remaining} kali sebelum dikunci 15 menit.",
        ]);
    }

    /**
     * Ensure the login request is not rate limited.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        if (! RateLimiter::tooManyAttempts($this->throttleKey(), self::MAX_ATTEMPTS)) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($this->throttleKey());
        $minutes = max(1, (int) ceil($seconds / 60));

        throw ValidationException::withMessages([
            'username' => "Terlalu banyak percobaan login. Silakan coba lagi dalam {$minutes} menit.",
        ]);
    }

    /**
     * Get the rate limiting throttle key for the request.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower(trim((string) $this->string('username'))).'|'.$this->ip());
    }
}
