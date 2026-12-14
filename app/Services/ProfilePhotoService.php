<?php

namespace App\Services;

use App\Models\User;
use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Keeps one square profile photo per account.
 *
 * Every upload is drawn again as a new WebP image, so whatever else the original file carried
 * (a phone's location data, for example) is never stored.
 */
class ProfilePhotoService
{
    public const SIZE = 512;

    private const FOLDER = 'profiles';

    public function __construct(private StoreActivityRecorder $activities) {}

    public function replace(User $user, UploadedFile $photo): void
    {
        $path = self::FOLDER.'/'.Str::random(40).'.webp';
        Storage::disk('public')->put($path, $this->squareWebp((string) $photo->get()));

        $this->switchTo($user, $path, $user);
    }

    public function remove(User $user): void
    {
        if ($user->photoPath() !== null) {
            $this->switchTo($user, '', $user);
        }
    }

    /** Clear the photo of an account that is being deleted, which is recorded as its own event. */
    public function discard(User $user): void
    {
        if ($user->photoPath() !== null) {
            $this->switchTo($user, '', null);
        }
    }

    private function switchTo(User $user, string $path, ?User $actor): void
    {
        $oldPath = $user->photoPath();

        DB::transaction(function () use ($user, $path, $actor, $oldPath): void {
            $user->forceFill(['profile_image' => $path])->save();

            if ($actor !== null) {
                $this->activities->record('profile_updated', 'user', $user->id, $actor->id);
            }

            if ($oldPath !== null) {
                DB::afterCommit(fn () => Storage::disk('public')->delete($oldPath));
            }
        });
    }

    private function squareWebp(string $contents): string
    {
        $original = @imagecreatefromstring($contents);

        if (! $original instanceof GdImage) {
            throw new RuntimeException('The validated profile photo could not be read.');
        }

        $side = min(imagesx($original), imagesy($original));
        $square = imagecreatetruecolor(self::SIZE, self::SIZE);
        imagefill($square, 0, 0, (int) imagecolorallocate($square, 255, 255, 255));
        imagecopyresampled(
            $square, $original, 0, 0,
            intdiv(imagesx($original) - $side, 2), intdiv(imagesy($original) - $side, 2),
            self::SIZE, self::SIZE, $side, $side,
        );

        ob_start();
        imagewebp($square, null, 86);

        return (string) ob_get_clean();
    }
}
