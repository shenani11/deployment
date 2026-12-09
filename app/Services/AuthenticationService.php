<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthenticationService
{
    public function authenticate(string $login, string $password, bool $remember, string $ip, Request $request): void
    {
        $key = $this->throttleKey($login, $ip);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            event(new Lockout($request));
            $seconds = RateLimiter::availableIn($key);

            throw ValidationException::withMessages([
                'login' => __('auth.throttle', [
                    'seconds' => $seconds,
                    'minutes' => ceil($seconds / 60),
                ]),
            ]);
        }

        $field = filter_var($login, FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
        $authenticated = DB::transaction(function () use ($field, $login, $password, $remember): bool {
            $authenticated = Auth::attempt([$field => $login, 'password' => $password], $remember);

            if (! $authenticated && $field === 'username') {
                $authenticated = Auth::attempt(['name' => $login, 'password' => $password], $remember);
            }

            return $authenticated;
        });

        if (! $authenticated) {
            RateLimiter::hit($key);

            throw ValidationException::withMessages(['login' => __('auth.failed')]);
        }

        RateLimiter::clear($key);
    }

    public function register(array $data): User
    {
        $user = DB::transaction(fn (): User => User::create([
            'name' => trim(strip_tags($data['name'])),
            'username' => trim($data['username']),
            'email' => strtolower(trim($data['email'])),
            'password' => $data['password'],
        ]));

        event(new Registered($user));
        Auth::login($user);

        return $user;
    }

    public function sendPasswordResetLink(string $email): string
    {
        return DB::transaction(fn (): string => Password::sendResetLink(['email' => $email]));
    }

    public function resetPassword(array $data): string
    {
        $resetUser = null;

        $status = DB::transaction(function () use ($data, &$resetUser): string {
            return Password::reset($data, function (User $user, string $password) use (&$resetUser): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                $resetUser = $user;
            });
        });

        if ($status === Password::PasswordReset && $resetUser instanceof User) {
            event(new PasswordReset($resetUser));
        }

        return $status;
    }

    public function confirmPassword(User $user, string $password): bool
    {
        return DB::transaction(fn (): bool => Auth::guard('web')->validate([
            'email' => $user->email,
            'password' => $password,
        ]));
    }

    public function logout(): void
    {
        DB::transaction(fn () => Auth::guard('web')->logout());
    }

    private function throttleKey(string $login, string $ip): string
    {
        return Str::transliterate(Str::lower($login).'|'.$ip);
    }
}
