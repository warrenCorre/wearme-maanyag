<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use InvalidArgumentException;
use Tests\TestCase;

class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_first_accounts_use_the_passwords_from_the_settings(): void
    {
        config(['auth.seed_passwords' => ['owner' => 'fictional-owner-1', 'cashier' => 'fictional-cashier-1']]);

        $this->seed(UserSeeder::class);

        $this->assertTrue(Hash::check('fictional-owner-1', User::query()->where('role', 'store_owner')->sole()->password));
        $this->assertTrue(Hash::check('fictional-cashier-1', User::query()->where('role', 'cashier')->sole()->password));
    }

    public function test_without_settings_each_account_gets_its_own_random_password_shown_once(): void
    {
        config(['auth.seed_passwords' => ['owner' => null, 'cashier' => null]]);

        Artisan::call('db:seed', ['--class' => UserSeeder::class]);

        preg_match_all('/new (owner|cashier) account, shown only once: (\w{16})/', Artisan::output(), $shown);
        $this->assertSame(['owner', 'cashier'], $shown[1]);
        $this->assertNotSame($shown[2][0], $shown[2][1]);
        $this->post(route('login.authenticate'), ['email' => 'owner@wearmemaanyag.com', 'password' => $shown[2][0]])->assertRedirect(route('dashboard'));
    }

    public function test_a_weak_password_in_the_settings_creates_no_account(): void
    {
        config(['auth.seed_passwords' => ['owner' => 'fictional-owner-1', 'cashier' => 'short1']]);

        try {
            $this->seed(UserSeeder::class);
            $this->fail('A weak starting password was accepted.');
        } catch (InvalidArgumentException $exception) {
            $this->assertStringContainsString('SEED_CASHIER_PASSWORD', $exception->getMessage());
            $this->assertStringNotContainsString('short1', $exception->getMessage());
        }

        $this->assertDatabaseCount('tbl_users', 0);
    }
}
