<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Tests\TestCase;

class PageSkeletonTest extends TestCase
{
    use RefreshDatabase;

    private function makeUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $role.'@example.test', 'password' => 'synthetic-password', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role, 'profile_image' => 'default-profile.png', 'status' => 'active',
        ]);
    }

    /** @return Collection<int, array{pattern: string, title: string, shape: string}> */
    private function pagesFor(User $user): Collection
    {
        $html = $this->actingAs($user)->get(route('profile.show'))->assertOk()->getContent();
        preg_match_all('/<template data-page-skeleton="([a-z]+)" data-pages="([^"]+)">/', $html, $templates, PREG_SET_ORDER);

        return collect($templates)->flatMap(fn (array $template): array => array_map(
            fn (array $page): array => [...$page, 'shape' => $template[1]],
            json_decode(html_entity_decode($template[2]), true, flags: JSON_THROW_ON_ERROR),
        ));
    }

    private function shapeOf(Collection $pages, string $path): ?string
    {
        return $pages->first(fn (array $page): bool => preg_match('#'.$page['pattern'].'#', $path) === 1)['shape'] ?? null;
    }

    public function test_every_menu_page_has_an_outline_of_its_own_shape(): void
    {
        $pages = $this->pagesFor($this->makeUser('store_owner'));

        foreach (['/dashboard' => 'dashboard', '/products' => 'list', '/sales' => 'list', '/unpaid-transactions' => 'list', '/cashiers' => 'list',
            '/reports' => 'report', '/categories' => 'split', '/receipt-generation' => 'split', '/receipt-generation/12' => 'split', '/assistant' => 'chat',
            '/assistant/chats/7' => 'chat', '/products/create' => 'form', '/products/3/edit' => 'form', '/cashiers/create' => 'form', '/cashiers/4' => 'cards'] as $path => $shape) {
            $this->assertSame($shape, $this->shapeOf($pages, $path), $path);
        }
    }

    public function test_a_file_never_gets_an_outline_because_the_page_stays(): void
    {
        $pages = $this->pagesFor($this->makeUser('store_owner'));

        foreach (['/reports/sales/export', '/reports/inventory/export', '/sales/12/receipt/download', '/unpaid-transactions/5/receipt.pdf',
            '/assistant/custom-report', '/assistant/sales-report.pdf', '/assistant/store-overview.pdf'] as $path) {
            $this->assertNull($this->shapeOf($pages, $path), $path);
        }
    }

    public function test_the_outline_uses_the_page_name_of_the_persons_own_role(): void
    {
        $this->assertSame('Sales Transaction', $this->pagesFor($this->makeUser('cashier'))->firstWhere('pattern', '^/sales/create$')['title']);
        $this->assertSame('New sale', $this->pagesFor($this->makeUser('store_owner'))->firstWhere('pattern', '^/sales/create$')['title']);
    }
}
