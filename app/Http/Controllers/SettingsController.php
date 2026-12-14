<?php

namespace App\Http\Controllers;

use App\Services\AccountSessionService;
use App\Services\AssistantSavedChatService;
use App\Services\StoreActivityRecorder;
use App\Services\StoreSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Settings tabs of the Profile page: personal choices for either role, and store-wide ones for the Owner.
 */
class SettingsController extends Controller
{
    public function edit(Request $request, AccountSessionService $sessions, AssistantSavedChatService $savedChats): View
    {
        $user = $request->user();

        return view('profile.settings', [
            'user' => $user,
            'devices' => $sessions->activeFor($user, $request->session()->getId()),
            'savedChatCount' => $user->isStoreOwner() ? $savedChats->countFor($user) : 0,
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $user = $request->user();
        $rules = [
            'text_size' => ['required', Rule::in(['normal', 'large'])],
            'reduce_motion' => ['required', 'boolean'],
        ];

        if ($user->isStoreOwner()) {
            $rules += [
                'report_period' => ['required', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])],
                'maanyag_typing' => ['required', 'boolean'],
            ];
        }

        $validated = $request->validate($rules);

        foreach (['reduce_motion', 'maanyag_typing'] as $switch) {
            if (array_key_exists($switch, $validated)) {
                $validated[$switch] = $request->boolean($switch);
            }
        }

        $user->forceFill(['preferences' => $validated])->save();

        return redirect()->route('profile.settings.edit')->with('status', 'Your settings were saved.');
    }

    public function editStore(StoreSettingsService $settings): View
    {
        return view('profile.store', [
            'lowStockThreshold' => $settings->defaultLowStockThreshold(),
            'receiptMessage' => $settings->receiptMessage(),
        ]);
    }

    public function updateStore(Request $request, StoreSettingsService $settings): RedirectResponse
    {
        $validated = $request->validate([
            StoreSettingsService::LOW_STOCK_THRESHOLD => ['present', 'nullable', 'integer', 'min:0', 'max:100000'],
            StoreSettingsService::RECEIPT_MESSAGE => ['present', 'nullable', 'string', 'max:100'],
        ], [], [
            StoreSettingsService::LOW_STOCK_THRESHOLD => 'low-stock alert',
        ]);

        $changed = $settings->update($validated, $request->user());

        return redirect()->route('profile.store.edit')
            ->with('status', $changed ? 'Store settings saved.' : 'Nothing changed in your store settings.');
    }

    /** Sign out every other device, after checking that the person asking knows the password. */
    public function endOtherSessions(Request $request, AccountSessionService $sessions, StoreActivityRecorder $activities): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'current_password'],
        ], [
            'current_password.required' => 'Enter your current password to log out your other devices.',
            'current_password.current_password' => 'This is not your current password.',
        ]);

        $ended = $sessions->end($request->user(), $request->session()->getId());

        if ($ended > 0) {
            $activities->record('other_sessions_ended', 'user', $request->user()->id, $request->user()->id);
        }

        return redirect()->route('profile.settings.edit')->with('status', $ended > 0
            ? 'Your other devices were logged out.'
            : 'You were not logged in anywhere else.');
    }
}
