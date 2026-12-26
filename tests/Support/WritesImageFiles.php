<?php

namespace Tests\Support;

use App\Models\Image;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\ImageManager;

/**
 * Writes real encrypted image files for a model, the same way the app stores them, on the real local disk.
 * (Reads and writes both go through Storage::disk('local') since M11, so Storage::fake() would also work now.)
 */
trait WritesImageFiles
{
    /** @var array<int, Image> every image this test wrote files for; the files are removed when the test ends */
    private array $imagesWithFiles = [];

    /** Called by Laravel after each test that uses this trait (tearDown + trait name). */
    protected function tearDownWritesImageFiles(): void
    {
        foreach ($this->imagesWithFiles as $image) {
            $this->deleteImageFiles($image);
        }
        $this->imagesWithFiles = [];
    }

    protected function writeImageFiles(Image $image): void
    {
        $this->imagesWithFiles[] = $image;

        $webpBytes = (string) ImageManager::gd()->create(8, 8)->fill('f00')->toWebp();
        $disk = Storage::disk('local');

        foreach ([$image->getImagePath(), $image->getThumbnailPath(), $image->getOriginalImagePath()] as $path) {
            $disk->put($path, Crypt::encryptString($webpBytes));
        }
    }

    protected function deleteImageFiles(Image $image): void
    {
        $disk = Storage::disk('local');
        foreach ([$image->getImagePath(), $image->getThumbnailPath(), $image->getOriginalImagePath()] as $path) {
            $disk->delete($path);
        }
    }
}
