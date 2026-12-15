<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSessionService;
use App\Services\ProfileVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class ProfileVerificationController extends Controller
{
    public function __construct(private ProfileVerificationService $verification) {}

    public function show(Request $request, string $purpose): View
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);

        return view('profile.edit', [
            'user' => $user,
            'purpose' => $purpose,
            'available' => $this->verification->canDeliver(),
            'pending' => $request->boolean('restart') ? null : $this->verification->pending($user, $request->session()->getId(), $purpose),
        ]);
    }

    public function send(Request $request, string $purpose): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);
        $rules = ['current_password' => ['required', 'string', 'current_password']];
        if ($purpose === 'email') {
            $rules['new_email'] = ['required', 'string', 'email', 'max:150', Rule::notIn([$user->email]), Rule::unique('tbl_users', 'email')];
        }

        $validator = Validator::make($request->all(), $rules, [
            'current_password.required' => 'Enter your current password to change your email or password.',
            'current_password.current_password' => 'This is not your current password.',
            'new_email.not_in' => 'Enter a different email address.',
        ]);

        $restart = redirect()->route('profile.verification.show', ['purpose' => $purpose, 'restart' => 1]);
        if ($validator->fails()) {
            return $restart->withErrors($validator)->onlyInput('new_email');
        }

        $error = $this->verification->send($user, $request->session()->getId(), $purpose, $validator->validated()['new_email'] ?? null);

        return $error === null
            ? redirect()->route('profile.verification.show', $purpose)
            : $restart->withErrors(['verification' => $error])->onlyInput('new_email');
    }

    public function confirm(Request $request, string $purpose, AccountSessionService $sessions): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);
        $rules = ['code' => ['required', 'string', 'digits:6']];
        if ($purpose === 'email') {
            $rules['new_code'] = ['required', 'string', 'digits:6'];
        } else {
            $rules['password'] = ['required', 'string', 'confirmed', Password::defaults()];
        }

        $validator = Validator::make($request->all(), $rules);
        $retry = redirect()->route('profile.verification.show', $purpose);
        if ($validator->fails()) {
            return $retry->withErrors($validator);
        }

        $error = $this->verification->confirm($user, $request->session()->getId(), $purpose, $validator->validated());
        if ($error !== null) {
            return $retry->withErrors(['code' => $error]);
        }

        $user->refresh();
        $request->session()->regenerate(destroy: true);
        $ended = $sessions->end($user, $request->session()->getId());

        return redirect()->route('profile.show')->with('status', $ended > 0
            ? 'Profile updated. Your other signed-in devices were logged out.'
            : ucfirst($purpose).' updated successfully.');
    }

    /** Cashiers may change their own password, but only the Store Owner changes a Cashier's email. */
    private function authorizePurpose(User $user, string $purpose): void
    {
        abort_if($purpose === 'email' && ! $user->isStoreOwner(), 403);
    }
}
