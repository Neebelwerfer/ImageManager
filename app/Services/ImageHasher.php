<?php

namespace App\Services;

use App\Support\UploadLimits;
use InvalidArgumentException;

/**
 * The visual hash behind the Confidence duplicate check: shrink the picture to a 16x16 grid, turn each cell
 * grey, and write 1 where the cell is brighter than the (rounded down) average, else 0. 256 characters.
 * Deliberately not the hash the old upload pipeline made (removed in M3): that one also blended in the original's top-left corner,
 * which scored worse in the 2026-12-20 experiment (decisions.md). Made by PHP from the thumbnail so every
 * stored hash comes from the same program.
 */
class ImageHasher
{
    public function visualHash(string $imageBytes): string
    {
        $source = @imagecreatefromstring($imageBytes);
        if ($source === false) {
            throw new InvalidArgumentException('Not a readable image');
        }

        $cellsPerSide = UploadLimits::HASH_GRID_SIDE_CELLS;
        $grid = imagecreatetruecolor($cellsPerSide, $cellsPerSide);
        imagecopyresampled($grid, $source, 0, 0, 0, 0, $cellsPerSide, $cellsPerSide, imagesx($source), imagesy($source));

        $greys = [];
        for ($y = 0; $y < $cellsPerSide; $y++) {
            for ($x = 0; $x < $cellsPerSide; $x++) {
                $colour = imagecolorat($grid, $x, $y);
                $greys[] = (int) round(0.299 * (($colour >> 16) & 255) + 0.587 * (($colour >> 8) & 255) + 0.114 * ($colour & 255));
            }
        }

        $average = intdiv(array_sum($greys), count($greys));
        return implode('', array_map(fn (int $grey) => $grey > $average ? '1' : '0', $greys));
    }

    /** Share of equal positions, 0 to 100. Hashes of different length (or empty) never match. */
    public function similarityPercent(string $hashA, string $hashB): float
    {
        $length = strlen($hashA);
        if ($length === 0 || $length !== strlen($hashB)) {
            return 0.0;
        }

        $equalPositions = 0;
        for ($i = 0; $i < $length; $i++) {
            if ($hashA[$i] === $hashB[$i]) {
                $equalPositions++;
            }
        }
        return $equalPositions / $length * 100;
    }
}
