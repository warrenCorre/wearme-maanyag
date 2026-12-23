<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\AccountSessionService;
use App\Services\ProfileVerificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileVerificationController extends Controller
{
    public function __construct(private ProfileVerificationService $verification) {}

    /** Step 1. Opening it always ends a code that is still waiting, so nobody can skip the current password. */
    public function show(Request $request, string $purpose): Response
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);
        $this->verification->cancel($user, $request->session()->getId());

        return $this->page([
            'user' => $user,
            'purpose' => $purpose,
            'available' => $this->verification->canDeliver(),
            'pending' => null,
            'wait' => $this->verification->wait($user),
        ]);
    }

    /** Step 2, on its own address, so refreshing it keeps the code. */
    public function code(Request $request, string $purpose): Response|RedirectResponse
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);
        $pending = $this->verification->pending($user, $request->session()->getId(), $purpose);

        if ($pending === null) {
            $restart = redirect()->route('profile.verification.show', $purpose);
            $request->session()->reflash();

            return $request->session()->has('errors')
                ? $restart
                : $restart->withErrors(['verification' => 'That step has ended. Enter your current password to get a new code.']);
        }

        return $this->page([
            'user' => $user,
            'purpose' => $purpose,
            'available' => true,
            'pending' => $pending,
        ]);
    }

    /** The code page calls this when the person leaves it for another page of the system. */
    public function cancel(Request $request, string $purpose): Response
    {
        $this->verification->cancel($request->user(), $request->session()->getId());

        return response()->noContent();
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

        $restart = redirect()->route('profile.verification.show', $purpose);
        if ($validator->fails()) {
            return $restart->withErrors($validator)->onlyInput('new_email');
        }

        $newEmail = $validator->validated()['new_email'] ?? null;
        $error = $this->verification->send($user, $request->session()->getId(), $purpose, $newEmail);

        // A second press while the first code is on its way goes to that code.
        $pending = $error === null ? null : $this->verification->pending($user, $request->session()->getId(), $purpose);
        if ($pending !== null && $pending['email'] === $newEmail) {
            $error = null;
        }

        return $error === null
            ? redirect()->route('profile.verification.code', $purpose)
            : $restart->withErrors(['verification' => $error])->onlyInput('new_email');
    }

    public function confirm(Request $request, string $purpose, AccountSessionService $sessions): RedirectResponse
    {
        $user = $request->user();
        $this->authorizePurpose($user, $purpose);
        $rules = ['code' => ['required', 'string', 'digits:6']];
        if ($purpose === 'password') {
            $rules['password'] = ['required', 'string', 'confirmed', Password::defaults()];
        }

        $validator = Validator::make($request->all(), $rules);
        $retry = redirect()->route('profile.verification.code', $purpose);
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

    /**
     * The browser must ask again on Back, or it shows its own copy of a step that has ended.
     *
     * @param  array<string, mixed>  $data
     */
    private function page(array $data): Response
    {
        return response()->view('profile.edit', $data)->header('Cache-Control', 'no-store, private');
    }

    /** Cashiers may change their own password, but only the Store Owner changes a Cashier's email. */
    private function authorizePurpose(User $user, string $purpose): void
    {
        abort_if($purpose === 'email' && ! $user->isStoreOwner(), 403);
    }
}
