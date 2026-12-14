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

    public function update(Request $request, StoreActivityRecorder $activities, ProfilePhotoService $photos): RedirectResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^\+?(?:[ ()-]*[0-9]){7,15}$/D'],
            'photo' => ['nullable', 'prohibited_if:remove_photo,1', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096'],
            'remove_photo' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'required', 'string', Rule::in([$user->email])],
            'password' => ['prohibited'],
        ], [
            'phone.regex' => 'Enter 7 to 15 digits. You can include spaces, parentheses, hyphens and a leading +.',
            'email.in' => 'Use Change email to verify your new address.',
            'password.prohibited' => 'Use Change password to verify your identity.',
        ]);
        $details = array_intersect_key($validated, array_flip(['name', 'phone']));

        DB::transaction(function () use ($request, $user, $details, $activities, $photos): void {
            $user->update($details);
            if ($request->hasFile('photo')) {
                $photos->replace($user, $request->file('photo'));
            } elseif ($request->boolean('remove_photo') && $user->photoPath()) {
                $photos->remove($user);
            } elseif ($user->wasChanged(['name', 'phone'])) {
                $activities->record('profile_updated', 'user', $user->id, $user->id);
            }
        });

        return redirect()->route('profile.show')->with('status', 'Profile updated successfully.');
    }
}
