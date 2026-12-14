<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProfilePhotoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
    }

    public function test_edit_saves_the_photo_with_contact_details_only_after_validation(): void
    {
        foreach (['store_owner', 'cashier'] as $role) {
            $user = $this->createUser($role);
            $data = ['name' => $user->name, 'email' => $user->email];
            $this->actingAs($user)->get(route('profile.edit'))->assertOk()->assertSee('Change photo');
            $this->patch(route('profile.update'), $data + ['phone' => 'x', 'photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
                ->assertSessionHasErrors('phone');
            $this->assertNull($user->refresh()->photoPath());
            $this->patch(route('profile.update'), $data + ['phone' => '09170000123', 'photo' => UploadedFile::fake()->image('me.jpg', 300, 300)])
                ->assertSessionHasNoErrors();
            $this->assertSame('09170000123', $user->refresh()->phone);
            Storage::disk('public')->assertExists($user->photoPath());
            $this->patch(route('profile.update'), $data + ['remove_photo' => '1'])->assertSessionHasNoErrors();
            $this->assertNull($user->refresh()->photoPath());
        }
        $this->assertDatabaseCount('tbl_store_activity_events', 4);
    }

    public function test_both_roles_can_set_a_photo_that_is_stored_as_a_fresh_square_webp(): void
    {
        foreach (['store_owner', 'cashier'] as $role) {
            $user = $this->createUser($role);

            $this->actingAs($user)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 900, 600)])
                ->assertRedirect(route('profile.show'))->assertSessionHasNoErrors();

            $path = $user->fresh()->photoPath();
            $this->assertStringStartsWith('profiles/', $path);
            $size = getimagesizefromstring(Storage::disk('public')->get($path));
            $this->assertSame([512, 512, 'image/webp'], [$size[0], $size[1], $size['mime']]);
            $this->get(route('profile.show'))->assertOk()->assertSee('storage/'.$path, false);
            $this->get(route('profile.settings.edit'))->assertSee('storage/'.$path, false);
        }
    }

    public function test_a_new_photo_replaces_the_old_file_and_removing_it_brings_back_the_initial(): void
    {
        $user = $this->createUser('cashier');
        $upload = fn () => $this->actingAs($user)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.png', 300, 300)]);

        $upload();
        $first = $user->fresh()->photoPath();
        $upload();
        $second = $user->fresh()->photoPath();
        Storage::disk('public')->assertMissing($first);
        Storage::disk('public')->assertExists($second);

        $this->delete(route('profile.photo.destroy'))->assertRedirect(route('profile.show'));
        Storage::disk('public')->assertMissing($second);
        $this->assertNull($user->fresh()->photoUrl());
        $this->assertDatabaseCount('tbl_store_activity_events', 3);
    }

    public function test_files_that_are_not_suitable_photos_are_refused(): void
    {
        $user = $this->createUser('cashier');
        $wrong = [
            UploadedFile::fake()->create('script.php', 4, 'application/x-php'),
            UploadedFile::fake()->createWithContent('fake.jpg', '<?php echo 1;'),
            UploadedFile::fake()->image('tiny.jpg', 40, 40),
            UploadedFile::fake()->image('heavy.jpg', 300, 300)->size(3000),
        ];

        foreach ($wrong as $file) {
            $this->actingAs($user)->from(route('profile.show'))->post(route('profile.photo.update'), ['photo' => $file])
                ->assertSessionHasErrors('photo');
        }

        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertNull($user->fresh()->photoPath());
    }

    public function test_deleting_a_cashier_deletes_their_photo(): void
    {
        $owner = $this->createUser('store_owner');
        $cashier = $this->createUser('cashier');
        $this->actingAs($cashier)->post(route('profile.photo.update'), ['photo' => UploadedFile::fake()->image('me.jpg', 300, 300)]);
        $path = $cashier->fresh()->photoPath();
        $this->actingAs($owner)->get(route('cashiers.index'))->assertSee('storage/'.$path, false);
        $cashier->fresh()->update(['status' => 'inactive']);

        $this->delete(route('cashiers.destroy', $cashier))->assertRedirect(route('cashiers.index'));

        Storage::disk('public')->assertMissing($path);
    }

    private function createUser(string $role): User
    {
        return User::query()->create([
            'name' => 'Synthetic '.$role, 'email' => $role.'@example.test',
            'password' => 'synthetic-password-123', 'phone' => '0000000000',
            'address' => 'Synthetic address', 'role' => $role,
            'profile_image' => 'default-profile.png', 'status' => 'active',
        ]);
    }
}
