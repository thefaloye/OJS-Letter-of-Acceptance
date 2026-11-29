<?php

/**
 * @file classes/SignatureProcessor.php
 *
 * Copyright (c) 2026
 * Distributed under the GNU GPL v3.
 *
 * @class SignatureProcessor
 *
 * @brief Turns a scanned signature (white paper background) into a transparent,
 *        tightly cropped PNG so it can be placed on the letter like a real signature.
 *        Also normalises logos / seals. Pure GD, no OJS dependencies.
 */

namespace APP\plugins\generic\acceptanceLetter\classes;

use InvalidArgumentException;

class SignatureProcessor
{
    public const MAX_PIXELS = 16000000;
    public const MAX_BYTES = 4194304; // 4 MB

    /**
     * Process a scanned signature.
     *
     * @param bool $removeBackground Make the paper colour transparent
     *
     * @return array{width:int,height:int,transparencyApplied:bool}
     */
    public static function processSignature(string $src, string $dest, bool $removeBackground = true, int $maxWidth = 900): array
    {
        $im = self::load($src);
        $im = self::limitWidth($im, $maxWidth * 2); // work at <= 2x output width for speed
        $applied = false;

        if ($removeBackground && !self::hasTransparency($im)) {
            self::removePaper($im);
            $applied = true;
        }

        $im = self::trim($im, 6);
        $im = self::limitWidth($im, $maxWidth);
        self::savePng($im, $dest);
        $w = imagesx($im);
        $h = imagesy($im);
        imagedestroy($im);

        return ['width' => $w, 'height' => $h, 'transparencyApplied' => $applied];
    }

    /**
     * Normalise a logo or seal: validate, downscale, keep transparency, save as PNG.
     *
     * @return array{width:int,height:int}
     */
    public static function processImage(string $src, string $dest, int $maxWidth = 900): array
    {
        $im = self::load($src);
        $im = self::limitWidth($im, $maxWidth);
        self::savePng($im, $dest);
        $w = imagesx($im);
        $h = imagesy($im);
        imagedestroy($im);

        return ['width' => $w, 'height' => $h];
    }

    /**
     * Load PNG/JPEG into a true-colour image with alpha support.
     *
     * @return \GdImage
     */
    private static function load(string $path)
    {
        if (!is_file($path) || filesize($path) > self::MAX_BYTES) {
            throw new InvalidArgumentException('Image is missing or larger than 4 MB.');
        }
        $info = @getimagesize($path);
        if (!$info || !in_array($info[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG], true)) {
            throw new InvalidArgumentException('Only PNG and JPEG images are supported.');
        }
        if ($info[0] * $info[1] > self::MAX_PIXELS) {
            throw new InvalidArgumentException('Image dimensions are too large.');
        }

        $src = $info[2] === IMAGETYPE_PNG ? @imagecreatefrompng($path) : @imagecreatefromjpeg($path);
        if (!$src) {
            throw new InvalidArgumentException('The image could not be read.');
        }

        $w = imagesx($src);
        $h = imagesy($src);
        $im = imagecreatetruecolor($w, $h);
        imagealphablending($im, false);
        imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
        imagealphablending($im, true);
        imagecopy($im, $src, 0, 0, 0, 0, $w, $h);
        imagedestroy($src);
        imagealphablending($im, false);
        imagesavealpha($im, true);

        return $im;
    }

    private static function limitWidth($im, int $maxWidth)
    {
        $w = imagesx($im);
        if ($w <= $maxWidth) {
            return $im;
        }
        $h = imagesy($im);
        $newH = max(1, (int) round($h * $maxWidth / $w));
        $scaled = imagescale($im, $maxWidth, $newH, IMG_BICUBIC);
        if (!$scaled) {
            return $im;
        }
        imagealphablending($scaled, false);
        imagesavealpha($scaled, true);
        imagedestroy($im);

        return $scaled;
    }

