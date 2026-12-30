<?php

namespace App\Services;

use GdImage;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

class KlingReference
{
    private const WIDTH = 2880;

    private const HEIGHT = 1620;

    private const PROMO = 'Create a photorealistic 10-second dealership commercial of this stationary car. '
        .'Use slow, stable camera moves with natural reflections. Keep the exact paint, badges, trim, wheels, '
        .'interior and condition. No people, added features, text, voiceover or music. Finish on a steady view.';

    /**
     * @param  list<string>  $names
     * @return array{image: string, prompt: string}
     */
    public function prepare(array $names, string $temporary): array
    {
        if (count($names) === 1) {
            return ['image' => Storage::disk('autos')->path($names[0]), 'prompt' => self::PROMO];
        }

        $rows = match (count($names)) {
            2 => [2],
            3 => [1, 2],
            4 => [2, 2],
            5 => [2, 3],
            6 => [3, 3],
        };
        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        $height = intdiv(self::HEIGHT, count($rows));
        $shots = [];
        foreach ($rows as $row => $columns) {
            $width = intdiv(self::WIDTH, $columns);
            for ($column = 0; $column < $columns; $column++) {
                $i = count($shots);
                $source = $this->read(Storage::disk('autos')->path($names[$i]));
                $scale = min($width / imagesx($source), $height / imagesy($source));
                $w = (int) round(imagesx($source) * $scale);
                $h = (int) round(imagesy($source) * $scale);
                imagecopyresampled($canvas, $source, $column * $width + intdiv($width - $w, 2),
                    $row * $height + intdiv($height - $h, 2), 0, 0, $w, $h, imagesx($source), imagesy($source));
                unset($source);

                $shots[] = sprintf('Shot %d, %.1f-%.1fs: use row %d, panel %d of %d from the left.',
                    $i + 1, 10 * $i / count($names), 10 * ($i + 1) / count($names), $row + 1, $column + 1, $columns);
            }
        }
        if (! imagejpeg($canvas, $temporary, 93) || ! is_file($temporary) || ! filesize($temporary)) {
            throw new RuntimeException('No se pudo preparar la referencia de Kling.');
        }

        return [
            'image' => $temporary,
            'prompt' => 'The first frame is a silent reference sheet only. Hard cut immediately to full-screen shot 1. '
                .'Never show the sheet, borders or a split screen in the film. Each panel is a different view of the same car. '
                .implode(' ', $shots).' One full-frame view per shot, in order, clean cuts without morphing. '.self::PROMO,
        ];
    }

    private function read(string $path): GdImage
    {
        [$width, $height, $type] = getimagesize($path);
        $limit = ini_parse_quantity(ini_get('memory_limit'));
        if ($width * $height > 50000000 || ($limit > 0 && memory_get_usage(true) + $width * $height * 10 + 33554432 > $limit)) {
            throw new RuntimeException('La foto excede la memoria disponible para preparar las tomas.');
        }
        $jpeg = $type === IMAGETYPE_JPEG;
        $image = $jpeg ? imagecreatefromjpeg($path) : imagecreatefrompng($path);
        if (! $image) {
            throw new RuntimeException('No se pudo leer la foto.');
        }

        $orientation = $jpeg && function_exists('exif_read_data') ? (@exif_read_data($path, 'IFD0')['Orientation'] ?? 1) : 1;
        if (in_array($orientation, [2, 4, 5, 7], true)) {
            imageflip($image, IMG_FLIP_HORIZONTAL);
        }

        return match ($orientation) {
            3, 4 => imagerotate($image, 180, 0),
            5, 8 => imagerotate($image, 90, 0),
            6, 7 => imagerotate($image, -90, 0),
            default => $image,
        };
    }
}
