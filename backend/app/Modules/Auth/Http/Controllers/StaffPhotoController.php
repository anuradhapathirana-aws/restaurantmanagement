<?php

namespace App\Modules\Auth\Http\Controllers;

use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A staff photo from the private disk, through a signed link only (StaffDirectory::photoUrl).
 * Photos are personal data: they are never on the public disk.
 */
final class StaffPhotoController
{
    public function __invoke(User $user): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_if($user->photo_path === null || ! $disk->exists($user->photo_path), 404);

        return $disk->response($user->photo_path, null, ['Cache-Control' => 'private, max-age=86400', 'X-Content-Type-Options' => 'nosniff']);
    }
}
