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
use Illuminate\Http\Response;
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

    /** The same wait as auth.passwords.users.throttle, so "Send again" is offered once it can work. */
    private const RESEND_SECONDS = 60;

    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function showForgotPasswordForm(Request $request, StoreMailer $mailer): View
    {
        $sent = $request->boolean('new') ? null : $request->session()->get('reset_link');

        // Reloading the page keeps the "Check your email" screen and its countdown.
        if ($sent !== null) {
            $request->session()->keep(['reset_link', 'status']);
        }

        return view('auth.forgot-password', [
            'available' => $mailer->canDeliver(),
            'sentTo' => $sent['email'] ?? null,
            'wait' => $sent === null ? 0 : max(0, $sent['at'] + self::RESEND_SECONDS - now()->getTimestamp()),
        ]);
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

        return redirect()->route('password.request')
            ->with('status', 'If an active account uses that email, a link is on its way. Check your inbox and spam folder. You can ask for another after one minute.')
            ->with('reset_link', ['email' => $validated['email'], 'at' => now()->getTimestamp()]);
    }

    public function showResetPasswordForm(Request $request, string $token): Response
    {
        $email = $request->query('email');
        $user = is_string($email) ? User::query()->where('email', $email)->where('status', 'active')->first() : null;

        // The address of this page is the key to the account, so no other site may be told of it.
        return response()->view('auth.reset-password', [
            'token' => $token,
            'email' => $user?->email,
            'shownEmail' => $user === null ? null : Str::substr($user->email, 0, 1).'•••@'.Str::after($user->email, '@'),
            'works' => $user !== null && Password::tokenExists($user, $token),
        ])->header('Referrer-Policy', 'same-origin');
    }

    /** Shown once after a reset, often on a phone while the person works on another device. */
    public function showPasswordChanged(Request $request): View|RedirectResponse
    {
        if (! $request->session()->has('signin_email')) {
            return redirect()->route('login');
        }

        $request->session()->keep('signin_email');

        return view('auth.password-changed');
    }

    public function resetPassword(Request $request, StoreActivityRecorder $activities, AccountSessionService $sessions, StoreMailer $mailer): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ], ['password.confirmed' => 'The two passwords do not match.']);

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
            // This browser may have been signed in too. Its session has just ended, so the next page needs a new one.
            if (Auth::check()) {
                Auth::logout();
            }
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return redirect()->route('password.changed')->with('signin_email', $validated['email']);
        }

        return back()->withErrors([
            'email' => 'This password reset link is invalid or expired.',
        ])->withInput($request->only('email'));
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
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
            // As slow as checking a real password, so the wait does not tell which emails have an account.
            Hash::make('no such account');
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

    /** Someone is still using an open page. Any request keeps the session, so this one does nothing else. */
    public function touch(): Response
    {
        return response()->noContent();
    }

    public function logout(Request $request)
    {
        Auth::logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
