<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Keeps uploaded pictures small: attendance photos, leave and permit attachments, signatures.
 * The longest side is brought down to MAX_SIDE and the picture is saved again as a JPEG, or as a
 * PNG when it has to stay transparent. PDFs and anything GD cannot read are stored untouched.
 */
class ImageCompressor
{
    public const MAX_SIDE = 1600;

    public const QUALITY = 75;

    /** Biggest picture (in pixels) worth decoding, so a tiny file cannot ask for gigabytes of memory. */
    private const MAX_PIXELS = 40_000_000;

    /** Highest memory limit, in bytes, the compressor may ask for. */
    private const MAX_MEMORY = 512 * 1024 * 1024;

    /** Store the upload in the directory and return its path. */
    public function store(UploadedFile $file, string $directory, string $disk = 'local', bool $keepTransparency = false, int $maxSide = self::MAX_SIDE): string
    {
        $compressed = $this->compress((string) file_get_contents($file->getRealPath()), $keepTransparency, $maxSide);
        if ($compressed === null) {
            return $file->store($directory, $disk);
        }
        [$bytes, $extension] = $compressed;
        $path = trim($directory, '/').'/'.Str::random(40).'.'.$extension;
        Storage::disk($disk)->put($path, $bytes);

        return $path;
    }

    /**
     * Store raw picture bytes at the path, given without an extension. Returns the path with its extension.
     */
    public function put(string $bytes, string $pathWithoutExtension, string $fallbackExtension, string $disk = 'local', bool $keepTransparency = false): string
    {
        [$bytes, $extension] = $this->compress($bytes, $keepTransparency) ?? [$bytes, $fallbackExtension];
        Storage::disk($disk)->put($pathWithoutExtension.'.'.$extension, $bytes);

        return $pathWithoutExtension.'.'.$extension;
    }

    /**
     * The smaller picture and its extension, or null when the bytes are not a picture GD can read.
     *
     * @return array{0: string, 1: string}|null
     */
    public function compress(string $bytes, bool $keepTransparency = false, int $maxSide = self::MAX_SIDE): ?array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF, IMAGETYPE_BMP], true) || $info[0] * $info[1] > self::MAX_PIXELS) {
            return null;
        }
        $this->makeRoomFor($info[0] * $info[1]);
        $image = @imagecreatefromstring($bytes);
        if (! $image instanceof GdImage) {
            return null;
        }

        $orientation = $info[2] === IMAGETYPE_JPEG ? $this->orientation($bytes) : 1;
        $image = $this->rotate($image, $orientation);
        [$width, $height] = [imagesx($image), imagesy($image)];
        $scale = min(1, $maxSide / max($width, $height));
        $resized = $scale < 1;
        $transparent = $keepTransparency && in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true);

        $target = imagecreatetruecolor(max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)));
        if ($transparent) {
            imagealphablending($target, false);
            imagesavealpha($target, true);
            imagefill($target, 0, 0, imagecolorallocatealpha($target, 255, 255, 255, 127));
        } else {
            imagefill($target, 0, 0, imagecolorallocate($target, 255, 255, 255));
        }
        imagecopyresampled($target, $image, 0, 0, 0, 0, imagesx($target), imagesy($target), $width, $height);
        unset($image);

        ob_start();
        if ($transparent) {
            imagepng($target, null, 9);
        } else {
            imageinterlace($target, true);
            imagejpeg($target, null, self::QUALITY);
        }
        $output = (string) ob_get_clean();
        $extension = $transparent ? 'png' : 'jpg';

        $sameKind = $info[2] === ($transparent ? IMAGETYPE_PNG : IMAGETYPE_JPEG);
        if (! $resized && $orientation === 1 && $sameKind && strlen($output) >= strlen($bytes)) {
            return [$bytes, $extension];
        }

        return [$output, $extension];
    }

    /**
     * A decoded picture takes about 5 bytes a pixel, twice when it has to be turned upright. A phone photo
     * of 12 megapixels needs more than the usual 128 MB limit, so the limit is raised for this request only.
     */
    private function makeRoomFor(int $pixels): void
    {
        $limit = (string) ini_get('memory_limit');
        if ($limit === '-1') {
            return;
        }
        $bytes = (int) $limit * match (strtolower(substr($limit, -1))) {
            'g' => 1024 ** 3, 'm' => 1024 ** 2, 'k' => 1024, default => 1
        };
        $needed = memory_get_usage() + $pixels * 10 + 32 * 1024 ** 2;
        if ($needed > $bytes) {
            ini_set('memory_limit', (string) min($needed, self::MAX_MEMORY));
        }
    }

    /** Turn the picture upright, as phone cameras record the rotation instead of rotating the pixels. */
    private function rotate(GdImage $image, int $orientation): GdImage
    {
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }
        $angle = match ($orientation) {
            3, 4 => 180, 5, 6 => 270, 7, 8 => 90, default => 0,
        };

        return $angle ? (imagerotate($image, $angle, 0) ?: $image) : $image;
    }

    /** EXIF orientation (1 to 8) of a JPEG, read without the exif extension. */
    private function orientation(string $bytes): int
    {
        $length = strlen($bytes);
        for ($offset = 2; $offset + 4 <= $length;) {
            if ($bytes[$offset] !== "\xFF") {
                return 1;
            }
            $marker = ord($bytes[$offset + 1]);
            $size = unpack('n', substr($bytes, $offset + 2, 2))[1];
            if ($marker === 0xE1 && substr($bytes, $offset + 4, 6) === "Exif\0\0") {
                return $this->orientationFromTiff(substr($bytes, $offset + 10, $size - 8));
            }
            if ($marker === 0xDA || $size < 2) {
                return 1;
            }
            $offset += 2 + $size;
        }

        return 1;
    }

    private function orientationFromTiff(string $tiff): int
    {
        if (strlen($tiff) < 8) {
            return 1;
        }
        $little = substr($tiff, 0, 2) === 'II';
        $short = fn (int $at) => strlen($tiff) >= $at + 2 ? unpack($little ? 'v' : 'n', substr($tiff, $at, 2))[1] : 0;
        $long = fn (int $at) => strlen($tiff) >= $at + 4 ? unpack($little ? 'V' : 'N', substr($tiff, $at, 4))[1] : 0;
        $ifd = $long(4);
        $entries = $short($ifd);
        for ($index = 0; $index < $entries; $index++) {
            $entry = $ifd + 2 + $index * 12;
            if ($short($entry) === 0x0112) {
                $value = $short($entry + 8);

                return $value >= 1 && $value <= 8 ? $value : 1;
            }
        }

        return 1;
    }
}
