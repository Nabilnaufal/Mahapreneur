<?php

namespace App\Support;

use App\Models\StoredImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class Uploads
{
    private const EXTENSIONS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'image/gif' => 'gif',
    ];

    /**
     * Simpan satu gambar dan kembalikan path relatifnya.
     *
     * Isinya masuk ke tabel `stored_images`, bukan disk: filesystem container
     * di Railway hilang setiap redeploy, jadi foto pengguna dulu ikut hilang.
     */
    public static function image(UploadedFile $file, string $folder): string
    {
        [$data, $mime] = self::encode($file);
        $path = 'uploads/'.$folder.'/'.Str::ulid().'.'.(self::EXTENSIONS[$mime] ?? $file->extension());

        StoredImage::create([
            'path' => $path,
            'mime' => $mime,
            'size' => strlen($data),
            'data' => $data,
        ]);

        return $path;
    }

    /**
     * Perkecil foto kamera sebelum disimpan supaya database tidak bengkak.
     * Kalau GD tidak tersedia, pakai file aslinya.
     *
     * @return array{0: string, 1: string}
     */
    private static function encode(UploadedFile $file): array
    {
        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $bytes = (string) file_get_contents($file->getRealPath());

        if (! function_exists('imagecreatefromstring') || ! isset(self::EXTENSIONS[$mime]) || $mime === 'image/gif') {
            return [$bytes, $mime];
        }

        $image = @imagecreatefromstring($bytes);

        if ($image === false) {
            return [$bytes, $mime];
        }

        $widest = max(imagesx($image), imagesy($image));

        if ($widest > 1600) {
            $scale = 1600 / $widest;
            $resized = imagescale($image, (int) round(imagesx($image) * $scale), (int) round(imagesy($image) * $scale));

            if ($resized !== false) {
                imagedestroy($image);
                $image = $resized;
            }
        }

        ob_start();
        match ($mime) {
            'image/png' => imagepng($image, null, 8),
            'image/webp' => imagewebp($image, null, 85),
            default => imagejpeg($image, null, 85),
        };
        $encoded = (string) ob_get_clean();
        imagedestroy($image);

        // Jangan simpan hasil yang justru lebih besar dari aslinya.
        return strlen($encoded) > 0 && strlen($encoded) < strlen($bytes) ? [$encoded, $mime] : [$bytes, $mime];
    }
}
