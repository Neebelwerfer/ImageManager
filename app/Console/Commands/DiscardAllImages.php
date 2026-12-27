<?php

namespace App\Console\Commands;

use App\Models\Image;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * M14, one-off: the library starts fresh after per-file encryption was dropped. The old encrypted files cannot be read
 * any more, so every image row and every stored picture file is removed. Users, folders, categories and tags stay.
 * Deleted again once both machines have run it (plan task T14.8).
 */
class DiscardAllImages extends Command
{
    protected $signature = 'images:discard-all {--force : do not ask for the typed confirmation}';

    protected $description = 'Remove every image (rows and files) so the library starts fresh. Needs maintenance mode.';

    /** The folders on the local disk that hold picture files; `temp` and `thumbnails` are what older versions left behind. */
    private const FILE_FOLDERS = ['images', 'originalImages', 'temp', 'thumbnails'];

    private const CONFIRMATION_WORD = 'DISCARD';

    public function handle(): int
    {
        if (! $this->laravel->isDownForMaintenance()) {
            $this->error('The app is up. Run "php artisan down" first, so nobody uploads or deletes while this runs.');

            return self::FAILURE;
        }

        $disk = Storage::disk('local');
        $rowCount = Image::withTrashed()->count();
        $trashedCount = Image::onlyTrashed()->count();
        $files = [];
        foreach (self::FILE_FOLDERS as $folder) {
            array_push($files, ...$disk->allFiles($folder));
        }
        $megabytes = array_sum(array_map(fn (string $path) => $disk->size($path), $files)) / 1024 / 1024;

        $this->line("Images in the database: $rowCount (of which in Recently deleted: $trashedCount)");
        $this->line('Stored files: ' . count($files) . ' (' . number_format($megabytes, 1) . ' MB)');
        if ($rowCount === 0 && $files === []) {
            $this->info('Nothing to discard.');

            return self::SUCCESS;
        }
        $this->line('Users, folders, categories and tags are kept.');

        if (! $this->option('force') && $this->ask('Type ' . self::CONFIRMATION_WORD . ' to remove all of this for good') !== self::CONFIRMATION_WORD) {
            $this->warn('Cancelled. Nothing was removed.');

            return self::FAILURE;
        }

        // The rows first (links and ratings go with them), then the files: a row without a file shows a missing picture,
        // a file without a row is only wasted space, so this order never leaves an image that looks real but is not.
        DB::transaction(fn () => Image::withTrashed()->forceDelete());
        foreach (self::FILE_FOLDERS as $folder) {
            $disk->deleteDirectory($folder);
        }

        $this->info("Removed $rowCount images and " . count($files) . ' files.');

        return self::SUCCESS;
    }
}
