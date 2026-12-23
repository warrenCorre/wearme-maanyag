<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use InvalidArgumentException;

class UserSeeder extends Seeder
{
    /**
     * Create one Store Owner and one Cashier for a new local copy. No password is kept in the code:
     * it comes from .env, or a random one is made and shown once.
     */
    public function run(): void
    {
        $ownerPassword = $this->startingPassword('owner', 'SEED_OWNER_PASSWORD');
        $cashierPassword = $this->startingPassword('cashier', 'SEED_CASHIER_PASSWORD');

        User::create([
            'name' => 'Store Owner',
            'email' => 'owner@wearmemaanyag.com',
            'password' => $ownerPassword,
            'phone' => '09123456789',
            'address' => 'Wear Me Maanyag Thrift Store',
            'role' => 'store_owner',
            'profile_image' => 'default-profile.png',
            'status' => 'active',
        ]);

        User::create([
            'name' => 'Cashier',
            'email' => 'cashier@wearmemaanyag.com',
            'password' => $cashierPassword,
            'phone' => '09987654321',
            'address' => 'Wear Me Maanyag Thrift Store',
            'role' => 'cashier',
            'profile_image' => 'default-profile.png',
            'status' => 'active',
        ]);
    }

    private function startingPassword(string $account, string $setting): string
    {
        $password = (string) config("auth.seed_passwords.{$account}");

        if ($password === '') {
            $password = Str::password(16, symbols: false);
            $this->command?->warn("Password for the new {$account} account, shown only once: {$password}");

            return $password;
        }

        if (Validator::make(['password' => $password], ['password' => Password::defaults()])->fails()) {
            throw new InvalidArgumentException("{$setting} in .env is too weak. Use at least 10 characters with letters and numbers, or leave it empty for a random one.");
        }

        return $password;
    }
}
