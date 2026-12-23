<?php

namespace App\Http\Controllers;

use App\Services\ProfileActivityService;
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
    public function show(ProfileActivityService $activity): View
    {
        return view('profile.show', ['user' => Auth::user(), 'activity' => $activity->recentFor(Auth::user())]);
    }

    public function edit(): View
    {
        return view('profile.edit', ['user' => Auth::user()]);
    }

    public function update(Request $request, StoreActivityRecorder $activities, ProfilePhotoService $photos): RedirectResponse
    {
        $user = $request->user();
        $nameRules = $user->isStoreOwner() ? ['required', 'string', 'max:150'] : ['sometimes', 'required', 'string', Rule::in([$user->name])];

        $validated = $request->validate([
            'name' => $nameRules,
            'phone' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^\+?(?:[ ()-]*[0-9]){7,15}$/D'],
            'address' => ['sometimes', 'required', 'string', 'max:255'],
            'photo' => ['nullable', 'prohibited_if:remove_photo,1', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096'],
            'remove_photo' => ['sometimes', 'boolean'],
            'email' => ['sometimes', 'required', 'string', Rule::in([$user->email])],
            'password' => ['prohibited'],
        ], [
            'name.in' => 'Ask the Store Owner to change your name.',
            'phone.regex' => 'Enter 7 to 15 digits. You can include spaces, parentheses, hyphens and a leading +.',
            'email.in' => $user->isStoreOwner() ? 'Use Change email to verify your new address.' : 'Ask the Store Owner to change your email.',
            'password.prohibited' => 'Use Change password to verify your identity.',
        ]);
        $details = array_intersect_key($validated, array_flip(['name', 'phone', 'address']));

        DB::transaction(function () use ($request, $user, $details, $activities, $photos): void {
            $user->update($details);
            if ($request->hasFile('photo')) {
                $photos->replace($user, $request->file('photo'));
            } elseif ($request->boolean('remove_photo') && $user->photoPath()) {
                $photos->remove($user);
            } elseif ($user->wasChanged(['name', 'phone', 'address'])) {
                $activities->record('profile_updated', 'user', $user->id, $user->id);
            }
        });

        return redirect()->route('profile.show')->with('status', 'Profile updated successfully.');
    }
}
