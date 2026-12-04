<?php

/**
 * A QR code as a square grid of booleans (true: dark), without the quiet zone.
 */

declare(strict_types=1);

namespace QrRedirect\Qr;

final class Matrix
{
    public readonly int $size;

    /** @param array<int,array<int,bool>> $grid rows of columns: $grid[$y][$x] */
    public function __construct(public readonly array $grid, public readonly int $version)
    {
        $this->size = count($grid);
    }

    public function dark(int $x, int $y): bool
    {
        return $x >= 0 && $y >= 0 && $x < $this->size && $y < $this->size && !empty($this->grid[$y][$x]);
    }

    /** Whether the module belongs to one of the three 7×7 finder patterns in the corners. */
    public function in_finder(int $x, int $y): bool
    {
        $far = $this->size - 7;
        return ($x < 7 && $y < 7) || ($x >= $far && $y < 7) || ($x < 7 && $y >= $far);
    }

    /** @return list<array{0:int,1:int}> The finders' top-left corners. */
    public function finders(): array
    {
        return [[0, 0], [$this->size - 7, 0], [0, $this->size - 7]];
    }
}
