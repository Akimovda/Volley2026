<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Картинка рассылки: загрузка файла → уменьшение до MAX_SIDE по длинной стороне, JPEG, публичный диск.
 * Файл кладётся в storage/app/public/broadcasts/{Y}/{m}/{random}.jpg; публичный URL — /storage/... (его забирают Telegram и MAX по ссылке).
 */
class BroadcastImageService
{
    public const MAX_SIDE = 1600;
    public const MAX_KB = 10240;          // вес исходного файла
    public const MAX_PIXELS = 40_000_000; // защита от «бомб» (памяти GD)
    public const QUALITY = 85;

    /**
     * @return array{url:string,path:string,width:int,height:int,bytes:int}
     * @throws \RuntimeException с текстом для пользователя
     */
    public static function store(UploadedFile $file): array
    {
        $bytes = (string) file_get_contents($file->getRealPath());
        $info = @getimagesizefromstring($bytes);
        if (!$info || empty($info[0]) || empty($info[1])) {
            throw new \RuntimeException(__('admin.bc_img_err_format'));
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new \RuntimeException(__('admin.bc_img_err_big'));
        }

        $src = @imagecreatefromstring($bytes);
        if (!$src) {
            throw new \RuntimeException(__('admin.bc_img_err_format'));
        }

        $src = self::fixOrientation($src, $bytes, (int) ($info[2] ?? 0));
        $w = imagesx($src);
        $h = imagesy($src);

        $scale = min(1.0, self::MAX_SIDE / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        // белая подложка: прозрачные PNG/WebP не должны стать чёрными в JPEG
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        imagedestroy($src);

        ob_start();
        imagejpeg($dst, null, self::QUALITY);
        $jpg = (string) ob_get_clean();
        imagedestroy($dst);

        if ($jpg === '') {
            throw new \RuntimeException(__('admin.bc_img_err_format'));
        }

        $path = 'broadcasts/' . date('Y/m') . '/' . Str::random(32) . '.jpg';
        Storage::disk('public')->put($path, $jpg);

        return [
            'url'    => url('/storage/' . $path),
            'path'   => $path,
            'width'  => $nw,
            'height' => $nh,
            'bytes'  => strlen($jpg),
        ];
    }

    /** Поворот по EXIF (фото с iPhone/Android приходят «лёжа»). */
    private static function fixOrientation($img, string $bytes, int $type)
    {
        if ($type !== IMAGETYPE_JPEG || !function_exists('exif_read_data')) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($bytes));
        $o = (int) ($exif['Orientation'] ?? 1);
        $rotated = match ($o) {
            3 => imagerotate($img, 180, 0),
            6 => imagerotate($img, -90, 0),
            8 => imagerotate($img, 90, 0),
            default => null,
        };
        if ($rotated) {
            imagedestroy($img);

            return $rotated;
        }

        return $img;
    }
}
