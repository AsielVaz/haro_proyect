<?php

namespace App\Services;

use App\Models\Auto;
use App\Models\Imagen;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class VideoAutoService
{
    private const PENDING = ['estado' => 'procesando', 'mensaje' => 'Kling está preparando el video. Se guardará automáticamente en esta unidad.'];

    private const CHECKING = ['estado' => 'procesando', 'mensaje' => 'Esperando confirmación de Kling. No hace falta volver a enviar las fotos.'];

    private const SAVING = ['estado' => 'procesando', 'mensaje' => 'Kling terminó el video. Volveremos a intentar guardarlo sin generar otro.'];

    public function __construct(private KlingClient $client) {}

    private function path(int $autoId): string
    {
        return Storage::disk('local')->path("kling/{$autoId}.json");
    }

    public function pending(int $autoId): bool
    {
        return File::exists($this->path($autoId));
    }

    private function save(int $autoId, array $task): void
    {
        $path = $this->path($autoId);
        File::ensureDirectoryExists(dirname($path));
        File::replace($path, json_encode($task, JSON_THROW_ON_ERROR));
    }

    private function finish(int $autoId, array $result): array
    {
        Cache::put("kling.result.{$autoId}", $result, now()->addDay());
        File::delete($this->path($autoId));

        return $result;
    }

    /** @param list<int> $ids */
    public function start(Auto $auto, array $ids): array
    {
        return Cache::lock("kling.auto.{$auto->id}", 120)->get(function () use ($auto, $ids): array {
            if ($this->pending($auto->id)) {
                return self::PENDING;
            }
            if (! $this->client->configured()) {
                throw ValidationException::withMessages(['tomas' => 'Configura KLING_API_KEY en el servidor para generar videos.']);
            }
            $contents = $this->client->contents($auto, $ids);
            $task = ['reference' => (string) Str::uuid(), 'task_id' => null, 'started' => now()->timestamp, 'next' => now()->timestamp + 10];

            // Persistir antes del POST permite recuperar un envío sin respuesta sin volver a cobrarlo.
            $this->save($auto->id, $task);
            Cache::forget("kling.result.{$auto->id}");
            try {
                $response = $this->client->submit($contents, $task['reference']);
            } catch (ConnectionException) {
                return self::CHECKING;
            }
            if ($response->serverError() || in_array($response->status(), [408, 409], true)) {
                return self::CHECKING;
            }
            if ($response->clientError() || ($response->json('code') !== null && $response->json('code') !== 0)
                || $response->json('data.status') === 'failed') {
                return $this->finish($auto->id, ['estado' => 'error', 'mensaje' => 'Kling rechazó la solicitud. Revisa las tomas, la clave y el saldo de la API.']);
            }
            $task['task_id'] = (string) $response->json('data.id');
            $this->save($auto->id, $task);

            return $task['task_id'] ? self::PENDING : self::CHECKING;
        }) ?: self::PENDING;
    }

    public function refresh(int $autoId): array
    {
        return Cache::lock("kling.auto.{$autoId}", 120)->get(function () use ($autoId): array {
            if (! $this->pending($autoId)) {
                return Cache::get("kling.result.{$autoId}", ['estado' => 'inactivo', 'mensaje' => 'No hay videos pendientes.']);
            }
            $task = File::json($this->path($autoId));
            if ($task['next'] > now()->timestamp) {
                return $task['notice'] ?? self::PENDING;
            }

            $remote = null;
            $saving = false;
            try {
                $remote = $this->client->task($task['reference'], $task['task_id']);
                if (($remote['status'] ?? '') === 'failed') {
                    return $this->finish($autoId, ['estado' => 'error', 'mensaje' => 'Kling no pudo crear el video. Revisa las tomas antes de volver a intentarlo.']);
                }
                if (($remote['status'] ?? '') === 'succeeded') {
                    $saving = true;
                    $output = collect($remote['outputs'] ?? [])->firstWhere('type', 'video');
                    $image = $this->storeVideo($autoId, $task['reference'], (string) ($output['url'] ?? ''));

                    return $this->finish($autoId, [
                        'estado' => 'listo', 'mensaje' => 'Video guardado en la galería de esta unidad.',
                        'video' => ['id' => $image->id, 'url' => $image->url],
                    ]);
                }
            } catch (Throwable $error) {
                // Las excepciones del cliente pueden incluir enlaces firmados. No registrar su contenido.
                logger()->warning('No se pudo sincronizar el video de Kling.', ['auto' => $autoId, 'error' => $error::class]);
                $remote = null;
            }

            if (now()->timestamp - $task['started'] > 86400) {
                return $this->finish($autoId, ['estado' => 'error', 'mensaje' => 'No se pudo completar el video en 24 horas. Verifica la tarea en Kling antes de generar otra.']);
            }

            $task['failures'] = $remote ? 0 : min(5, ($task['failures'] ?? 0) + 1);
            $task['next'] = now()->timestamp + 10 * (2 ** $task['failures']);
            $task['notice'] = $saving ? self::SAVING : ($remote ? self::PENDING : self::CHECKING);
            $this->save($autoId, $task);

            return $task['notice'];
        }) ?: self::PENDING;
    }

    private function storeVideo(int $autoId, string $reference, string $url): Imagen
    {
        $name = "kling_{$reference}.mp4";
        $mediaUrl = '/cat_autos_img/'.$name;
        $existing = Imagen::where('id_auto', $autoId)->where('url', $mediaUrl)->first();
        if ($existing) {
            return $existing;
        }
        $temp = Storage::disk('local')->path("kling/{$reference}.part");
        $disk = Storage::disk('autos');
        try {
            $this->client->download($url, $temp);

            return DB::transaction(function () use ($disk, $temp, $name, $autoId, $mediaUrl): Imagen {
                Auto::whereKey($autoId)->lockForUpdate()->firstOrFail();
                DB::afterRollBack(fn () => $disk->delete($name));
                if (! $disk->putFileAs('', $temp, $name)) {
                    throw new \RuntimeException('No se pudo guardar el video en el disco de autos.');
                }

                return Imagen::create(['id_auto' => $autoId, 'url' => $mediaUrl, 'fecha_subida' => now()]);
            });
        } finally {
            File::delete($temp);
        }
    }

    public function syncPending(): void
    {
        foreach (Storage::disk('local')->files('kling') as $path) {
            if (preg_match('~^kling/(\d+)\.json$~D', $path, $match)) {
                $this->refresh((int) $match[1]);
            }
        }
    }
}