    /**
     * Does the image already contain meaningful transparency?
     */
    private static function hasTransparency($im): bool
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $stepX = max(1, intdiv($w, 60));
        $stepY = max(1, intdiv($h, 60));
        $transparent = 0;
        $samples = 0;
        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                $samples++;
                if (((imagecolorat($im, $x, $y) >> 24) & 0x7F) > 100) {
                    $transparent++;
                }
            }
        }

        return $samples > 0 && ($transparent / $samples) > 0.05;
    }

    /**
     * Convert the paper colour to transparency, keeping anti-aliased edges smooth.
     */
    private static function removePaper($im): void
    {
        $w = imagesx($im);
        $h = imagesy($im);

        // Estimate the paper brightness from a sample histogram of the lightest channel.
        $hist = array_fill(0, 256, 0);
        $stepX = max(1, intdiv($w, 150));
        $stepY = max(1, intdiv($h, 150));
        $count = 0;
        for ($y = 0; $y < $h; $y += $stepY) {
            for ($x = 0; $x < $w; $x += $stepX) {
                $rgb = imagecolorat($im, $x, $y);
                $m = min(($rgb >> 16) & 0xFF, ($rgb >> 8) & 0xFF, $rgb & 0xFF);
                $hist[$m]++;
                $count++;
            }
        }
        // 90th percentile brightness ~ paper (ink covers < 10% of a signature scan)
        $target = (int) ($count * 0.90);
        $acc = 0;
        $paper = 255;
        for ($i = 0; $i < 256; $i++) {
            $acc += $hist[$i];
            if ($acc >= $target) {
                $paper = $i;
                break;
            }
        }
        $paper = max($paper, 140);

        $tolerance = 14;                       // ignore paper noise / JPEG artefacts
        $none = $paper - $tolerance;           // at or above this brightness: fully transparent
        $full = max(20, (int) ($paper * 0.55)); // at or below this: fully opaque ink
        $span = max(1, $none - $full);

        imagealphablending($im, false);
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $rgb = imagecolorat($im, $x, $y);
                $r = ($rgb >> 16) & 0xFF;
                $g = ($rgb >> 8) & 0xFF;
                $b = $rgb & 0xFF;
                $m = min($r, $g, $b);
                $a = ($none - $m) / $span;
                $a = $a < 0 ? 0.0 : ($a > 1 ? 1.0 : $a);
                if ($a > 0 && $a < 1) {
                    // Pull colour towards the ink side to avoid a pale halo around thin strokes.
                    $k = 1 - $a;
                    $r = (int) round($r * (1 - 0.35 * $k));
                    $g = (int) round($g * (1 - 0.35 * $k));
                    $b = (int) round($b * (1 - 0.35 * $k));
                }
                imagesetpixel($im, $x, $y, imagecolorallocatealpha($im, $r, $g, $b, (int) round(127 * (1 - $a))));
            }
        }
        imagesavealpha($im, true);
    }

    /**
     * Crop to the visible ink (alpha) with a little padding.
     */
    private static function trim($im, int $pad)
    {
        $w = imagesx($im);
        $h = imagesy($im);
        $minX = $w;
        $minY = $h;
        $maxX = -1;
        $maxY = -1;
        for ($y = 0; $y < $h; $y++) {
            for ($x = 0; $x < $w; $x++) {
                $alpha = (imagecolorat($im, $x, $y) >> 24) & 0x7F; // 0 opaque .. 127 transparent
                if ($alpha < 110) {
                    if ($x < $minX) {
                        $minX = $x;
                    }
                    if ($x > $maxX) {
                        $maxX = $x;
                    }
                    if ($y < $minY) {
                        $minY = $y;
                    }
                    if ($y > $maxY) {
                        $maxY = $y;
                    }
                }
            }
        }
        if ($maxX < 0) {
            return $im; // nothing visible: keep as is
        }

        $rect = [
            'x' => max(0, $minX - $pad),
            'y' => max(0, $minY - $pad),
            'width' => min($w, $maxX + $pad + 1) - max(0, $minX - $pad),
            'height' => min($h, $maxY + $pad + 1) - max(0, $minY - $pad),
        ];
        $cropped = imagecrop($im, $rect);
        if (!$cropped) {
            return $im;
        }
        imagealphablending($cropped, false);
        imagesavealpha($cropped, true);
        imagedestroy($im);

        return $cropped;
    }

    private static function savePng($im, string $dest): void
    {
        imagealphablending($im, false);
        imagesavealpha($im, true);
        $dir = dirname($dest);
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            throw new \RuntimeException('Could not create the storage directory.');
        }
        if (!imagepng($im, $dest, 6)) {
            throw new \RuntimeException('Could not save the processed image.');
        }
        @chmod($dest, 0664);
    }
}
