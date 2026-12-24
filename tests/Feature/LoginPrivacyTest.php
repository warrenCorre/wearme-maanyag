<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** A failed login must not tell a stranger which emails have an account. */
class LoginPrivacyTest extends TestCase
{
    use RefreshDatabase;

    private const KNOWN = 'fictional.owner@example.test';

    private const UNKNOWN = 'nobody@example.test';

    protected function setUp(): void
    {
        parent::setUp();
        User::query()->create([
            'name' => 'Fictional Owner', 'email' => self::KNOWN, 'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Fictional address', 'role' => 'store_owner', 'status' => 'active', 'profile_image' => 'default-profile.png',
        ]);
    }

    /** @return array<string, array{mixed, string}> */
    public static function badPasswords(): array
    {
        return [
            'wrong' => ['wrong-password-123', 'Invalid email or password.'],
            'a list' => [['wrong-password-123'], 'The password field must be a string.'],
            'empty' => ['', 'The password field is required.'],
        ];
    }

    #[DataProvider('badPasswords')]
    public function test_a_failed_login_answers_the_same_for_every_email(mixed $password, string $message): void
    {
        $answers = array_map(function (string $email) use ($password): array {
            $response = $this->from(route('login'))->post(route('login.authenticate'), ['email' => $email, 'password' => $password]);

            return [$response->status(), $response->headers->get('Location'), Arr::flatten(session('errors')['default']['messages'])];
        }, [self::KNOWN, self::UNKNOWN]);

        $this->assertSame([302, route('login'), [$message]], $answers[0]);
        $this->assertSame($answers[0], $answers[1]);
        $this->assertGuest();
    }

    public function test_an_unknown_email_costs_one_password_hash_like_a_known_one(): void
    {
        Hash::spy();

        $this->post(route('login.authenticate'), ['email' => self::UNKNOWN, 'password' => 'wrong-password-123']);

        Hash::shouldHaveReceived('make')->once();
    }

    public function test_the_right_password_still_logs_in(): void
    {
        $this->post(route('login.authenticate'), ['email' => self::KNOWN, 'password' => 'synthetic-password-123'])->assertRedirect('/dashboard');
        $this->assertAuthenticated();
    }
}
