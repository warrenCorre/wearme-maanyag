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
            'reports' => ['reports.index'],
            'receipts' => ['receipts.index'],
        ];
    }

    #[DataProvider('softPages')]
    public function test_list_pages_opt_in_to_in_page_content_swaps(string $routeName): void
    {
        $this->actingAs($this->owner())->get(route($routeName))
            ->assertOk()
            ->assertSee('data-soft-nav', false)
            ->assertSee('data-soft-region', false)
            ->assertSeeInOrder(['window.pageListeners.begin();', 'window.pageListeners.end();'], false);
    }

    public function test_the_sidebar_logo_is_written_into_the_page_so_it_never_reloads(): void
    {
        $this->actingAs($this->owner())->get(route('profile.show'))
            ->assertOk()
            ->assertSee('src="data:image/webp;base64,', false)
            ->assertDontSee('images/wear-me-maanyag-logo.webp', false);
    }

    public function test_the_sidebar_can_collapse_and_its_logo_reloads_the_page(): void
    {
        $this->actingAs($this->owner())->get(route('products.index', ['status' => 'low_stock']))
            ->assertOk()
            ->assertSee('data-sidebar-toggle', false)
            ->assertSee('aria-label="Collapse sidebar"', false)
            ->assertSee('href="'.e(route('products.index', ['status' => 'low_stock'])).'" title="Reload this page"', false)
            ->assertSee('data-tip="Products"', false);
    }

    public function test_phones_get_a_bar_with_the_sidebar_button_and_the_page_name(): void
    {
        $this->actingAs($this->owner())->get(route('products.index'))
            ->assertOk()
            ->assertSeeInOrder([
                'data-app-bar',
                'data-sidebar-open aria-controls="app-sidebar" aria-expanded="false" aria-label="Open menu"',
                '> Products </p>',
            ], false)
            ->assertSee('aria-label="Close menu"', false)
            ->assertDontSee('>Menu</button>', false);
    }

    public function test_the_theme_choice_shows_icons_with_their_names_kept(): void
    {
        $this->actingAs($this->owner())->get(route('profile.settings.edit'))
            ->assertOk()
            ->assertSee('title="Device"', false)
            ->assertSee('title="Light"', false)
            ->assertSee('title="Dark"', false)
            ->assertSee('<span class="sr-only">Dark</span>', false);
    }

    public function test_reports_keeps_its_header_and_period_form_and_dims_only_the_report_panels(): void
    {
        $this->actingAs($this->owner())->get(route('reports.index', ['period' => 'monthly']))
            ->assertOk()
            ->assertSeeInOrder([
                'id="page-header" data-soft-keep',
                'period\u0022:\u0022monthly',
                'id="report-period-form" method="GET" action="'.route('reports.index').'" data-soft-keep',
            ], false)
            ->assertSeeInOrder([
                'id="sales-report-panel" role="tabpanel" aria-labelledby="sales-tab-button" data-soft-busy',
                'id="inventory-report-panel" role="tabpanel" aria-labelledby="inventory-tab-button" data-soft-busy',
            ], false);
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
