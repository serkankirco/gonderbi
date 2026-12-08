<?php

namespace App\Domain\Catalog\Images;

/** GD ile WebP üretimi: ana boy + küçük boy, en-boy oranı korunur, büyütme yapılmaz. */
class ImageProcessor
{
    /** @return array{width:int,height:int,variants:array<string,string>} boy adı => webp baytları */
    public function process(string $bytes): array
    {
        $info = @getimagesizefromstring($bytes);
        if ($info === false || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_GIF, IMAGETYPE_WEBP], true)) {
            throw new ImageException('Desteklenmeyen ya da bozuk görsel');
        }
        [$w, $h] = $info;
        if ($w < 1 || $h < 1 || $w * $h > (int) config('images.max_pixels')) {
            throw new ImageException("Görsel boyutu kabul edilmedi ({$w}x{$h})");
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            throw new ImageException('Görsel çözülemedi');
        }

        try {
            $variants = [];
            $main = null;
            foreach (config('images.sizes') as $name => $max) {
                [$img, $nw, $nh] = $this->fit($src, $w, $h, (int) $max);
                $variants[$name] = $this->webp($img);
                if ($img !== $src) {
                    imagedestroy($img);
                }
                $main ??= [$nw, $nh];
            }
        } finally {
            imagedestroy($src);
        }

        return ['width' => $main[0], 'height' => $main[1], 'variants' => $variants];
    }

    /** @return array{0:\GdImage,1:int,2:int} */
    private function fit(\GdImage $src, int $w, int $h, int $max): array
    {
        $scale = min(1, $max / max($w, $h));
        $nw = max(1, (int) round($w * $scale));
        $nh = max(1, (int) round($h * $scale));

        $dst = imagecreatetruecolor($nw, $nh);
        // Şeffaf PNG'ler beyaz zemine: ürün görselleri vitrinde beyaz arka planda durur
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);

        return [$dst, $nw, $nh];
    }

    private function webp(\GdImage $img): string
    {
        ob_start();
        imagewebp($img, null, (int) config('images.quality'));

        return (string) ob_get_clean();
    }
}
