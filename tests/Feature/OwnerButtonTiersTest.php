<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OwnerButtonTiersTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, array{string, int}> */
    public static function pages(): array
    {
        return [
            'products' => ['products.index', 1],
            'sales' => ['sales', 1],
            'unpaid' => ['unpaid.index', 1],
            'cashiers' => ['cashiers.index', 1],
            'categories' => ['categories.index', 1],
            'reports' => ['reports.index', 0],
            'product form' => ['products.create', 1],
            'cashier form' => ['cashiers.create', 1],
        ];
    }

    #[DataProvider('pages')]
    public function test_each_owner_page_has_at_most_one_filled_primary_button(string $routeName, int $expected): void
    {
        $owner = User::query()->create([
            'name' => 'Synthetic Owner', 'email' => 'owner@example.test',
            'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => 'store_owner',
            'profile_image' => '', 'status' => 'active',
        ]);

        $html = $this->actingAs($owner)->get(route($routeName))->assertOk()->getContent();

        // "Still there?" covers the whole page, so its button is never beside the page's own.
        $html = preg_replace('/<dialog[^>]*data-idle-logout.*?<\/dialog>/s', '', $html, -1, $questions);
        $this->assertSame(1, $questions);

        // A phone submit bar's button stands in for the form's own button and is never shown beside it.
        $standIns = substr_count($html, 'data-phone-submit-press=');

        $this->assertSame($expected, substr_count($html, 'border-rose-600 bg-rose-600 text-white shadow-card') - $standIns);
    }
}
