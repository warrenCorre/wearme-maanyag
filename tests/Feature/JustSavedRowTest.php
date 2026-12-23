<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class JustSavedRowTest extends TestCase
{
    use RefreshDatabase;

    private function makeOwner(): User
    {
        return User::query()->create([
            'name' => 'Synthetic Owner',
            'email' => 'owner@example.test',
            'password' => 'synthetic-password',
            'phone' => '09123456789',
            'address' => 'Synthetic address',
            'role' => 'store_owner',
            'profile_image' => 'default-profile.png',
            'status' => 'active',
        ]);
    }

    public function test_only_the_row_that_was_just_saved_is_marked_and_only_once(): void
    {
        $owner = $this->makeOwner();
        Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);

        $page = $this->actingAs($owner)->followingRedirects()
            ->post('/categories', ['category_name' => 'Dresses'])
            ->assertOk();

        // Once in the desktop table and once in the phone list.
        $this->assertSame(2, substr_count($page->getContent(), 'data-just-saved'));
        $this->assertMatchesRegularExpression('/data-just-saved[^>]*>(?:(?!<\/tr>).)*Dresses/s', $page->getContent());

        $this->get('/categories')->assertOk()->assertDontSee('data-just-saved', false);
    }

    public function test_opening_a_list_without_saving_marks_nothing(): void
    {
        Category::query()->create(['category_name' => 'Tops', 'status' => 'active']);

        $this->actingAs($this->makeOwner())->get('/categories')
            ->assertOk()
            ->assertSee('data-list-row', false)
            ->assertDontSee('data-just-saved', false);
    }
}
