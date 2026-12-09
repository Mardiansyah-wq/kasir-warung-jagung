<?php

namespace App\Services;

use GdImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;

class MenuImageService
{
    public const DISK = 'local';

    public const FULL_MAX_WIDTH = 1200;

    public const THUMB_SIZE = 480;

    /**
     * Process an uploaded menu image into a private full image and thumbnail.
     *
     * @return array{image_path: string, thumb_path: string}
     */
    public function store(UploadedFile $file): array
    {
        if (! extension_loaded('gd') || ! function_exists('imagewebp')) {
            throw new RuntimeException('Gambar gagal diproses: ekstensi GD dengan dukungan WebP tidak aktif.');
        }

        $workDir = sys_get_temp_dir().'/menu-image-'.Str::uuid();
        File::ensureDirectoryExists($workDir);

        $input = $file->getRealPath();
        $fullOutput = $workDir.'/full.webp';
        $thumbOutput = $workDir.'/thumb.webp';

        $source = null;
        $oriented = null;
        $fullImage = null;
        $thumbImage = null;

        try {
            if (! is_string($input) || ! is_file($input)) {
                throw new RuntimeException('Gambar gagal diproses: file input tidak ditemukan.');
            }

            $source = $this->createImageFromFile($input);
            $oriented = $this->applyExifOrientation($source, $input);

            $fullImage = $this->resizeFit($oriented, self::FULL_MAX_WIDTH);
            $this->saveWebp($fullImage, $fullOutput, 80);

            $thumbImage = $this->resizeCropSquare($oriented, self::THUMB_SIZE);
            $this->saveWebp($thumbImage, $thumbOutput, 75);

            $base = 'menus/'.Str::uuid();
            $imagePath = $base.'.webp';
            $thumbPath = $base.'-thumb.webp';

            $disk = Storage::disk(self::DISK);

            try {
                $stored = $disk->put($imagePath, File::get($fullOutput))
                    && $disk->put($thumbPath, File::get($thumbOutput));
            } catch (\Throwable $exception) {
                $disk->delete([$imagePath, $thumbPath]);

                throw $exception;
            }

            if (! $stored) {
                $disk->delete([$imagePath, $thumbPath]);

                throw new RuntimeException('Gambar gagal disimpan.');
            }

            return [
                'image_path' => $imagePath,
                'thumb_path' => $thumbPath,
            ];
        } finally {
            foreach ([$thumbImage, $fullImage] as $img) {
                if ($img instanceof GdImage && $img !== $oriented && $img !== $source) {
                    imagedestroy($img);
                }
            }

            if ($oriented instanceof GdImage && $oriented !== $source) {
                imagedestroy($oriented);
            }

            if ($source instanceof GdImage) {
                imagedestroy($source);
            }

            File::deleteDirectory($workDir);
        }
    }

    public function delete(?string $imagePath, ?string $thumbPath): void
    {
        $paths = array_values(array_filter([$imagePath, $thumbPath]));

        if ($paths !== []) {
            Storage::disk(self::DISK)->delete($paths);
        }
    }

    private function createImageFromFile(string $input): GdImage
    {
        $info = @getimagesize($input);

        if (! is_array($info) || empty($info['mime'])) {
            throw new RuntimeException('Gambar gagal diproses: format gambar tidak dikenali.');
        }

        $image = match ($info['mime']) {
            'image/jpeg', 'image/jpg' => @imagecreatefromjpeg($input),
            'image/png' => @imagecreatefrompng($input),
            'image/webp' => @imagecreatefromwebp($input),
            'image/gif' => @imagecreatefromgif($input),
            default => throw new RuntimeException('Gambar gagal diproses: tipe MIME '.$info['mime'].' tidak didukung.'),
        };

        if (! ($image instanceof GdImage)) {
            throw new RuntimeException('Gambar gagal diproses: gagal membaca data gambar.');
        }

        return $image;
    }

    private function applyExifOrientation(GdImage $image, string $input): GdImage
    {
        if (! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($input);

        if (! is_array($exif) || ! isset($exif['Orientation'])) {
            return $image;
        }

        $orientation = (int) $exif['Orientation'];

        if (in_array($orientation, [2, 5, 7], true)) {
            @imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return match ($orientation) {
            3, 4 => imagerotate($image, 180, 0) ?: $image,
            5, 6 => imagerotate($image, -90, 0) ?: $image,
            7, 8 => imagerotate($image, 90, 0) ?: $image,
            default => $image,
        };
    }

    private function resizeFit(GdImage $source, int $maxSize): GdImage
    {
        $srcW = imagesx($source);
        $srcH = imagesy($source);

        if ($srcW <= 0 || $srcH <= 0) {
            throw new RuntimeException('Gambar gagal diproses: dimensi gambar tidak valid.');
        }

        $scale = min(1.0, $maxSize / $srcW, $maxSize / $srcH);
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        if (! ($dst instanceof GdImage)) {
            throw new RuntimeException('Gambar gagal diproses: gagal membuat kanvas gambar.');
        }

        $this->prepareAlphaCanvas($dst);
        imagecopyresampled($dst, $source, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        return $dst;
    }

    private function resizeCropSquare(GdImage $source, int $size): GdImage
    {
        $srcW = imagesx($source);
        $srcH = imagesy($source);

        if ($srcW <= 0 || $srcH <= 0) {
            throw new RuntimeException('Gambar gagal diproses: dimensi thumbnail tidak valid.');
        }

        $scale = max($size / $srcW, $size / $srcH);
        $scaledW = max($size, (int) ceil($srcW * $scale));
        $scaledH = max($size, (int) ceil($srcH * $scale));

        $temp = imagecreatetruecolor($scaledW, $scaledH);
        if (! ($temp instanceof GdImage)) {
            throw new RuntimeException('Gambar gagal diproses: gagal membuat kanvas sementara.');
        }

        $this->prepareAlphaCanvas($temp);
        imagecopyresampled($temp, $source, 0, 0, 0, 0, $scaledW, $scaledH, $srcW, $srcH);

        $cropX = max(0, (int) floor(($scaledW - $size) / 2));
        $cropY = max(0, (int) floor(($scaledH - $size) / 2));

        $thumb = imagecreatetruecolor($size, $size);
        if (! ($thumb instanceof GdImage)) {
            imagedestroy($temp);
            throw new RuntimeException('Gambar gagal diproses: gagal membuat kanvas thumbnail.');
        }

        $this->prepareAlphaCanvas($thumb);
        imagecopy($thumb, $temp, 0, 0, $cropX, $cropY, $size, $size);
        imagedestroy($temp);

        return $thumb;
    }

    private function prepareAlphaCanvas(GdImage $canvas): void
    {
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        $transparent = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
        if ($transparent !== false) {
            imagefilledrectangle($canvas, 0, 0, imagesx($canvas), imagesy($canvas), $transparent);
        }
    }

    private function saveWebp(GdImage $image, string $output, int $quality): void
    {
        if (! imagewebp($image, $output, $quality) || ! is_file($output)) {
            throw new RuntimeException('Gambar gagal diproses: gagal menyimpan output WebP.');
        }
    }
}
