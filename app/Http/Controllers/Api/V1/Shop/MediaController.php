<?php

namespace App\Http\Controllers\Api\V1\Shop;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

class MediaController extends Controller
{
    public function show(string $path): BinaryFileResponse
    {
        $clean = ltrim($path, '/');

        if (
            $clean === ''
            || str_contains($clean, '..')
            || ! preg_match('#^(products|categories|brands)/[A-Za-z0-9/_\-.]+$#', $clean)
        ) {
            abort(Response::HTTP_NOT_FOUND);
        }

        $disk = Storage::disk('public');
        if (! $disk->exists($clean)) {
            abort(Response::HTTP_NOT_FOUND);
        }

        return response()->file($disk->path($clean), [
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }
}
