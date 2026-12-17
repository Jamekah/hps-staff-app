<?php

namespace App\Http\Controllers;

use App\Models\TestDefinition;
use App\Testing\TestGuidanceImage;
use Symfony\Component\HttpFoundation\Response;

/**
 * Serves a test's guidance image from the private disk to anyone who can use Testing (the route
 * carries can:use-testing): a 5-minute signed URL on S3, the bytes otherwise.
 */
class TestGuidanceImageController extends Controller
{
    public function __invoke(int $test): Response
    {
        $path = TestDefinition::query()->whereKey($test)->value('sample_image_path');
        $disk = TestGuidanceImage::disk();
        abort_if($path === null || ! $disk->exists($path), 404);

        if (config('filesystems.disks.'.config('filesystems.default').'.driver') === 's3') {
            return redirect()->away($disk->temporaryUrl($path, now()->addMinutes(5)));
        }

        return response($disk->get($path), 200, [
            'Content-Type' => $disk->mimeType($path) ?: 'application/octet-stream',
            'Cache-Control' => 'private, max-age=300',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
