<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountChanged;
use App\Notifications\ProfileVerificationCode;
use App\Notifications\ResetPasswordLink;
use App\Notifications\TestEmail;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Tests\TestCase;

class StoreEmailTest extends TestCase
{
    use RefreshDatabase;

    private const NEUTRAL = 'If an active account uses that email, a link is on its way. Check your inbox and spam folder. You can ask for another after one minute.';

    private User $owner;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'smtp']);
        $this->owner = $this->createUser('store_owner', 'owner@example.test');
        $this->cashier = $this->createUser('cashier', 'cashier@example.test');
    }

    public function test_the_forgot_page_answers_the_same_for_every_address(): void
    {
        Notification::fake();
        $this->createUser('cashier', 'inactive@example.test', 'inactive');

        foreach (['owner@example.test', 'owner@example.test', 'nobody@example.test', 'inactive@example.test'] as $email) {
            $this->from(route('password.request'))->post(route('password.email'), ['email' => $email])
                ->assertRedirect(route('password.request'))->assertSessionHasNoErrors()->assertSessionHas('status', self::NEUTRAL);
        }

        Notification::assertCount(1);
        $this->assertSame('owner@example.test', $this->sentTo(ResetPasswordLink::class));
    }

    public function test_asking_or_trying_too_often_is_stopped(): void
    {
        Notification::fake();

        foreach (range(1, 5) as $try) {
            $this->post(route('password.email'), ['email' => "person{$try}@example.test"])->assertRedirect();
        }

        $this->post(route('password.email'), ['email' => 'person6@example.test'])->assertTooManyRequests();

        foreach (range(1, 10) as $try) {
            $this->post(route('password.update'), ['token' => 'wrong', 'email' => 'owner@example.test'])->assertRedirect();
        }

        $this->post(route('password.update'), ['token' => 'wrong', 'email' => 'owner@example.test'])->assertTooManyRequests();
    }

    public function test_without_a_working_email_the_pages_say_so_and_send_nothing(): void
    {
        config(['mail.default' => 'log']);
        Notification::fake();

        $this->get(route('password.request'))->assertOk()->assertSee('Ask the Store Owner to set a new password for you.')->assertDontSee('Send link');
        $this->post(route('password.email'), ['email' => 'owner@example.test'])->assertSessionHasErrors('email')->assertSessionMissing('status');
        $this->actingAs($this->owner)->get(route('profile.settings.edit'))->assertSee('Not set up yet, so password links')->assertDontSee('Send a test email to yourself');
        $this->post(route('profile.settings.test-email'))->assertSessionHasErrors('store_email');
        Notification::assertNothingSent();
        $this->assertDatabaseCount('tbl_password_reset_tokens', 0);
    }

    public function test_a_failed_email_never_breaks_the_page_or_leaks_into_the_log(): void
    {
        Log::spy();
        $this->mock(Dispatcher::class)->shouldReceive('send')->twice()->andThrow(new RuntimeException('Failed to authenticate owner@example.test'));

        $this->post(route('password.email'), ['email' => 'owner@example.test'])->assertRedirect()->assertSessionHas('status', self::NEUTRAL);
        $this->actingAs($this->owner)->post(route('profile.settings.test-email'))
            ->assertSessionHasErrors(['store_email' => 'The email provider refused the sign-in. Check the email address and its app password.']);

        $this->withCookie(config('session.cookie'), session()->getId())->get(route('profile.settings.edit'))->assertSeeInOrder(['id="store-email"', 'role="alert">The email provider refused the sign-in.'], false);

        Log::shouldHaveReceived('warning')->twice()->withArgs(fn (string $message, array $context): bool => ! str_contains($message.json_encode($context), 'example.test'));
    }

    public function test_the_emailed_link_works_once_and_the_change_is_told(): void
    {
        Notification::fake();
        $this->post(route('password.email'), ['email' => 'owner@example.test']);
        $link = Notification::sent(new AnonymousNotifiable, ResetPasswordLink::class)->sole();

        $this->get($link->url)->assertOk()->assertSee('Save password')->assertSeeInOrder(['data-password-new', 'data-password-rules', '10+ characters', 'A letter', 'A number', 'data-password-match="password"'], false);
        $this->post(route('password.update'), [
            'token' => $link->token, 'email' => 'owner@example.test', 'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertRedirect(route('password.changed'));

        $this->assertTrue(Hash::check('Fresh-password-2026', $this->owner->fresh()->password));
        $this->assertSame('owner@example.test', $this->sentTo(AccountChanged::class));
        $this->get($link->url)->assertOk()->assertSee('This link no longer works')->assertSee('Get a new link')->assertDontSee('Save password');
    }

    public function test_after_sending_the_page_says_to_check_the_email_and_offers_another_after_a_minute(): void
    {
        Notification::fake();
        $this->freezeSecond();

        foreach (['owner@example.test', 'nobody@example.test'] as $email) {
            $this->followingRedirects()->post(route('password.email'), ['email' => $email])
                ->assertOk()->assertSee('Check your email')->assertSee($email)->assertSee('data-wait="60"', false)->assertDontSee('Send link');
        }

        $this->travel(20)->seconds();
        $this->get(route('password.request'))->assertSee('Check your email')->assertSee('data-wait="40"', false);
        $this->travel(2)->minutes();
        $this->get(route('password.request'))->assertSee('data-wait="0"', false);
        $this->get(route('password.request', ['new' => 1]))->assertSee('Send link')->assertDontSee('Check your email');
    }

    public function test_the_new_password_page_shows_no_email_box_and_keeps_its_address_private(): void
    {
        $page = $this->get(route('password.reset', ['token' => Password::createToken($this->owner), 'email' => 'owner@example.test']))
            ->assertOk()->assertHeader('Referrer-Policy', 'same-origin')->assertSee('o•••@example.test')->assertDontSee('for="email"', false);

        $this->assertMatchesRegularExpression('/<input class="sr-only"[^>]*name="email" value="owner@example\.test" autocomplete="username"[^>]*readonly>/', $page->getContent());
        $this->post(route('password.update'), ['token' => 'any', 'email' => 'owner@example.test', 'password' => 'Fresh-password-2026', 'password_confirmation' => 'Other-password-2026'])
            ->assertSessionHasErrors(['password' => 'The two passwords do not match.']);
        $this->get(route('password.reset', ['token' => 'wrong', 'email' => 'owner@example.test']))->assertSee('This link no longer works')->assertDontSee('o•••@example.test');
    }

    public function test_after_a_reset_a_signed_in_browser_sees_the_changed_page_and_logs_in_again(): void
    {
        config(['session.driver' => 'database']);
        $this->get(route('password.changed'))->assertRedirect(route('login'));

        $this->actingAs($this->owner)->post(route('password.update'), [
            'token' => Password::createToken($this->owner), 'email' => 'owner@example.test', 'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026',
        ])->assertRedirect(route('password.changed'));

        $this->assertGuest();
        $this->get(route('password.changed'))->assertOk()->assertSee('Password changed')->assertSee('Log in here')->assertDontSee('owner@example.test');
        $this->get(route('login'))->assertOk()->assertSee('value="owner@example.test"', false);
        $this->get(route('login'))->assertDontSee('owner@example.test');
    }

    public function test_sign_in_buttons_say_what_they_are_doing(): void
    {
        Notification::fake();
        $reset = route('password.reset', ['token' => Password::createToken($this->owner), 'email' => 'owner@example.test']);

        foreach ([route('login') => 'Logging in…', route('password.request') => 'Sending…', $reset => 'Saving…'] as $url => $label) {
            $this->get($url)->assertOk()->assertSee('data-busy="'.$label.'"', false)->assertSee("querySelector('[data-busy]')", false);
        }

        $this->followingRedirects()->post(route('password.email'), ['email' => 'nobody@example.test'])
            ->assertSee('data-busy="Sending…" data-send-again', false);
    }

    public function test_an_expired_link_or_an_inactive_account_cannot_reset(): void
    {
        $token = Password::createToken($this->cashier);
        $this->cashier->update(['status' => 'inactive']);
        $form = ['token' => $token, 'email' => 'cashier@example.test', 'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026'];

        $this->get(route('password.reset', ['token' => $token, 'email' => 'cashier@example.test']))->assertSee('This link no longer works');
        $this->post(route('password.update'), $form)->assertSessionHasErrors(['email' => 'This password reset link is invalid or expired.']);

        $this->cashier->update(['status' => 'active']);
        $this->travel(61)->minutes();
        $this->get(route('password.reset', ['token' => $token, 'email' => 'cashier@example.test']))->assertSee('This link no longer works');
        $this->get(route('password.reset', ['token' => $token]).'?email[]=x')->assertOk()->assertSee('This link no longer works');
        $this->post(route('password.update'), $form)->assertSessionHasErrors('email');
        $this->assertTrue(Hash::check('synthetic-password-123', $this->cashier->fresh()->password));
    }

    public function test_the_code_email_attaches_nothing_and_shows_the_logo_only_from_a_public_address(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'https://store.example.test']);
        Notification::route('mail', 'owner@example.test')->notifyNow(new ProfileVerificationCode('200640', 'email'));
        $email = Mail::mailer('array')->getSymfonyTransport()->messages()->sole()->getOriginalMessage();

        $this->assertSame([], $email->getAttachments());
        $this->assertStringContainsString("url('https://store.example.test/images/email-logo.png')", $email->getHtmlBody());
        $this->assertStringNotContainsString('<img', $email->getHtmlBody());
        $this->assertFileExists(public_path('images/email-logo.png'));
        // Every digit stays plain text, so the code can be selected and copied; each zero carries a slash.
        $this->assertStringContainsString('200640', strip_tags($email->getHtmlBody()));
        $this->assertSame(3, substr_count($email->getHtmlBody(), 'linear-gradient('));
        $this->assertStringContainsString('200640', $email->getTextBody());

        config(['app.url' => 'http://localhost:8000']);
        $this->assertStringNotContainsString('url(', (string) (new ProfileVerificationCode('123456', 'email'))->toMail(new AnonymousNotifiable)->render());
    }

    public function test_a_changed_email_is_told_to_the_old_address(): void
    {
        Notification::fake();
        $this->actingAs($this->owner)->post(route('profile.verification.send', 'email'), ['current_password' => 'synthetic-password-123', 'new_email' => 'new@example.test'])->assertSessionHasNoErrors();
        $this->assertSame('new@example.test', $this->sentTo(ProfileVerificationCode::class));
        $code = Notification::sent(new AnonymousNotifiable, ProfileVerificationCode::class)->sole()->code;
        $this->withCookie(config('session.cookie'), session()->getId())->patch(route('profile.verification.confirm', 'email'), ['code' => $code])->assertRedirect(route('profile.show'));

        $this->assertSame('new@example.test', $this->owner->fresh()->email);
        $this->assertSame('owner@example.test', $this->sentTo(AccountChanged::class));
    }

    public function test_a_cashier_is_told_when_the_owner_changes_their_sign_in(): void
    {
        Notification::fake();
        $details = ['name' => 'Renamed', 'email' => 'cashier@example.test', 'phone' => '0000000000', 'address' => 'Synthetic address'];

        $this->actingAs($this->owner)->put(route('cashiers.update', $this->cashier), $details)->assertSessionHasNoErrors();
        Notification::assertNothingSent();

        $this->put(route('cashiers.update', $this->cashier), [...$details, 'password' => 'Fresh-password-2026', 'password_confirmation' => 'Fresh-password-2026'])->assertSessionHasNoErrors();
        $this->assertSame('cashier@example.test', $this->sentTo(AccountChanged::class));
        $this->assertTrue(Notification::sent(new AnonymousNotifiable, AccountChanged::class)->sole()->byOwner);
    }

    public function test_only_an_owner_can_send_the_test_and_only_to_their_own_address(): void
    {
        Notification::fake();
        $this->actingAs($this->cashier)->post(route('profile.settings.test-email'))->assertForbidden();
        $this->get(route('profile.settings.edit'))->assertDontSee('Store email');

        $this->actingAs($this->owner)->post(route('profile.settings.test-email'), ['email' => 'other@example.test'])->assertSessionHas('status', 'Test email sent. Check your inbox and spam folder.');
        $this->assertSame('owner@example.test', $this->sentTo(TestEmail::class));
    }

    public function test_every_email_has_the_store_name_a_logo_and_a_plain_version(): void
    {
        config(['mail.default' => 'array', 'app.url' => 'https://store.example.test']);
        $link = new ResetPasswordLink('synthetic-token', 'owner@example.test');

        foreach ([$link, new ProfileVerificationCode('012345', 'password'), new AccountChanged('email', 'December 23, 2026, 9:00 AM'), new TestEmail] as $notice) {
            Notification::route('mail', 'owner@example.test')->notifyNow($notice);
        }

        $messages = Mail::mailer('array')->getSymfonyTransport()->messages()->map->getOriginalMessage();
        $this->assertCount(4, $messages);

        foreach ($messages as $message) {
            $this->assertSame('Wear Me Maanyag', $message->getFrom()[0]->getName());
            $this->assertStringContainsString('https://store.example.test/images/email-logo.png', $message->getHtmlBody());
            $this->assertCount(0, $message->getAttachments());
            $this->assertStringNotContainsString('Laravel', $message->getHtmlBody().$message->getTextBody().$message->getSubject());
            $this->assertStringNotContainsString('<', $message->getTextBody());
        }

        $this->assertStringContainsString($link->url, $messages[0]->getTextBody());
        $this->assertStringContainsString('012345', $messages[1]->getTextBody());
        $this->assertStringNotContainsString('012345', $messages[1]->getSubject());
    }

    public function test_production_links_use_the_store_address_not_the_requested_host(): void
    {
        config(['app.url' => 'https://store.example.test']);
        $this->app['env'] = 'production';
        $url = (new ResetPasswordLink('synthetic-token', 'owner@example.test'))->url;
        $this->app['env'] = 'testing';

        $this->assertStringStartsWith('https://store.example.test/reset-password/synthetic-token?email=', $url);
    }

    /** @param class-string $notice */
    private function sentTo(string $notice): string
    {
        $addresses = [];
        Notification::sent(new AnonymousNotifiable, $notice, function ($sent, array $channels, AnonymousNotifiable $recipient) use (&$addresses): bool {
            $addresses[] = $recipient->routes['mail'];

            return true;
        });
        $this->assertCount(1, $addresses);

        return $addresses[0];
    }

    private function createUser(string $role, string $email, string $status = 'active'): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => $status,
        ]);
    }
}
