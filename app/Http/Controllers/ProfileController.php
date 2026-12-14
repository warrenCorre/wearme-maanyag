<?php

namespace App\Http\Controllers;

use App\Services\AccountSessionService;
use App\Services\ProfilePhotoService;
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
    public function update(Request $request, StoreActivityRecorder $activities, AccountSessionService $sessions, ProfilePhotoService $photos): RedirectResponse
    {
        $user = Auth::user();

        $changesSignIn = $request->filled('password') || $request->input('email') !== $user->email;

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^\+?(?:[ ()-]*[0-9]){7,15}$/D'],
            'photo' => ['nullable', 'prohibited_if:remove_photo,1', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096'],
            'remove_photo' => ['sometimes', 'boolean'],
            'email' => [
                'required',
                'email',
                'max:150',
                Rule::unique('tbl_users', 'email')->ignore($user->id),
            ],
            'password' => ['nullable', 'string', Password::defaults(), 'confirmed'],
            'current_password' => [Rule::excludeIf(! $changesSignIn), 'required', 'string', 'current_password'],
        ], [
            'phone.regex' => 'Enter 7 to 15 digits. You can include spaces, parentheses, hyphens and a leading +.',
            'current_password.required' => 'Enter your current password to change your email or password.',
            'current_password.current_password' => 'This is not your current password.',
        ]);
        unset($validated['current_password'], $validated['photo'], $validated['remove_photo']);

        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        DB::transaction(function () use ($request, $user, $validated, $activities, $photos): void {
            $user->update($validated);
            if ($request->hasFile('photo')) {
                $photos->replace($user, $request->file('photo'));
            } elseif ($request->boolean('remove_photo') && $user->photoPath()) {
                $photos->remove($user);
            } elseif ($user->wasChanged(['name', 'phone', 'email', 'password'])) {
                $activities->record('profile_updated', 'user', $user->id, $user->id);
            }
        });

        $endedSessions = 0;

        if ($changesSignIn) {
            $request->session()->regenerate(destroy: true);
            $endedSessions = $sessions->end($user, $request->session()->getId());
        }

        return redirect()->route('profile.show')->with('status', $endedSessions > 0
            ? 'Profile updated. Your other signed-in devices were logged out.'
            : 'Profile updated successfully.');
    }
}
