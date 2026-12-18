<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ChangePasswordController extends Controller
{
    public const MAX_ATTEMPTS = 5;

    public const LOCKOUT_MINUTES = 15;

    public function __construct(
        private readonly AuditLogService $auditLogService,
    ) {}

    /**
     * Display the Change Password page (Layar 47).
     */
    public function edit(Request $request): Response
    {
        return Inertia::render('auth/change-password', [
            'mustChangePassword' => (bool) $request->user()?->must_change_password,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Update the user's password with rate-limiting and optional logout from other devices.
     */
    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if ($user->locked_until !== null && $user->locked_until->isFuture()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('login')->withErrors([
                'username' => 'Akun terkunci selama 15 menit karena terlalu banyak percobaan salah password.',
            ]);
        }

        $request->validate([
            'current_password' => ['required', 'string'],
        ], [
            'current_password.required' => 'Password lama wajib diisi.',
        ]);

        if (! Hash::check((string) $request->input('current_password'), $user->password)) {
            $attempts = $user->failed_login_attempts + 1;
            $remaining = self::MAX_ATTEMPTS - $attempts;

            if ($attempts >= self::MAX_ATTEMPTS) {
                $user->forceFill([
                    'failed_login_attempts' => $attempts,
                    'locked_until' => now()->addMinutes(self::LOCKOUT_MINUTES),
                ])->save();

                Auth::guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->withErrors([
                    'username' => 'Salah password lama 5 kali. Akun dikunci selama 15 menit.',
                ]);
            }

            $user->forceFill([
                'failed_login_attempts' => $attempts,
            ])->save();

            throw ValidationException::withMessages([
                'current_password' => "Password lama salah. Sisa percobaan: {$remaining} kali sebelum akun dikunci 15 menit.",
            ]);
        }

        $validated = $request->validate([
            'password' => [
                'required',
                'string',
                Password::min(8)->letters()->numbers(),
                'different:current_password',
                'confirmed',
                function (string $attribute, mixed $value, \Closure $fail) use ($user): void {
                    if (mb_strtolower((string) $value) === mb_strtolower($user->username)) {
                        $fail('Password baru tidak boleh sama dengan username.');
                    }
                },
            ],
            'logout_other_devices' => ['nullable', 'boolean'],
        ], [
            'password.required' => 'Password baru wajib diisi.',
            'password.min' => 'Password baru minimal 8 karakter.',
            'password.different' => 'Password baru harus berbeda dari password lama.',
            'password.confirmed' => 'Konfirmasi password baru tidak cocok.',
        ]);

        $wasForced = (bool) $user->must_change_password;
        $logoutOtherDevices = $request->boolean('logout_other_devices');

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
            'failed_login_attempts' => 0,
            'locked_until' => null,
        ])->save();

        if ($logoutOtherDevices) {
            Auth::logoutOtherDevices($validated['password']);

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $user->id)
                    ->where('id', '!=', $request->session()->getId())
                    ->delete();
            }
        }

        $this->auditLogService->log(
            action: 'change_password',
            tableName: 'users',
            recordId: $user->id,
            oldValues: [
                'must_change_password' => $wasForced,
            ],
            newValues: [
                'must_change_password' => false,
                'logout_other_devices' => $logoutOtherDevices,
            ],
            reason: $wasForced ? 'Wajib ganti password pertama kali' : 'Ganti password mandiri',
            userId: $user->id,
        );

        return redirect()->route('dashboard')->with('success', 'Password berhasil diperbarui.');
    }
}
