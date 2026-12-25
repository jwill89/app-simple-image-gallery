<?php

declare(strict_types=1);

namespace Tests\Support;

/**
 * Images drawn with GD for tests that need pixels: a stand-in artwork, and the
 * ways a second copy of it can differ. A re-saved copy differs a little
 * everywhere; a variant differs a lot in one small area.
 */
final class TestImages
{
    /**
     * A thumbnail-sized picture with a gradient background and a few shapes, so
     * there are edges for compression to blur and regions to compare.
     */
    public static function artwork(): \GdImage
    {
        $width = 400;
        $height = 560;
        $image = imagecreatetruecolor($width, $height);

        for ($y = 0; $y < $height; $y++) {
            $shade = (int) (40 + 160 * $y / $height);
            imageline($image, 0, $y, $width - 1, $y, self::color($image, $shade, (int) ($shade * 0.8), 200 - intdiv($shade, 2)));
        }
        imagefilledellipse($image, 200, 180, 220, 240, self::color($image, 235, 200, 170));
        imagefilledellipse($image, 160, 160, 30, 20, self::color($image, 40, 60, 120));
        imagefilledellipse($image, 240, 160, 30, 20, self::color($image, 40, 60, 120));
        imagefilledrectangle($image, 90, 330, 310, 540, self::color($image, 120, 30, 50));
        imagesetthickness($image, 4);
        imageline($image, 170, 240, 230, 240, self::color($image, 150, 40, 40));

        return $image;
    }

    /** The image with one small square repainted, as in a variant with one detail changed. */
    public static function variant(\GdImage $image): \GdImage
    {
        $copy = self::copy($image);
        imagefilledrectangle($copy, 150, 150, 173, 173, self::color($copy, 250, 240, 20));

        return $copy;
    }

    /** The image scaled and re-encoded as JPEG, as in a re-saved copy. */
    public static function resaved(\GdImage $image, float $scale, int $quality): \GdImage
    {
        $scaled = imagescale($image, max(1, (int) round(imagesx($image) * $scale)), -1, IMG_BICUBIC);
        if ($scaled === false) {
            throw new \RuntimeException('Could not scale the image.');
        }

        ob_start();
        imagejpeg($scaled, null, $quality);
        $decoded = imagecreatefromstring((string) ob_get_clean());
        if (!$decoded instanceof \GdImage) {
            throw new \RuntimeException('Could not decode the re-saved JPEG.');
        }

        return $decoded;
    }

    /** The image with every channel shifted by $levels, as in a re-save with a different color profile. */
    public static function brightened(\GdImage $image, int $levels): \GdImage
    {
        $copy = self::copy($image);
        imagefilter($copy, IMG_FILTER_BRIGHTNESS, $levels);

        return $copy;
    }

    private static function copy(\GdImage $image): \GdImage
    {
        $copy = imagecreatetruecolor(400, 560);
        imagecopy($copy, $image, 0, 0, 0, 0, imagesx($image), imagesy($image));

        return $copy;
    }

    private static function color(\GdImage $image, int $red, int $green, int $blue): int
    {
        $channel = static fn(int $value): int => clamp($value, 0, 255);
        $color = imagecolorallocate($image, $channel($red), $channel($green), $channel($blue));
        if ($color === false) {
            throw new \RuntimeException('Could not allocate a color.');
        }

        return $color;
    }

    /**
     * EXIF data as a camera writes it: a GPS directory, holding a latitude
     * (51° 28' 40") or, where the camera had no fix, only which half of the
     * globe it would be on.
     */
    public static function exif(bool $hasLatitude = true, bool $littleEndian = true): string
    {
        [$short, $long, $order] = $littleEndian ? ['v', 'V', 'II'] : ['n', 'N', 'MM'];
        $entry = static fn(int $tag, int $type, int $count, string $value): string => pack("{$short}2{$long}", $tag, $type, $count) . $value;
        $latitude = $hasLatitude ? $entry(0x0002, 5, 3, pack($long, 56)) : '';

        return $order . pack("{$short}{$long}", 42, 8)
            // The first directory, at 8: one entry, the GPS directory's place.
            . pack($short, 1) . $entry(0x8825, 4, 1, pack($long, 26)) . pack($long, 0)
            // The GPS directory, at 26; the latitude itself follows it, at 56.
            . pack($short, $hasLatitude ? 2 : 1) . $entry(0x0001, 2, 2, "N\0\0\0") . $latitude . pack($long, 0)
            . ($hasLatitude ? pack("{$long}6", 51, 1, 28, 1, 40, 1) : '');
    }

    /** An XMP packet with a latitude, as an attribute or an element. */
    public static function xmp(bool $asElement = false): string
    {
        $latitude = $asElement ? '><exif:GPSLatitude>51,28.66N</exif:GPSLatitude></rdf:Description>' : ' exif:GPSLatitude="51,28.66N"/>';

        return '<x:xmpmeta xmlns:x="adobe:ns:meta/"><rdf:RDF xmlns:rdf="http://www.w3.org/1999/02/22-rdf-syntax-ns#">'
            . '<rdf:Description xmlns:exif="http://ns.adobe.com/exif/1.0/"' . $latitude . '</rdf:RDF></x:xmpmeta>';
    }

    /** A JPEG with $data in an APP1 segment, after one of another kind, or with no such segment. */
    public static function jpeg(string $data = ''): string
    {
        $segment = static fn(string $marker, string $content): string => "\xFF{$marker}" . pack('n', strlen($content) + 2) . $content;
        $picture = self::encoded(imagejpeg(...));

        return "\xFF\xD8" . $segment("\xE2", str_repeat('p', 5000)) . ($data === '' ? '' : $segment("\xE1", $data)) . substr($picture, 2);
    }

    /** A PNG with $data in a chunk of $type after its picture. */
    public static function png(string $type, string $data): string
    {
        $picture = self::encoded(imagepng(...));
        $end = strlen($picture) - 12;

        return substr($picture, 0, $end) . pack('N', strlen($data)) . $type . $data . pack('N', crc32($type . $data)) . substr($picture, $end);
    }

    /** A WebP with $data in a chunk of $type after its picture. */
    public static function webp(string $type, string $data): string
    {
        $chunks = substr(self::encoded(imagewebp(...)), 12) . $type . pack('V', strlen($data)) . $data . (strlen($data) % 2 === 1 ? "\0" : '');

        return 'RIFF' . pack('V', strlen($chunks) + 4) . 'WEBP' . $chunks;
    }

    /** @param callable(\GdImage): bool $write */
    private static function encoded(callable $write): string
    {
        ob_start();
        $write(self::artwork());

        return (string) ob_get_clean();
    }
}
