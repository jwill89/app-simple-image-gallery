<?php

declare(strict_types=1);

use App\Services\Media\LocationData;
use Tests\Support\TestImages;

// Whether a photo's file holds a GPS position, wherever its kind of file keeps one.

/** What LocationData says of a file with this content. */
function locationIn(string $content): ?bool
{
    $path = (string) tempnam(sys_get_temp_dir(), 'gallery-location-');

    try {
        file_put_contents($path, $content);

        return new LocationData()->isIn($path);
    } finally {
        unlink($path);
    }
}

it('finds a GPS position in EXIF or XMP data, in each kind of file', function (Closure $content): void {
    expect(locationIn($content()))->toBeTrue();
})->with([
    'a JPEG\'s EXIF' => [static fn(): string => TestImages::jpeg("Exif\0\0" . TestImages::exif())],
    'a JPEG\'s EXIF, the other byte order' => [static fn(): string => TestImages::jpeg("Exif\0\0" . TestImages::exif(littleEndian: false))],
    'a JPEG\'s XMP' => [static fn(): string => TestImages::jpeg("http://ns.adobe.com/xap/1.0/\0" . TestImages::xmp())],
    'a JPEG with padding before a segment' => [static fn(): string => substr_replace(TestImages::jpeg("Exif\0\0" . TestImages::exif()), "\xFF\xFF", 2, 0)],
    'a PNG\'s EXIF' => [static fn(): string => TestImages::png('eXIf', TestImages::exif(littleEndian: false))],
    'a PNG\'s XMP' => [static fn(): string => TestImages::png('iTXt', "XML:com.adobe.xmp\0\0\0\0\0" . TestImages::xmp(asElement: true))],
    'a WebP\'s EXIF' => [static fn(): string => TestImages::webp('EXIF', TestImages::exif())],
    'a WebP\'s XMP' => [static fn(): string => TestImages::webp('XMP ', TestImages::xmp())],
    'a TIFF' => [static fn(): string => TestImages::exif()],
    'an AVIF' => [static fn(): string => pack('N', 24) . 'ftypavif' . str_repeat("\0", 12) . 'Exif' . TestImages::exif()],
]);

it('finds none in a photo without one, or whose camera had no fix', function (Closure $content): void {
    expect(locationIn($content()))->toBeFalse();
})->with([
    'no EXIF data' => [static fn(): string => TestImages::jpeg()],
    'EXIF data with no position' => [static fn(): string => TestImages::jpeg("Exif\0\0" . TestImages::exif(hasLatitude: false))],
    'an empty XMP position' => [static fn(): string => TestImages::jpeg("http://ns.adobe.com/xap/1.0/\0" . str_replace('51,28.66N', '', TestImages::xmp()))],
    'a PNG of other chunks' => [static fn(): string => TestImages::png('tEXt', "Comment\0nothing")],
    'a file cut short in its EXIF data' => [static fn(): string => substr(TestImages::jpeg("Exif\0\0" . TestImages::exif()), 0, 5030)],
    'an empty file' => [static fn(): string => ''],
    'not a picture' => [static fn(): string => 'just some text'],
]);

it('says when a file can\'t be read, rather than that it holds none', function (): void {
    expect(new LocationData()->isIn(sys_get_temp_dir() . '/gallery-no-such-photo.jpg'))->toBeNull()
        ->and(new LocationData()->isIn(sys_get_temp_dir()))->toBeNull();
});

it('passes over the picture, reading only what can hold a position', function (): void {
    // The bytes of a position inside the picture's own data are not one.
    $picture = TestImages::png('IDAT', TestImages::xmp() . TestImages::exif());

    expect(locationIn($picture))->toBeFalse();
});
