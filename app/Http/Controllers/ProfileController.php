<?php

namespace App\Http\Controllers;

use App\Services\AccountSessionService;
use App\Services\StoreActivityRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileController extends Controller
{
    public function show(Request $request, AccountSessionService $sessions): View
    {
        $user = Auth::user();

        return view('profile.show', [
            'user' => $user,
            'deviceCount' => count($sessions->activeFor($user, $request->session()->getId())),
        ]);
    }

    public function edit(): View
    {
        return view('profile.edit', ['user' => Auth::user()]);
    }

    /**
     * Changing the email or password changes how the account is signed in to, so it needs the current
     * password and signs out every other device. Correcting a name does not.
     */
    public function update(Request $request, StoreActivityRecorder $activities, AccountSessionService $sessions): RedirectResponse
    {
        $user = Auth::user();

        $changesSignIn = $request->filled('password') || $request->input('email') !== $user->email;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('tbl_users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'string', Password::defaults(), 'confirmed'],
            'current_password' => [Rule::excludeIf(! $changesSignIn), 'required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Enter your current password to change your email or password.',
            'current_password.current_password' => 'This is not your current password.',
        ]);
        unset($validated['current_password']);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        DB::transaction(function () use ($user, $validated, $activities): void {
            $user->update($validated);
            if ($user->wasChanged(['name', 'email', 'password'])) {
                $activities->record('profile_updated', 'user', $user->id, $user->id);
            }
        });

        $endedSessions = 0;

        if ($user->wasChanged(['email', 'password'])) {
            $request->session()->regenerate(destroy: true);
            $endedSessions = $sessions->end($user, $request->session()->getId());
        }

        return redirect()->route('profile.show')->with('status', $endedSessions > 0
            ? 'Profile updated. Your other signed-in devices were logged out.'
            : 'Profile updated successfully.');
    }
}
