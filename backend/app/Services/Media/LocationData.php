<?php

declare(strict_types=1);

namespace App\Services\Media;

use Generator;

/**
 * Whether a photo's file says where it was taken: a GPS position in its EXIF
 * data, or in its XMP packet, where photo editors write it too. The answer is
 * yes or no, never the position. A JPEG, PNG or WebP is read only where it can
 * hold one, not its picture, so a large library is quick; other kinds are few,
 * and read whole. The kind is told by the file's first bytes, since a collected
 * file's extension can be wrong.
 */
final class LocationData
{
    /** A TIFF header, which EXIF data begins with: its byte order, then the number 42. */
    private const string TIFF_HEADER = '/II\*\0|MM\0\*/';

    /** XMP's GPS latitude, as an attribute or an element, with something in it. */
    private const string XMP_LATITUDE = '/GPSLatitude\s*(?:=\s*["\'][^"\']|>\s*[^<\s])/';

    /** The EXIF tag that points at the GPS data, and the latitude's in there. */
    private const int GPS_TAG = 0x8825;

    private const int LATITUDE_TAG = 0x0002;

    /** Null when the file is missing or can't be read. */
    public function isIn(string $path): ?bool
    {
        $file = is_file($path) ? @fopen($path, 'rb') : false;
        if ($file === false) {
            return null;
        }

        try {
            // Unbuffered: a buffer would read the picture between the parts.
            stream_set_read_buffer($file, 0);
            foreach ($this->metadata($file) as $data) {
                if ($this->hasPosition($data)) {
                    return true;
                }
            }

            return false;
        } finally {
            fclose($file);
        }
    }

    /**
     * The parts of the file that can hold a position.
     *
     * @param resource $file
     * @return Generator<int, string>
     */
    private function metadata($file): Generator
    {
        $start = (string) fread($file, 12);

        return match (true) {
            str_starts_with($start, "\xFF\xD8") => $this->jpegSegments($file),
            str_starts_with($start, "\x89PNG") => $this->pngChunks($file),
            str_starts_with($start, 'RIFF') && str_ends_with($start, 'WEBP') => $this->webpChunks($file),
            default => $this->whole($file),
        };
    }

    /**
     * A JPEG's APP1 segments, which come before the picture. A segment is a
     * marker, its length (which counts itself) and its data.
     *
     * @param resource $file
     * @return Generator<int, string>
     */
    private function jpegSegments($file): Generator
    {
        fseek($file, 2);
        while (strlen($head = (string) fread($file, 4)) === 4 && $head[0] === "\xFF" && $head[1] !== "\xDA") {
            if ($head[1] === "\xFF") {
                // Padding: any number of these may stand before a marker.
                fseek($file, -3, SEEK_CUR);

                continue;
            }
            $length = max(0, $this->number(substr($head, 2), littleEndian: false) - 2);
            if ($head[1] === "\xE1") {
                yield (string) stream_get_contents($file, $length);
            } else {
                fseek($file, $length, SEEK_CUR);
            }
        }
    }

    /**
     * A PNG's EXIF and text chunks. A chunk is its length, type, data and a
     * four-byte checksum.
     *
     * @param resource $file
     * @return Generator<int, string>
     */
    private function pngChunks($file): Generator
    {
        fseek($file, 8);
        while (strlen($head = (string) fread($file, 8)) === 8) {
            $length = $this->number(substr($head, 0, 4), littleEndian: false);
            if (in_array(substr($head, 4), ['eXIf', 'iTXt'], true)) {
                yield (string) stream_get_contents($file, $length);
                $length = 0;
            }
            fseek($file, $length + 4, SEEK_CUR);
        }
    }

    /**
     * A WebP's EXIF and XMP chunks. A chunk is its type, length and data,
     * padded to an even length.
     *
     * @param resource $file
     * @return Generator<int, string>
     */
    private function webpChunks($file): Generator
    {
        while (strlen($head = (string) fread($file, 8)) === 8) {
            $length = $this->number(substr($head, 4), littleEndian: true);
            $padding = $length % 2;
            if (in_array(substr($head, 0, 4), ['EXIF', 'XMP '], true)) {
                yield (string) stream_get_contents($file, $length);
                $length = 0;
            }
            fseek($file, $length + $padding, SEEK_CUR);
        }
    }

    /**
     * @param resource $file
     * @return Generator<int, string>
     */
    private function whole($file): Generator
    {
        yield (string) stream_get_contents($file, offset: 0);
    }

    private function hasPosition(string $data): bool
    {
        if (preg_match(self::XMP_LATITUDE, $data) === 1) {
            return true;
        }

        preg_match_all(self::TIFF_HEADER, $data, $headers, PREG_OFFSET_CAPTURE);

        return array_any($headers[0], fn(array $header): bool => $this->hasExifLatitude($data, $header[1]));
    }

    /** Whether the EXIF data that starts at $start in $data gives a latitude. */
    private function hasExifLatitude(string $data, int $start): bool
    {
        $littleEndian = $data[$start] === 'I';
        $number = fn(int $at, int $bytes): int => $this->number(substr($data, $start + $at, $bytes), $littleEndian);

        // A directory is how many entries it has, then each: tag, type, count, and
        // its value or where that is.
        $entry = static function (int $directory, int $tag) use ($number): ?int {
            for ($i = 0, $entries = $number($directory, 2); $i < $entries; $i++) {
                $at = $directory + 2 + 12 * $i;
                if ($number($at, 2) === $tag) {
                    return $number($at + 8, 4);
                }
            }

            return null;
        };

        $gps = $entry($number(4, 4), self::GPS_TAG);

        // A camera with no fix still writes the GPS data, without a latitude.
        return $gps !== null && $entry($gps, self::LATITUDE_TAG) !== null;
    }

    /** Bytes as an unsigned number; past the end of the file there are none, which is 0. */
    private function number(string $bytes, bool $littleEndian): int
    {
        return (int) hexdec(bin2hex($littleEndian ? strrev($bytes) : $bytes));
    }
}
