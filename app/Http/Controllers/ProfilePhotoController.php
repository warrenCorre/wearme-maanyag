<?php

namespace App\Http\Controllers;

use App\Services\ProfilePhotoService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Changes or removes the signed-in person's own profile photo.
 */
class ProfilePhotoController extends Controller
{
    public function update(Request $request, ProfilePhotoService $photos): RedirectResponse
    {
        $request->validate([
            'photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=100,min_height=100,max_width=4096,max_height=4096'],
        ], [
            'photo.max' => 'This photo is larger than 2 MB. Please choose a smaller one.',
            'photo.dimensions' => 'Please choose a photo between 100 and 4096 pixels on each side.',
        ]);

        $photos->replace($request->user(), $request->file('photo'));

        return redirect()->route('profile.show')->with('status', 'Looking good! Your photo was updated.');
    }

    public function destroy(Request $request, ProfilePhotoService $photos): RedirectResponse
    {
        $photos->remove($request->user());

        return redirect()->route('profile.show')->with('status', 'Your photo was removed.');
    }
}
