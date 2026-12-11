<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Identitas perusahaan untuk dokumen keluar. Nama, alamat, telepon, dan email diubah administrator di halaman Pengaturan
 * (tabel `app_settings`), dan `config/erp.php` menjadi nilai bawaan bila belum diisi. Logo dipangkas dari ruang putih dan diberikan sebagai PNG,
 * karena dompdf dan Excel tidak membaca WebP.
 */
final class CompanyProfile
{
    private static ?string $logo = null;

    public static function name(): string
    {
        return Setting::text('company_name', (string) config('erp.company.name'));
    }

    public static function address(): string
    {
        return Setting::text('company_address', (string) config('erp.company.address'));
    }

    public static function phone(): string
    {
        return Setting::text('company_phone', (string) config('erp.company.phone'));
    }

    public static function email(): string
    {
        return Setting::text('company_email', (string) config('erp.company.email'));
    }

    /**
     * @return array{red: string, deep: string, tint: string}
     */
    public static function colors(): array
    {
        return [
            'red' => (string) config('erp.company.brand_red'),
            'deep' => (string) config('erp.company.brand_deep'),
            'tint' => (string) config('erp.company.brand_tint'),
        ];
    }

    /** Logo sebagai biner PNG, atau null bila berkas logo tidak ada atau tidak terbaca. */
    public static function logoPng(): ?string
    {
        if (self::$logo !== null) {
            return self::$logo === '' ? null : self::$logo;
        }

        self::$logo = self::buildLogo() ?? '';

        return self::logoPng();
    }

    public static function logoDataUri(): ?string
    {
        $png = self::logoPng();

        return $png === null ? null : 'data:image/png;base64,'.base64_encode($png);
    }

    /** Lebar dibanding tinggi logo setelah dipangkas. */
    public static function logoRatio(): float
    {
        $png = self::logoPng();
        $size = $png === null ? false : getimagesizefromstring($png);

        return $size === false ? 1.0 : $size[0] / max(1, $size[1]);
    }

    private static function buildLogo(): ?string
    {
        $path = (string) config('erp.company.logo');

        if (! is_file($path)) {
            return null;
        }

        $source = @imagecreatefromstring((string) file_get_contents($path));

        if ($source === false) {
            return null;
        }

        $bounds = self::contentBounds($source);
        $cropped = imagecrop($source, $bounds);

        if ($cropped === false) {
            return null;
        }

        $width = imagesx($cropped);
        $target = min(240, $width);
        $scaled = imagescale($cropped, $target, -1, IMG_BICUBIC);

        if ($scaled === false) {
            return null;
        }

        imagesavealpha($scaled, true);
        ob_start();
        imagepng($scaled, null, 8);

        return (string) ob_get_clean();
    }

    /**
     * Kotak yang membungkus piksel yang bukan putih, dengan sedikit jarak.
     *
     * @return array{x: int, y: int, width: int, height: int}
     */
    private static function contentBounds(\GdImage $image): array
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $minX = $width;
        $minY = $height;
        $maxX = 0;
        $maxY = 0;

        for ($y = 0; $y < $height; $y += 2) {
            for ($x = 0; $x < $width; $x += 2) {
                $color = imagecolorat($image, $x, $y);
                $isWhite = (($color >> 16) & 0xFF) > 240 && (($color >> 8) & 0xFF) > 240 && ($color & 0xFF) > 240;
                $isTransparent = (($color >> 24) & 0x7F) > 100;

                if ($isWhite || $isTransparent) {
                    continue;
                }

                $minX = min($minX, $x);
                $minY = min($minY, $y);
                $maxX = max($maxX, $x);
                $maxY = max($maxY, $y);
            }
        }

        if ($maxX <= $minX || $maxY <= $minY) {
            return ['x' => 0, 'y' => 0, 'width' => $width, 'height' => $height];
        }

        $pad = 4;
        $x = max(0, $minX - $pad);
        $y = max(0, $minY - $pad);

        return ['x' => $x, 'y' => $y, 'width' => min($width - $x, $maxX - $minX + 2 * $pad), 'height' => min($height - $y, $maxY - $minY + 2 * $pad)];
    }
}
