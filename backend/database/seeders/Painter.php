<?php

declare(strict_types=1);

namespace Database\Seeders;

use GdImage;
use Random\Randomizer;
use RuntimeException;

/**
 * Draws the pictures DatabaseSeeder fills the gallery with: landscapes, patterns
 * and a few made-up characters, each with the tags that say what is in it. The
 * same random numbers draw the same pictures. Colors are 0xRRGGBB, which is how GD
 * writes an opaque color on a true color image.
 */
final readonly class Painter
{
    /** The characters character() can draw, and the tag for what each one is. */
    public const array CHARACTERS = ['bolt (tin town)' => 'robot', 'wisp (tin town)' => 'ghost', 'dollop (jam isles)' => 'slime'];

    /** The sky by time of day: its top and bottom colors, the hills under it, and its tags. */
    private const array SKIES = [
        ['top' => 0x3F8FD9, 'bottom' => 0xCDE9F7, 'land' => 0x3E7D4A, 'tags' => ['blue sky']],
        ['top' => 0x5A2E6E, 'bottom' => 0xF7A35C, 'land' => 0x3C2A45, 'tags' => ['sunset']],
        ['top' => 0x0B1030, 'bottom' => 0x2E3F73, 'land' => 0x121B2C, 'tags' => ['starry sky']],
    ];

    /** Four colors each for the patterns, by the tag that names them. */
    private const array PALETTES = [
        'blue theme' => [0x12355B, 0x2A6F97, 0x7FB7D6, 0xE3F1F7],
        'green theme' => [0x1E4434, 0x3F7D58, 0x9CC5A1, 0xEEF6E4],
        'red theme' => [0x5C1A1B, 0xA63A3A, 0xE58F7B, 0xFBE9DD],
        'yellow theme' => [0x6B4E00, 0xC99A1E, 0xF2D06B, 0xFFF7DC],
    ];

    public function __construct(private Randomizer $random) {}

    /**
     * A landscape, under a sky of one of three times of day.
     *
     * @return array{GdImage, list<string>} The picture and its tags.
     */
    public function landscape(int $width, int $height): array
    {
        $sky = self::SKIES[$this->random->getInt(0, count(self::SKIES) - 1)];
        $tags = $sky['tags'];
        $image = $this->canvas($width, $height);
        $this->gradient($image, $sky['top'], $sky['bottom']);

        $x = $this->random->getInt(intdiv($width, 6), intdiv($width * 5, 6));
        $y = $this->random->getInt(intdiv($height, 8), intdiv($height * 2, 5));
        $size = $this->random->getInt(intdiv($height, 9), intdiv($height, 5));
        if ($tags === ['starry sky']) {
            for ($star = 0; $star < 140; $star++) {
                $dot = $this->random->getInt(1, 4);
                imagefilledellipse($image, $this->random->getInt(0, $width), $this->random->getInt(0, $height), $dot, $dot, 0xF4F1DE);
            }
            imagefilledellipse($image, $x, $y, $size, $size, 0xF1EBCB);
            if ($this->random->getInt(0, 1) === 1) {
                imagefilledellipse($image, $x + intdiv($size, 3), $y - intdiv($size, 8), $size, $size, 0x10183A);
                $tags[] = 'crescent moon';
            } else {
                $tags[] = 'full moon';
            }
        } else {
            imagefilledellipse($image, $x, $y, $size, $size, 0xFFE9A8);
            $tags[] = 'sun';
            if ($this->random->getInt(0, 2) > 0) {
                $this->clouds($image);
                $tags[] = 'clouds';
            }
        }

        if ($this->random->getInt(0, 2) > 0) {
            $this->ridge($image, 0.5, 0.2, self::mix($sky['land'], $sky['bottom'], 0.55));
            $tags[] = 'mountains';
        }
        $this->ridge($image, 0.68, 0.06, self::mix($sky['land'], $sky['bottom'], 0.25));

        switch ($this->random->getInt(0, 3)) {
            case 0:
                $this->sea($image, self::mix($sky['top'], 0x1D5E7A, 0.5));
                $tags[] = 'sea';
                break;
            case 1:
                $this->ridge($image, 0.82, 0.03, $sky['land']);
                $this->pines($image, self::mix($sky['land'], 0x000000, 0.35));
                $tags[] = 'pine tree';
                break;
            case 2:
                $this->ridge($image, 0.82, 0.03, $sky['land']);
                $this->houses($image);
                $tags[] = 'house';
                break;
            default:
                $this->ridge($image, 0.82, 0.03, $sky['land']);
                $this->flowers($image);
                $tags[] = 'flowers';
        }

        return [$image, $tags];
    }

    /**
     * Circles, stripes or tiles in the colors of one palette.
     *
     * @return array{GdImage, list<string>} The picture and its tags.
     */
    public function pattern(int $width, int $height): array
    {
        $theme = array_keys(self::PALETTES)[$this->random->getInt(0, count(self::PALETTES) - 1)];
        $colors = self::PALETTES[$theme];
        $image = $this->canvas($width, $height);
        imagefill($image, 0, 0, $colors[3]);

        switch ($this->random->getInt(0, 2)) {
            case 0:
                for ($circle = 0; $circle < 24; $circle++) {
                    $size = $this->random->getInt(intdiv($width, 14), intdiv($width, 3));
                    imagefilledellipse($image, $this->random->getInt(0, $width), $this->random->getInt(0, $height), $size, $size, $colors[$circle % 3]);
                }
                $shape = 'circles';
                break;
            case 1:
                $step = $this->random->getInt(intdiv($width, 18), intdiv($width, 8));
                $slant = $this->random->getInt(0, $height);
                for ($x = -$slant, $stripe = 0; $x < $width; $x += $step, $stripe++) {
                    imagefilledpolygon($image, [$x, $height, $x + $step, $height, $x + $step + $slant, 0, $x + $slant, 0], $colors[$stripe % 4]);
                }
                $shape = 'stripes';
                break;
            default:
                $step = $this->random->getInt(intdiv($width, 12), intdiv($width, 6));
                for ($y = 0; $y < $height; $y += $step) {
                    for ($x = 0; $x < $width; $x += $step) {
                        $color = $colors[$this->random->getInt(0, 3)];
                        if ($this->random->getInt(0, 1) === 1) {
                            imagefilledpolygon($image, [$x, $y, $x + $step, $y, $x, $y + $step], $color);
                        } else {
                            imagefilledrectangle($image, $x, $y, $x + $step, $y + $step, $color);
                        }
                    }
                }
                $shape = 'tiles';
        }

        return [$image, [$shape, $theme]];
    }

    /**
     * One of CHARACTERS, before a plain background or a landscape.
     *
     * @return array{GdImage, list<string>} The picture and its tags.
     */
    public function character(string $name, int $width, int $height): array
    {
        if ($this->random->getInt(0, 1) === 1) {
            [$image, $tags] = $this->landscape($width, $height);
        } else {
            $image = $this->canvas($width, $height);
            $this->gradient($image, 0xFBF3E4, [0xCFE3EA, 0xF3CFC1, 0xD9E4C0][$this->random->getInt(0, 2)]);
            $tags = ['simple background'];
        }

        $size = intdiv(min($width, $height) * $this->random->getInt(38, 52), 100);
        $x = intdiv($width, 2) + $this->random->getInt(-intdiv($width, 8), intdiv($width, 8));
        $this->figure($image, $name, $x, intdiv($height * 3, 5), $size);

        return [$image, [...$tags, $name]];
    }

    /**
     * Colored static.
     *
     * @return array{GdImage, list<string>} The picture and its tags.
     */
    public function noise(int $width, int $height): array
    {
        $image = $this->canvas($width, $height);
        for ($y = 0; $y < $height; $y += 12) {
            for ($x = 0; $x < $width; $x += 12) {
                imagefilledrectangle($image, $x, $y, $x + 11, $y + 11, $this->random->getInt(0, 0xFFFFFF));
            }
        }

        return [$image, ['static']];
    }

    /**
     * An animated GIF of a character bobbing up and down, as the file's bytes. GD
     * writes one frame to a file, so each frame's own GIF is taken apart and its
     * color table and pixels put behind the ones before it.
     */
    public function animation(string $name, int $size): string
    {
        $gif = 'GIF89a' . pack('vvCCC', $size, $size, 0x70, 0, 0)
            . "\x21\xFF\x0BNETSCAPE2.0\x03\x01\x00\x00\x00"; // repeats for ever
        for ($frame = 0; $frame < 8; $frame++) {
            $image = imagecreate(max(1, $size), max(1, $size));
            if ($image === false) {
                throw new RuntimeException('GD could not make a picture.');
            }
            imagecolorallocate($image, 0xF4, 0xE9, 0xD8);
            $painted = $this->canvas($size, $size);
            imagefill($painted, 0, 0, 0xF4E9D8);
            $this->figure($painted, $name, intdiv($size, 2), intdiv($size, 2) + (int) round(sin($frame / 4 * M_PI) * $size / 12), intdiv($size, 2));
            imagecopy($image, $painted, 0, 0, 0, 0, $size, $size);

            ob_start();
            imagegif($image);
            $still = (string) ob_get_clean();
            // A still GIF: 13 bytes of header, its color table, perhaps a Graphic Control
            // Extension (8 bytes), the image descriptor (10 bytes), the pixels, a trailer.
            $tableBits = ord($still[10]) & 0x07;
            $table = substr($still, 13, 3 * 2 ** ($tableBits + 1));
            $descriptor = 13 + strlen($table);
            $descriptor += $still[$descriptor] === "\x21" ? 8 : 0;

            $gif .= "\x21\xF9\x04\x04" . pack('v', 12) . "\x00\x00" // 0.12 s a frame
                . "\x2C" . pack('vvvvC', 0, 0, $size, $size, 0x80 | $tableBits)
                . $table . substr($still, $descriptor + 10, -1);
        }

        return $gif . ';';
    }

    /** A copy of $image fitted within $longestSide, never larger than it is. */
    public static function fitted(GdImage $image, int $longestSide): GdImage
    {
        $scale = min(1, $longestSide / max(imagesx($image), imagesy($image)));
        $copy = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), max(1, (int) round(imagesy($image) * $scale)), IMG_BICUBIC);

        return $copy === false ? throw new RuntimeException('GD could not resize a picture.') : $copy;
    }

    private function canvas(int $width, int $height): GdImage
    {
        $image = imagecreatetruecolor(max(1, $width), max(1, $height));
        if ($image === false) {
            throw new RuntimeException('GD could not make a picture.');
        }
        imageantialias($image, true);

        return $image;
    }

    /** From $top at the first row to $bottom at the last. */
    private function gradient(GdImage $image, int $top, int $bottom): void
    {
        $height = imagesy($image);
        for ($y = 0; $y < $height; $y++) {
            imagefilledrectangle($image, 0, $y, imagesx($image), $y, self::mix($top, $bottom, $y / $height));
        }
    }

    /** A line of hills across the picture around $level of its height, filled down to the bottom. */
    private function ridge(GdImage $image, float $level, float $rise, int $color): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $points = [0, $height];
        for ($step = 0; $step <= 12; $step++) {
            $points[] = intdiv($width * $step, 12);
            $points[] = (int) round($height * ($level + $this->random->getInt(-100, 100) / 100 * $rise));
        }
        imagefilledpolygon($image, [...$points, $width, $height], $color);
    }

    private function clouds(GdImage $image): void
    {
        for ($cloud = 0; $cloud < 4; $cloud++) {
            $x = $this->random->getInt(0, imagesx($image));
            $y = $this->random->getInt(0, intdiv(imagesy($image), 3));
            $size = $this->random->getInt(40, 90);
            foreach ([-1, 0, 1] as $puff) {
                imagefilledellipse($image, $x + $puff * $size, $y + abs($puff) * 10, $size * 2, $size, 0xFDF6EC);
            }
        }
    }

    private function sea(GdImage $image, int $color): void
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $shore = intdiv($height * 7, 10);
        imagefilledrectangle($image, 0, $shore, $width, $height, $color);
        for ($wave = 0; $wave < 60; $wave++) {
            $x = $this->random->getInt(0, $width);
            $y = $this->random->getInt($shore + 4, $height);
            imagefilledrectangle($image, $x, $y, $x + $this->random->getInt(20, 90), $y + 2, self::mix($color, 0xFFFFFF, 0.35));
        }
    }

    private function pines(GdImage $image, int $color): void
    {
        for ($tree = 0; $tree < 14; $tree++) {
            $x = $this->random->getInt(0, imagesx($image));
            $foot = $this->random->getInt(intdiv(imagesy($image) * 17, 20), imagesy($image));
            $tall = $this->random->getInt(90, 190);
            foreach ([0, 1, 2] as $tier) {
                $top = $foot - $tall + intdiv($tall * $tier, 4);
                $half = 18 + $tier * 10;
                imagefilledpolygon($image, [$x, $top, $x - $half, $top + intdiv($tall, 2), $x + $half, $top + intdiv($tall, 2)], $color);
            }
            imagefilledrectangle($image, $x - 4, $foot - 12, $x + 4, $foot, 0x4A3426);
        }
    }

    private function houses(GdImage $image): void
    {
        for ($house = 0; $house < 4; $house++) {
            $x = $this->random->getInt(0, imagesx($image) - 120);
            $y = $this->random->getInt(intdiv(imagesy($image) * 3, 4), imagesy($image) - 60);
            $wall = [0xE8D9C0, 0xD98E73, 0xA9BFC9][$this->random->getInt(0, 2)];
            imagefilledrectangle($image, $x, $y, $x + 110, $y + 70, $wall);
            imagefilledpolygon($image, [$x - 12, $y, $x + 55, $y - 50, $x + 122, $y], 0x6E3B34);
            imagefilledrectangle($image, $x + 45, $y + 28, $x + 65, $y + 70, 0x4A3426);
            imagefilledrectangle($image, $x + 12, $y + 18, $x + 34, $y + 38, 0xFFE08A);
        }
    }

    private function flowers(GdImage $image): void
    {
        for ($flower = 0; $flower < 70; $flower++) {
            $x = $this->random->getInt(0, imagesx($image));
            $y = $this->random->getInt(intdiv(imagesy($image) * 17, 20), imagesy($image));
            $petals = [0xF2A7B5, 0xF6D55C, 0xFFFFFF, 0xB79CED][$this->random->getInt(0, 3)];
            foreach ([[-5, 0], [5, 0], [0, -5], [0, 5]] as [$dx, $dy]) {
                imagefilledellipse($image, $x + $dx, $y + $dy, 8, 8, $petals);
            }
            imagefilledellipse($image, $x, $y, 6, 6, 0x8A5A00);
        }
    }

    /** One of CHARACTERS, $size across, centered on a point. */
    private function figure(GdImage $image, string $name, int $x, int $y, int $size): void
    {
        $half = intdiv($size, 2);
        $eye = intdiv($size, 8);
        switch (self::CHARACTERS[$name]) {
            case 'robot':
                imagefilledrectangle($image, $x - 3, $y - $half - $eye, $x + 3, $y - $half, 0x5B6770);
                imagefilledellipse($image, $x, $y - $half - $eye, $eye, $eye, 0xE4572E);
                imagefilledrectangle($image, $x - $half, $y - $half, $x + $half, $y + intdiv($half, 4), 0x8FA6B2);
                imagefilledrectangle($image, $x - intdiv($half, 2), $y + intdiv($half, 4), $x + intdiv($half, 2), $y + $half, 0x5B6770);
                imagefilledrectangle($image, $x - intdiv($half, 2), $y - intdiv($half, 8), $x + intdiv($half, 2), $y, 0x2B3136);
                break;
            case 'ghost':
                imagefilledellipse($image, $x, $y, $size, $size, 0xEDEFF7);
                imagefilledrectangle($image, $x - $half, $y, $x + $half, $y + $half, 0xEDEFF7);
                foreach ([-2, 0, 2] as $hem) {
                    imagefilledellipse($image, $x + intdiv($size * $hem, 6), $y + $half, intdiv($size, 3), intdiv($size, 4), 0xEDEFF7);
                }
                break;
            default:
                imagefilledellipse($image, $x, $y + intdiv($half, 3), $size, intdiv($size * 2, 3), 0x7BC67E);
                imagefilledellipse($image, $x - intdiv($half, 3), $y, intdiv($size, 5), intdiv($size, 8), 0xD3F0CF);
        }
        foreach ([-1, 1] as $side) {
            imagefilledellipse($image, $x + $side * intdiv($size, 5), $y - intdiv($half, 3), $eye, $eye, 0x22262B);
            imagefilledellipse($image, $x + $side * intdiv($size, 5) + intdiv($eye, 5), $y - intdiv($half, 3) - intdiv($eye, 5), intdiv($eye, 3), intdiv($eye, 3), 0xFFFFFF);
        }
    }

    /** $from moved $share of the way to $to. */
    private static function mix(int $from, int $to, float $share): int
    {
        $channel = static fn(int $shift): int => (int) round((($from >> $shift) & 0xFF) * (1 - $share) + (($to >> $shift) & 0xFF) * $share) << $shift;

        return $channel(16) | $channel(8) | $channel(0);
    }
}
