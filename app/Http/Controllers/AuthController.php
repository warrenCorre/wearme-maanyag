<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Notifications\ResetPasswordLink;
use App\Services\AccountSessionService;
use App\Services\StoreActivityRecorder;
use App\Services\StoreMailer;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\View\View;

class AuthController extends Controller
{
    private const MAX_LOGIN_ATTEMPTS = 5;

    private const LOGIN_LOCKOUT_SECONDS = 60;

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function showForgotPasswordForm(StoreMailer $mailer): View
    {
        return view('auth.forgot-password', ['available' => $mailer->canDeliver()]);
    }

    /** The answer is the same for every address, so nobody can find out who has an account here. */
    public function sendResetLinkEmail(Request $request, StoreMailer $mailer): RedirectResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:150'],
        ]);

        if (! $mailer->canDeliver()) {
            return back()->withErrors(['email' => "The store's email isn't set up yet, so no link was sent."])->withInput();
        }

        Password::sendResetLink([...$validated, 'status' => 'active'], function (User $user, string $token) use ($mailer): void {
            $mailer->sendLater($user->email, new ResetPasswordLink($token, $user->email));
        });

        return back()->with('status', 'If an active account uses that email, a link is on its way. Check your inbox and spam folder. You can ask for another after one minute.');
    }

    public function showResetPasswordForm(Request $request, string $token): View
    {
        $email = $request->query('email');
        $user = is_string($email) ? User::query()->where('email', $email)->where('status', 'active')->first() : null;

        return view('auth.reset-password', [
            'token' => $token,
            'email' => $email,
            'works' => $user !== null && Password::tokenExists($user, $token),
        ]);
    }

    public function resetPassword(Request $request, StoreActivityRecorder $activities, AccountSessionService $sessions, StoreMailer $mailer): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [...$validated, 'status' => 'active'],
            function (User $user, string $password) use ($activities, $sessions, $mailer): void {
                DB::transaction(function () use ($user, $password, $activities, $sessions): void {
                    $user->forceFill([
                        'password' => Hash::make($password),
                    ])->save();
                    $sessions->end($user);
                    $activities->record('password_reset', 'user', $user->id, $user->id);
                });

                event(new PasswordReset($user));
                $mailer->noticeOfChange($user->email, 'password');
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'Your password has been reset successfully.');
        }

        return back()->withErrors([
            'email' => 'This password reset link is invalid or expired.',
        ])->withInput($request->only('email'));
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        $throttleKey = Str::lower($credentials['email']).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_LOGIN_ATTEMPTS)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'email' => "Too many failed login attempts. Try again in {$seconds} seconds.",
            ])->onlyInput('email');
        }

        $user = User::where('email', $credentials['email'])->first();

        if (! $user) {
            RateLimiter::hit($throttleKey, self::LOGIN_LOCKOUT_SECONDS);

            return back()->withErrors([
                'email' => 'Invalid email or password.',
            ])->onlyInput('email');
        }

        if (! Hash::check($credentials['password'], $user->password)) {
            RateLimiter::hit($throttleKey, self::LOGIN_LOCKOUT_SECONDS);

            return back()->withErrors([
                'email' => 'Invalid email or password.',
            ])->onlyInput('email');
        }

        if ($user->status !== 'active') {
            RateLimiter::hit($throttleKey, self::LOGIN_LOCKOUT_SECONDS);

            return back()->withErrors([
                'email' => 'Your account is inactive.',
            ])->onlyInput('email');
        }

        RateLimiter::clear($throttleKey);

        Auth::login($user);
        $request->session()->regenerate();

        if ($user->role === 'store_owner') {
            return redirect('/dashboard');
        }

        if ($user->role === 'cashier') {
            return redirect()->route('sales.create');
        }

        Auth::logout();

        return back()->withErrors([
            'email' => 'Unauthorized account role.',
        ])->onlyInput('email');
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
