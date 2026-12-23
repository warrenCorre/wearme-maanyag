<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\ProfileVerificationCode;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class ProfileVerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        config(['mail.default' => 'smtp']);
        $this->cashier = User::query()->create([
            'name' => 'Demo Cashier', 'email' => 'cashier@example.test',
            'password' => 'old-password-123', 'phone' => '0000000000',
            'address' => 'Test address', 'role' => 'cashier',
            'profile_image' => '', 'status' => 'active',
        ]);
    }

    public function test_only_authenticated_users_can_start_a_supported_change(): void
    {
        $this->post(route('profile.verification.send', 'email'))->assertRedirect(route('login'));
        $this->patch(route('profile.verification.confirm', 'password'))->assertRedirect(route('login'));
        $this->actingAs($this->cashier)->get(route('profile.verification.show', 'role'))->assertNotFound();
        $this->get(route('profile.edit'))->assertSee('Change password')
            ->assertDontSee('name="password"', false);

        $this->patch(route('profile.update'), [
            'name' => 'Altered', 'email' => 'other@example.test', 'password' => 'new-password-123',
            'current_password' => 'old-password-123', 'password_confirmation' => 'new-password-123',
        ])->assertSessionHasErrors(['password', 'email']);
        $this->assertSame('Demo Cashier', $this->cashier->refresh()->name);
        $this->assertSame('cashier@example.test', $this->cashier->email);
        $this->assertTrue(Hash::check('old-password-123', $this->cashier->password));
        Notification::assertNothingSent();
    }

    public function test_a_cashier_cannot_start_or_finish_an_email_change(): void
    {
        $this->cashier->update(['role' => 'store_owner']);
        $code = $this->start('email');
        $this->cashier->update(['role' => 'cashier']);

        $this->get(route('profile.verification.show', 'email'))->assertForbidden();
        $this->post(route('profile.verification.send', 'email'), [
            'current_password' => 'old-password-123', 'new_email' => 'new@example.test',
        ])->assertForbidden();
        $this->patch(route('profile.verification.confirm', 'email'), ['code' => $code])->assertForbidden();

        $this->assertSame('cashier@example.test', $this->cashier->refresh()->email);
        $this->get(route('profile.verification.show', 'password'))->assertOk();
        Notification::assertCount(1);
    }

    public function test_password_codes_are_sent_to_the_saved_address_and_work_only_once(): void
    {
        $token = Password::createToken($this->cashier);
        $code = $this->start();
        $this->get(route('profile.verification.code', 'password'))->assertOk()->assertSee('Check your email')->assertDontSee($code)
            ->assertSeeInOrder(['data-password-new data-password-strength', 'data-password-rules', 'data-password-match="password"'], false);
        $this->patch(route('profile.verification.confirm', 'password'), [
            'code' => $code, 'password' => 'abc', 'password_confirmation' => 'abc',
        ])->assertSessionHasErrors('password')->assertSessionMissing('_old_input.code');
        $this->assertTrue(Hash::check('old-password-123', $this->cashier->refresh()->password));
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))
            ->assertRedirect(route('profile.show'))->assertSessionHasNoErrors();
        $this->assertTrue(Hash::check('new-password-123', $this->cashier->refresh()->password));
        $this->assertFalse(Password::tokenExists($this->cashier, $token));
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
    }

    public function test_a_new_email_needs_one_code_from_its_own_inbox_and_cannot_be_swapped(): void
    {
        $this->cashier->update(['role' => 'store_owner']);
        $code = $this->start('email');
        Notification::assertCount(1);
        $this->get(route('profile.verification.code', 'email'))->assertSee('Code sent to new@example.test')->assertDontSee('Code sent to cashier@example.test');
        $confirm = route('profile.verification.confirm', 'email');
        $this->patch($confirm, [])->assertSessionHasErrors('code');
        $this->patch($confirm, ['code' => $code === '000000' ? '111111' : '000000'])->assertSessionHasErrors('code')->assertSessionMissing('_old_input.code');
        $this->assertSame('cashier@example.test', $this->cashier->refresh()->email);
        $this->patch($confirm, [
            'new_email' => 'spoof@example.test', ...$this->credentials($code),
        ])->assertRedirect(route('profile.show'))->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $this->cashier->refresh()->email);
        $this->assertTrue(Hash::check('old-password-123', $this->cashier->password));
        $this->assertDatabaseCount('tbl_store_activity_events', 1);
    }

    public function test_another_session_or_purpose_cannot_use_the_code(): void
    {
        $this->cashier->update(['role' => 'store_owner']);
        $code = $this->start();
        $this->patch(route('profile.verification.confirm', 'email'), ['code' => $code])
            ->assertSessionHasErrors('code');
        $this->withCookie(config('session.cookie'), str_repeat('a', 40))->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))
            ->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_resend_is_limited_and_replaces_the_previous_request(): void
    {
        $this->cashier->update(['role' => 'store_owner']);
        $code = $this->start();
        $this->post(route('profile.verification.send', 'password'), ['current_password' => 'old-password-123'])
            ->assertRedirect(route('profile.verification.code', 'password'))->assertSessionHasNoErrors();
        $this->post(route('profile.verification.send', 'email'), ['current_password' => 'old-password-123', 'new_email' => 'new@example.test'])
            ->assertSessionHasErrors('verification');
        Notification::assertCount(1);
        $this->travel(61)->seconds();
        $this->start('email');
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))
            ->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_opening_a_change_again_asks_for_the_current_password_and_ends_the_code(): void
    {
        $this->freezeSecond();
        $code = $this->start();
        $step = route('profile.verification.code', 'password');
        $this->get($step)->assertOk()->assertSee('Check your email')->assertSee('data-code-time="600"', false)->assertHeader('Cache-Control', 'no-store, private');
        $this->travel(20)->seconds();
        $this->get($step)->assertOk()->assertSee('data-code-time="580"', false);

        $this->get(route('profile.verification.show', 'password'))->assertOk()->assertSee('Confirm your identity')->assertSee('data-wait="40"', false);
        $this->get($step)->assertRedirect(route('profile.verification.show', 'password'))->assertSessionHasErrors('verification');
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))->assertRedirect($step)->assertSessionHasErrors('code');
        $this->followRedirects($this->get($step))->assertSee('Confirm your identity')->assertSee('This verification has expired or been replaced.');
        $this->assertTrue(Hash::check('old-password-123', $this->cashier->refresh()->password));
    }

    public function test_leaving_the_code_page_ends_the_code_only_for_that_browser(): void
    {
        $code = $this->start();
        $session = session()->getId();
        $this->withCookie(config('session.cookie'), str_repeat('a', 40))->delete(route('profile.verification.cancel', 'password'))->assertNoContent();
        $this->withCookie(config('session.cookie'), $session)->get(route('profile.verification.code', 'password'))->assertOk();
        $this->delete(route('profile.verification.cancel', 'password'))->assertNoContent();
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_ten_minutes_is_a_hard_limit(): void
    {
        $code = $this->start();
        $this->travel(10)->minutes();
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_five_failed_attempts_invalidate_the_code(): void
    {
        $code = $this->start();
        $confirm = route('profile.verification.confirm', 'password');
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->patch($confirm, $this->credentials($code === '000000' ? '111111' : '000000'))->assertSessionHasErrors('code');
        }
        $this->patch($confirm, $this->credentials($code))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_changed_sign_in_details_invalidate_the_code(): void
    {
        $code = $this->start();
        $this->cashier->update(['email' => 'changed@example.test']);
        $this->patch(route('profile.verification.confirm', 'password'), $this->credentials($code))->assertSessionHasErrors('code');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    public function test_log_mailer_and_failed_delivery_leave_no_active_challenge(): void
    {
        config(['mail.default' => 'log']);
        $show = route('profile.verification.show', 'password');
        $this->actingAs($this->cashier)->get($show)->assertSee('Email delivery is unavailable')->assertDontSee('Send code');
        $send = route('profile.verification.send', 'password');
        $this->post($send, ['current_password' => 'old-password-123'])->assertSessionHasErrors('verification');
        Notification::assertNothingSent();
        config(['mail.default' => 'smtp']);
        $this->mock(Dispatcher::class)->shouldReceive('send')->once()->andThrow(new RuntimeException('Delivery failed'));
        $this->post($send, ['current_password' => 'old-password-123'])->assertSessionHasErrors('verification');
        $this->get($show)->assertSee('Confirm your identity')->assertDontSee('Check your email');
        $this->assertDatabaseCount('tbl_store_activity_events', 0);
    }

    private function start(string $purpose = 'password'): string
    {
        $this->actingAs($this->cashier)->post(route('profile.verification.send', $purpose), [
            'current_password' => 'old-password-123', 'new_email' => 'new@example.test',
        ])->assertRedirect(route('profile.verification.code', $purpose))->assertSessionHasNoErrors();
        $this->withCookie(config('session.cookie'), session()->getId());

        return $this->codeFor($purpose === 'email' ? 'new@example.test' : 'cashier@example.test');
    }

    private function codeFor(string $email): string
    {
        $sent = Notification::sent(new AnonymousNotifiable, ProfileVerificationCode::class,
            fn (ProfileVerificationCode $notice, array $channels, AnonymousNotifiable $recipient): bool => $recipient->routes['mail'] === $email
        )->last();
        $this->assertInstanceOf(ProfileVerificationCode::class, $sent);
        $this->assertMatchesRegularExpression('/^\d{6}$/', $sent->code);

        return $sent->code;
    }

    /** @return array{code: string, password: string, password_confirmation: string} */
    private function credentials(string $code): array
    {
        return ['code' => $code, 'password' => 'new-password-123', 'password_confirmation' => 'new-password-123'];
    }
}
