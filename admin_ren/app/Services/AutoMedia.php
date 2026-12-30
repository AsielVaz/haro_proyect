<?php

namespace App\Services;

use App\Models\Auto;
use App\Models\Imagen;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class AutoMedia
{
    public const TYPES = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'video/mp4' => 'mp4',
        'video/webm' => 'webm',
    ];

    public const PHOTO_MB = 12;

    public const VIDEO_MB = 100;

    public const MAX_FILES = 20;

    public static function rules(bool $required): array
    {
        return [
            'imagenes' => [$required ? 'required' : 'sometimes', 'array', 'max:'.self::MAX_FILES],
            'imagenes.*' => [
                'bail', 'required', 'file', 'mimetypes:'.implode(',', array_keys(self::TYPES)),
                function (string $attribute, UploadedFile $file, Closure $fail): void {
                    $video = str_starts_with($file->getMimeType(), 'video/');
                    $limit = $video ? self::VIDEO_MB : self::PHOTO_MB;
                    if ($file->getSize() > $limit * 1024 * 1024) {
                        $fail(($video ? 'El video' : 'La foto')." supera el límite de {$limit} MB.");
                    }
                },
            ],
        ];
    }

    public static function messages(): array
    {
        return [
            'imagenes.required' => 'Selecciona al menos una foto o un video.',
            'imagenes.max' => 'Puedes subir hasta '.self::MAX_FILES.' archivos a la vez.',
            'imagenes.*.mimetypes' => 'Elige fotos JPG, PNG o WebP y videos MP4 o WebM.',
            'imagenes.*.uploaded' => 'No se pudo subir el archivo. Revisa el tamaño permitido por el servidor.',
        ];
    }

    /** @param  UploadedFile[]  $uploads */
    public function store(array $uploads, int $autoId = 0): void
    {
        foreach ($uploads as $upload) {
            $name = 'panel_'.Str::uuid().'.'.self::TYPES[$upload->getMimeType()];
            DB::afterRollBack(fn () => Storage::disk('autos')->delete($name));
            $upload->storeAs('', $name, 'autos');
            Imagen::create(['id_auto' => $autoId, 'url' => '/cat_autos_img/'.$name, 'fecha_subida' => now()]);
        }
    }

    /** Devuelve el ID de la nueva portada cuando se sustituye la anterior. */
    public function remove(Imagen $image, ?Auto $auto = null): ?int
    {
        return DB::transaction(function () use ($image, $auto): ?int {
            $unit = $auto ? Auto::lockForUpdate()->findOrFail($auto->id) : null;
            $file = Imagen::where('id_auto', $unit?->id ?? 0)->lockForUpdate()->findOrFail($image->id);
            $file->delete();

            $replacement = null;
            if ($unit && $unit->imagen === $file->url) {
                $replacement = $unit->imagenes()->orderBy('id')->get(['id', 'url'])->reject->isVideo()->first();
                $unit->update(['imagen' => $replacement?->url ?? '']);
            }

            DB::afterCommit(fn () => $this->deleteUnusedFile($file->url));

            return $replacement?->id;
        });
    }

    private function deleteUnusedFile(string $url): void
    {
        if (! preg_match('~\A/cat_autos_img/([\pL\pN_. ()-]+\.(?:jpe?g|png|webp|gif|mp4|webm))\z~iu', $url, $matches)
            || Imagen::where('url', $url)->exists() || Auto::where('imagen', $url)->exists()) {
            return;
        }

        Storage::disk('autos')->delete($matches[1]);
    }
}
