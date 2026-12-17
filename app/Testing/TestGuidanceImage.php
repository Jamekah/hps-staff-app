<?php

namespace App\Testing;

use App\Models\TestDefinition;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * A test's guidance sample image (generic instructional material, never an athlete photo).
 *
 * The Hub kept these in a public bucket. HPS has only the private default disk (Cloud's private
 * bucket), so the image is stored there like a shared file and served through
 * TestGuidanceImageController: a short-lived signed URL on S3, streamed locally. Only the path
 * is stored on the test.
 */
class TestGuidanceImage
{
    public const DIRECTORY = 'testing-guidance';

    public static function disk(): Filesystem
    {
        return Storage::disk();
    }

    public static function replace(TestDefinition $test, UploadedFile $file): void
    {
        $previous = $test->sample_image_path;
        $path = $file->store(self::DIRECTORY.'/'.$test->id, ['disk' => config('filesystems.default')]);

        $test->forceFill(['sample_image_path' => $path ?: null])->save();

        if ($previous !== null && $previous !== $path) {
            self::disk()->delete($previous);
        }
    }

    public static function remove(TestDefinition $test): void
    {
        if ($test->sample_image_path === null) {
            return;
        }

        self::disk()->delete($test->sample_image_path);
        $test->forceFill(['sample_image_path' => null])->save();
    }

    /**
     * Where the browser loads the image from (testers and admins only), or null if there is none.
     */
    public static function url(TestDefinition $test): ?string
    {
        return $test->sample_image_path === null ? null : route('testing.tests.image', ['test' => $test->id, 'v' => substr(md5($test->sample_image_path), 0, 8)]);
    }
}
