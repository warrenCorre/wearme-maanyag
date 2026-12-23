<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteDefinition;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Every application route must declare who may use it. A new route that is not
 * listed here, or whose middleware no longer matches, fails this test.
 */
class RouteAuthorizationMatrixTest extends TestCase
{
    use RefreshDatabase;

    private const PUBLIC = 'public';

    private const SIGNED_IN = 'signed_in';

    private const OWNER = 'owner';

    private const CASHIER = 'cashier';

    private const BOTH = 'both';

    /** @var array<string, string> */
    private const EXPECTED = [
        'login' => self::PUBLIC,
        'login.authenticate' => self::PUBLIC,
        'password.request' => self::PUBLIC,
        'password.email' => self::PUBLIC,
        'password.reset' => self::PUBLIC,
        'password.update' => self::PUBLIC,
        'password.changed' => self::PUBLIC,
        'logout' => self::SIGNED_IN,
        'session.touch' => self::SIGNED_IN,
        'profile.show' => self::BOTH,
        'profile.edit' => self::BOTH,
        'profile.update' => self::BOTH,
        'profile.verification.show' => self::BOTH,
        'profile.verification.send' => self::BOTH,
        'profile.verification.confirm' => self::BOTH,
        'profile.verification.code' => self::BOTH,
        'profile.verification.cancel' => self::BOTH,
        'profile.photo.update' => self::BOTH,
        'profile.photo.destroy' => self::BOTH,
        'profile.settings.edit' => self::BOTH,
        'profile.settings.update' => self::BOTH,
        'profile.settings.test-email' => self::OWNER,
        'profile.settings.backup' => self::OWNER,
        'profile.sessions.destroy' => self::BOTH,
        'dashboard' => self::OWNER,
        'categories.index' => self::OWNER,
        'categories.store' => self::OWNER,
        'categories.update' => self::OWNER,
        'categories.status' => self::OWNER,
        'products.index' => self::OWNER,
        'products.archive.index' => self::OWNER,
        'products.create' => self::OWNER,
        'products.store' => self::OWNER,
        'products.edit' => self::OWNER,
        'products.update' => self::OWNER,
        'products.adjustments.create' => self::OWNER,
        'products.adjustments.store' => self::OWNER,
        'products.archive' => self::OWNER,
        'products.restore' => self::OWNER,
        'products.permanent' => self::OWNER,
        'reports.index' => self::OWNER,
        'reports.sales.export' => self::OWNER,
        'reports.inventory.export' => self::OWNER,
        'assistant.index' => self::OWNER,
        'assistant.ask' => self::OWNER,
        'assistant.chats.show' => self::OWNER,
        'assistant.chats.update' => self::OWNER,
        'assistant.chats.title' => self::OWNER,
        'assistant.chats.destroy' => self::OWNER,
        'assistant.chats.clear' => self::OWNER,
        'assistant.sales.pdf' => self::OWNER,
        'assistant.saved-reports.destroy' => self::OWNER,
        'assistant.saved-reports.store' => self::OWNER,
        'assistant.store.pdf' => self::OWNER,
        'assistant.report' => self::OWNER,
        'assistant.report.custom' => self::OWNER,
        'sales' => self::OWNER,
        'sales.create' => self::BOTH,
        'sales.refund' => self::OWNER,
        'sales.store' => self::BOTH,
        'receipts.index' => self::BOTH,
        'receipts.download' => self::BOTH,
        'unpaid.index' => self::BOTH,
        'unpaid.receipt' => self::OWNER,
        'unpaid.receipt.pdf' => self::OWNER,
        'unpaid.create' => self::BOTH,
        'unpaid.store' => self::BOTH,
        'unpaid.payment.update' => self::BOTH,
        'unpaid.transaction.update' => self::BOTH,
        'unpaid.cancel' => self::OWNER,
        'cashiers.index' => self::OWNER,
        'cashiers.create' => self::OWNER,
        'cashiers.store' => self::OWNER,
        'cashiers.show' => self::OWNER,
        'cashiers.edit' => self::OWNER,
        'cashiers.update' => self::OWNER,
        'cashiers.status' => self::OWNER,
        'cashiers.destroy' => self::OWNER,
    ];

    public function test_every_application_route_is_listed_with_its_access_level(): void
    {
        $names = collect($this->applicationRoutes())->map(fn (RouteDefinition $route): string => (string) $route->getName())->sort()->values()->all();
        $expected = collect(array_keys(self::EXPECTED))->sort()->values()->all();

        $this->assertSame($expected, $names, 'Add the new route to RouteAuthorizationMatrixTest::EXPECTED with its access level.');
    }

    public function test_route_middleware_matches_the_expected_access_level(): void
    {
        foreach ($this->applicationRoutes() as $route) {
            $name = (string) $route->getName();
            $middleware = $route->gatherMiddleware();
            $roles = collect($middleware)->first(fn (mixed $item): bool => is_string($item) && str_starts_with($item, 'role:'));

            match (self::EXPECTED[$name]) {
                self::PUBLIC => $this->assertNotContains('auth', $middleware, "{$name} should be public."),
                self::SIGNED_IN => $this->assertContains('auth', $middleware, "{$name} needs auth."),
                self::OWNER => $this->assertSame('role:store_owner', $roles, "{$name} should be Owner-only."),
                self::CASHIER => $this->assertSame('role:cashier', $roles, "{$name} should be Cashier-only."),
                self::BOTH => $this->assertSame('role:store_owner,cashier', $roles, "{$name} should allow Owner and Cashier."),
            };

            if (in_array(self::EXPECTED[$name], [self::OWNER, self::CASHIER, self::BOTH], true)) {
                $this->assertContains('auth', $middleware, "{$name} needs auth before the role check.");
            }
        }
    }

    public function test_parameterless_pages_answer_each_role_as_expected(): void
    {
        $owner = $this->createUser('store_owner', 'owner@example.test');
        $cashier = $this->createUser('cashier', 'cashier@example.test');

        foreach ($this->applicationRoutes() as $route) {
            $name = (string) $route->getName();
            $access = self::EXPECTED[$name];

            if (! in_array('GET', $route->methods(), true) || $route->parameterNames() !== [] || in_array($access, [self::PUBLIC, self::SIGNED_IN], true)) {
                continue;
            }

            if (in_array($route->getName(), ['assistant.report', 'assistant.report.custom'], true) || str_contains($route->uri(), '.pdf')) {
                continue;
            }

            $this->app['auth']->forgetGuards();
            $this->get(route($name))->assertRedirect(route('login'));

            $ownerStatus = $this->actingAs($owner)->get(route($name))->status();
            $cashierStatus = $this->actingAs($cashier)->get(route($name))->status();

            $this->assertSame(in_array($access, [self::OWNER, self::BOTH], true), $ownerStatus !== 403, "Owner access to {$name}");
            $this->assertSame(in_array($access, [self::CASHIER, self::BOTH], true), $cashierStatus !== 403, "Cashier access to {$name}");
        }
    }

    /**
     * @return list<RouteDefinition>
     */
    private function applicationRoutes(): array
    {
        return collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteDefinition $route): bool => $route->getName() !== null
                && str_starts_with((string) $route->getActionName(), 'App\\'))
            ->values()
            ->all();
    }

    private function createUser(string $role, string $email): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $email,
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => '', 'status' => 'active',
        ]);
    }
}
