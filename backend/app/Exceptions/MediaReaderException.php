<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

/**
 * The media reader couldn't be asked, or gave no answer that can be used. It
 * says nothing about the file, which may read well another time.
 */
final class MediaReaderException extends RuntimeException {}
