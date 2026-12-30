<?php

namespace App\Services;

use App\Models\Auto;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class KlingClient
{
    private const API = 'https://api-singapore.klingai.com';

    public function configured(): bool
    {
        return filled(config('services.kling.key'));
    }

    private function api(): PendingRequest
    {
        return Http::baseUrl(self::API)->withToken(config('services.kling.key'))
            ->acceptJson()->withoutRedirecting()->connectTimeout(5)->timeout(25);
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    public function photos(Auto $auto, array $ids): array
    {
        $photos = $auto->imagenes()->whereIn('id', $ids)->get()->keyBy('id');
        $names = [];
        foreach ($ids as $id) {
            $photo = $photos->get($id);
            $name = $photo?->klingPhoto();
            if (! $name) {
                throw ValidationException::withMessages(['tomas' => 'Selecciona únicamente fotos JPG o PNG asignadas a esta unidad.']);
            }
            $path = Storage::disk('autos')->path($name);
            $info = is_file($path) && ! is_link($path) ? @getimagesize($path) : false;
            if (! $info || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)
                || min($info[0], $info[1]) < 300 || max($info[0], $info[1]) > min($info[0], $info[1]) * 2.5
                || filesize($path) > 30 * 1024 * 1024) {
                throw ValidationException::withMessages(['tomas' => "Revisa la foto #{$id}. Debe estar disponible, medir al menos 300 px por lado y tener una proporción entre 2:5 y 5:2 (máximo 30 MB)."]);
            }

            $names[] = $name;
        }

        return $names;
    }

    /** @param list<int> $ids */
    public function contents(Auto $auto, array $ids): array
    {
        $origin = rtrim((string) config('services.kling.media_origin'), '/');
        $bytes = 0;
        $images = [];
        $shots = [];
        foreach ($this->photos($auto, $ids) as $index => $name) {
            if ($origin !== '' && str_starts_with($origin, 'https://')) {
                $source = $origin.'/cat_autos_img/'.$name;
            } else {
                $bytes += Storage::disk('autos')->size($name);
                $limit = ini_parse_quantity(ini_get('memory_limit'));
                if ($limit > 0 && memory_get_usage(true) + 6 * $bytes + 8388608 > $limit) {
                    throw ValidationException::withMessages(['tomas' => 'Las fotos exceden la memoria disponible. Usa archivos más ligeros o configura KLING_MEDIA_ORIGIN.']);
                }
                $source = base64_encode(Storage::disk('autos')->get($name));
            }

            $order = $index + 1;
            $images[] = ['type' => 'refer_image', 'id' => "image_{$order}", 'url' => $source];
            $shots[] = "Shot {$order}: use @image_{$order} as the exact view and composition.";
        }

        $prompt = 'Create a photorealistic 10-second dealership promo of the same stationary car. '
            .implode(' ', $shots)
            .' Show one full-screen view at a time, in that order, with clean cuts and subtle camera pushes. '
            .'Keep the original color, badges, wheels, trim, interior and condition. No new features or people. '
            .'No grid, collage, morphing, text overlays, voiceover or music. End on a clean view of the car.';

        return [['type' => 'prompt', 'text' => $prompt], ...$images];
    }

    public function submit(array $contents, string $reference): Response
    {
        return $this->api()->post('/image-to-video/kling-4.5-preview', [
            'contents' => $contents,
            'settings' => ['resolution' => '480p', 'duration' => 10, 'aspect_ratio' => '16:9'],
            'options' => ['external_task_id' => $reference],
        ]);
    }

    public function task(string $reference, ?string $taskId): ?array
    {
        $query = $taskId ? ['task_ids' => $taskId] : ['external_task_ids' => $reference];
        $response = $this->api()->timeout(12)->get('/tasks', $query);
        if (! $response->successful() || $response->json('code') !== 0) {
            return null;
        }

        foreach ($response->json('data', []) as $task) {
            if ($taskId ? (string) ($task['id'] ?? '') === $taskId : ($task['external_id'] ?? '') === $reference) {
                return $task;
            }
        }

        return null;
    }

    public function download(string $url, string $path): void
    {
        $host = parse_url($url, PHP_URL_HOST);
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || ! $host || ! preg_match('/\.(klingai\.com|kling\.ai|kwai\.net|kwaicdn\.com|kwai-pro\.com)$/iD', $host)) {
            throw new RuntimeException('El enlace de descarga de Kling no es válido.');
        }
        $limit = AutoMedia::VIDEO_MB * 1024 * 1024;
        $response = Http::withoutRedirecting()->connectTimeout(5)->timeout(60)
            ->withOptions(['progress' => static function (float $total, float $received) use ($limit): void {
                if (max($total, $received) > $limit) {
                    throw new RuntimeException('El video supera el tamaño permitido.');
                }
            }])->sink($path)->get($url);

        clearstatcache(true, $path);
        if (! $response->ok() || ! is_file($path) || filesize($path) > $limit
            || file_get_contents($path, false, null, 4, 4) !== 'ftyp'
            || mime_content_type($path) !== 'video/mp4') {
            throw new RuntimeException('El archivo de Kling no es un video MP4 válido.');
        }
    }
}
