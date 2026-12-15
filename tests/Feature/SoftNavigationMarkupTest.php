<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class SoftNavigationMarkupTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string}> */
    public static function softPages(): array
    {
        return [
            'products' => ['products.index'],
            'cashiers' => ['cashiers.index'],
            'categories' => ['categories.index'],
            'sales' => ['sales'],
            'unpaid' => ['unpaid.index'],
        ];
    }

    #[DataProvider('softPages')]
    public function test_list_pages_opt_in_to_in_page_content_swaps(string $routeName): void
    {
        $this->actingAs($this->owner())->get(route($routeName))
            ->assertOk()
            ->assertSee('data-soft-nav', false)
            ->assertSee('data-soft-region', false);
    }

    public function test_the_sidebar_logo_is_written_into_the_page_so_it_never_reloads(): void
    {
        $this->actingAs($this->owner())->get(route('profile.show'))
            ->assertOk()
            ->assertSee('src="data:image/webp;base64,', false)
            ->assertDontSee('images/wear-me-maanyag-logo.webp', false);
    }

    public function test_other_pages_do_not_opt_in(): void
    {
        $this->actingAs($this->owner())->get(route('dashboard'))
            ->assertOk()
            ->assertDontSee('data-soft-nav', false);
    }

    public function test_an_in_page_swap_request_gets_the_normal_full_page(): void
    {
        $this->actingAs($this->owner())
            ->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'text/html'])
            ->get(route('cashiers.index', ['status' => 'inactive']))
            ->assertOk()
            ->assertSee('data-soft-region', false)
            ->assertSee('Cashier accounts');
    }

    private function owner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
