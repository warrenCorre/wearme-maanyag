<?php

namespace App\Http\Controllers;

use App\Notifications\TestEmail;
use App\Services\AccountSessionService;
use App\Services\AssistantSavedChatService;
use App\Services\RecordsBackupService;
use App\Services\StoreActivityRecorder;
use App\Services\StoreMailer;
use App\Services\StoreSettingsService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The Settings tab of the Profile page: personal choices for either role, plus store-wide ones for the Owner.
 */
class SettingsController extends Controller
{
    public function edit(Request $request, AccountSessionService $sessions, AssistantSavedChatService $savedChats, StoreSettingsService $storeSettings, RecordsBackupService $backups, StoreMailer $mailer): View
    {
        $user = $request->user();

        return view('profile.settings', [
            'user' => $user,
            'devices' => $sessions->activeFor($user, $request->session()->getId()),
            'savedChatCount' => $user->isStoreOwner() ? $savedChats->countFor($user) : 0,
            'lowStockThreshold' => $storeSettings->defaultLowStockThreshold(),
            'receiptMessage' => $storeSettings->receiptMessage(),
            'clearCustomerDetails' => $storeSettings->clearCustomerDetails(),
            'canSendEmail' => $mailer->canDeliver(),
            'backupMonths' => $user->isStoreOwner() ? $backups->months() : [],
            'missingBackupMonth' => $user->isStoreOwner() ? $backups->missingMonth() : null,
        ]);
    }

    /** Store-wide fields are validated and saved only for the Owner; anything extra a Cashier sends is ignored. */
    public function update(Request $request, StoreSettingsService $storeSettings): RedirectResponse
    {
        $user = $request->user();
        $personalRules = [
            'theme' => ['required', Rule::in(['device', 'light', 'dark'])],
            'text_size' => ['required', Rule::in(['normal', 'large'])],
            'reduce_motion' => ['required', 'boolean'],
        ];
        $storeRules = [];

        if ($user->isStoreOwner()) {
            $personalRules['report_period'] = ['required', Rule::in(['daily', 'weekly', 'monthly', 'yearly'])];
            $storeRules = [
                StoreSettingsService::LOW_STOCK_THRESHOLD => ['present', 'nullable', 'integer', 'min:0', 'max:100000'],
                StoreSettingsService::RECEIPT_MESSAGE => ['present', 'nullable', 'string', 'max:100'],
                StoreSettingsService::CLEAR_CUSTOMER_DETAILS => ['required', Rule::in(array_keys(StoreSettingsService::CUSTOMER_DETAILS_PERIODS))],
            ];
        }

        $validated = $request->validate([...$personalRules, ...$storeRules], [], [
            StoreSettingsService::LOW_STOCK_THRESHOLD => 'low-stock alert',
        ]);

        $preferences = array_intersect_key($validated, $personalRules);
        $preferences['reduce_motion'] = $request->boolean('reduce_motion');

        DB::transaction(function () use ($user, $preferences, $validated, $storeRules, $storeSettings): void {
            $user->forceFill(['preferences' => $preferences])->save();

            if ($storeRules !== []) {
                $storeSettings->update(array_intersect_key($validated, $storeRules), $user);
            }
        });

        return redirect()->route('profile.settings.edit')->with('status', 'Settings saved.');
    }

    /** Send one email to the Owner's own address, to see that the mail settings work. */
    public function testEmail(Request $request, StoreMailer $mailer): RedirectResponse
    {
        $error = $mailer->send($request->user()->email, new TestEmail);
        $settings = redirect()->to(route('profile.settings.edit').'#store-email');

        return $error === null
            ? $settings->with('status', 'Test email sent. Check your inbox and spam folder.')
            : $settings->withErrors(['store_email' => $error]);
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
