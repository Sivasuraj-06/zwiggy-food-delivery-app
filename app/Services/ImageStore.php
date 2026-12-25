<?php

namespace App\Services;

use App\Exceptions\ApiException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Stores uploaded pictures under public/uploads. Every upload is decoded and re-encoded (GD), which drops metadata and
 * anything that was not really an image, and is resized so a 12 MP phone photo never reaches customers. Files get
 * random names, so a user-supplied filename never touches the disk.
 */
class ImageStore
{
    public const RULES = ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:8192', 'dimensions:min_width=120,min_height=120,max_width=10000,max_height=10000'];

    /** Shapes the site shows pictures in (width divided by height). Uploads are cropped from the centre to fit. */
    public const RATIO_DISH = 4 / 3;     // dish cards
    public const RATIO_LOGO = 1.0;       // round / rounded-square badge
    public const RATIO_COVER = 3.0;      // restaurant header strip

    /**
     * @param  float|null  $ratio  width / height to crop to from the centre, or null to keep the original shape
     * @return string path relative to public/, e.g. uploads/dishes/ab12.jpg
     */
    public function store(UploadedFile $file, string $folder, int $maxSide, ?float $ratio = null): string
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $dir = public_path('uploads/'.$folder);
        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw ApiException::unprocessable('UPLOAD_FAILED', 'Could not save the picture. Try again.');
        }

        if (! function_exists('imagecreatefromstring')) {
            // Without GD we can only keep the already validated original.
            $ext = in_array($file->guessExtension(), ['jpg', 'jpeg', 'png', 'webp'], true) ? $file->guessExtension() : 'jpg';
            $name = Str::random(40).'.'.$ext;
            file_put_contents($dir.'/'.$name, $bytes);

            return 'uploads/'.$folder.'/'.$name;
        }

        $img = @imagecreatefromstring($bytes);
        if ($img === false) {
            throw ApiException::unprocessable('INVALID_IMAGE', 'That file is not a usable picture. Use a JPG, PNG or WebP.');
        }

        $img = $this->orient($img, $file);
        if ($ratio !== null) {
            $img = $this->cropToRatio($img, $ratio);
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, $maxSide / max($w, $h));
        if ($scale < 1) {
            $img = imagescale($img, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale)), IMG_BICUBIC);
        }

        $isPng = $file->getMimeType() === 'image/png';
        $name = Str::random(40).($isPng ? '.png' : '.jpg');
        $target = $dir.'/'.$name;

        if ($isPng) {                        // keep transparency for logos
            imagealphablending($img, false);
            imagesavealpha($img, true);
            $ok = imagepng($img, $target, 7);
        } else {
            $ok = imagejpeg($img, $target, 85);
        }
        imagedestroy($img);

        if (! $ok) {
            throw ApiException::unprocessable('UPLOAD_FAILED', 'Could not save the picture. Try again.');
        }

        return 'uploads/'.$folder.'/'.$name;
    }

    /** Only ever deletes files this class created. Seed images under public/images are never touched. */
    public function delete(?string $path): void
    {
        if (! $path || ! str_starts_with($path, 'uploads/') || str_contains($path, '..')) {
            return;
        }
        $full = public_path($path);
        if (is_file($full)) {
            @unlink($full);
        }
    }

    /** Centre-crops to the wanted shape, keeping transparency. */
    private function cropToRatio($img, float $ratio)
    {
        $w = imagesx($img);
        $h = imagesy($img);
        if ($w < 1 || $h < 1 || abs(($w / $h) - $ratio) < 0.01) {
            return $img;
        }

        if (($w / $h) > $ratio) {
            $cw = max(1, (int) round($h * $ratio));
            $ch = $h;
        } else {
            $cw = $w;
            $ch = max(1, (int) round($w / $ratio));
        }

        $out = imagecreatetruecolor($cw, $ch);
        imagealphablending($out, false);
        imagesavealpha($out, true);
        imagefill($out, 0, 0, imagecolorallocatealpha($out, 0, 0, 0, 127));
        imagecopy($out, $img, 0, 0, intdiv($w - $cw, 2), intdiv($h - $ch, 2), $cw, $ch);
        imagedestroy($img);

        return $out;
    }

    private function orient($img, UploadedFile $file)
    {
        if ($file->getMimeType() !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data($file->getRealPath());
        $angle = match ($exif['Orientation'] ?? 1) {
            3 => 180, 6 => -90, 8 => 90, default => 0,
        };

        return $angle ? (imagerotate($img, $angle, 0) ?: $img) : $img;
    }
}
