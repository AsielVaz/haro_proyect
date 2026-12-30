<?php

namespace App\Services;

use App\Models\Auto;
use App\Models\Imagen;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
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

    private const QUEUED = ['estado' => 'procesando', 'mensaje' => 'Tomas en cola. Puedes cerrar la página. La computadora de Haro enviará el pedido a Kling.'];

    private const OPENING = ['estado' => 'procesando', 'mensaje' => 'Permite que el navegador abra Haro Kling. Si no se abre, instala el conector y vuelve a intentarlo.'];

    private const CANCELLED = ['estado' => 'inactivo', 'mensaje' => 'Pedido cancelado antes de enviarlo a Kling.'];

    private const INVALID = ['estado' => 'error', 'mensaje' => 'El pedido ya no está autorizado o las fotos no están disponibles. Revisa la unidad y las tomas.'];

    private const EXPIRED = ['estado' => 'error', 'mensaje' => 'No se pudo completar el video en 24 horas. Verifica la tarea en Kling antes de generar otra.'];

    public function __construct(private KlingClient $client, private KlingCli $cli, private KlingReference $reference) {}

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
    public function start(Auto $auto, array $ids, int $userId): array
    {
        abort_if(($this->cli->desktop() || $this->cli->enabled()) && ! $this->cli->authorized($userId), 403, 'No tienes permiso para usar los créditos de Kling.');

        return Cache::lock("kling.auto.{$auto->id}", 120)->get(function () use ($auto, $ids, $userId): array {
            if ($this->pending($auto->id)) {
                return self::PENDING;
            }
            $task = ['reference' => (string) Str::uuid(), 'task_id' => null, 'started' => now()->timestamp, 'next' => now()->timestamp + 10];
            if ($this->cli->desktop() || $this->cli->enabled()) {
                $names = $this->client->photos($auto, $ids);
                $task['next'] = now()->timestamp;
                $task += ['user' => $userId, 'shots' => $ids, 'names' => $names];
                Cache::forget("kling.result.{$auto->id}");
                if ($this->cli->desktop()) {
                    return $this->openDesktop($auto->id, $task + ['driver' => 'desktop', 'notice' => self::OPENING]);
                }
                $this->save($auto->id, $task + ['driver' => 'cli', 'notice' => self::QUEUED]);

                return self::QUEUED;
            }
            if (config('services.kling.driver') !== 'api' || ! $this->client->configured()) {
                throw ValidationException::withMessages(['tomas' => 'Configura KLING_API_KEY en el servidor para generar videos.']);
            }
            $contents = $this->client->contents($auto, $ids);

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

    private function validSelection(int $autoId, array $task): bool
    {
        $auto = Auto::find($autoId);

        return $auto && ! $auto->vendido && $this->cli->authorized($task['user'])
            && now()->timestamp - $task['started'] < 86400
            && $this->client->photos($auto, $task['shots']) === $task['names'];
    }

    /** Aparta un pedido para consulta. La reserva de pago se confirma por separado una sola vez. */
    public function next(bool $remote = false): array
    {
        Cache::put('kling.worker', true, 240);
        foreach ($this->pendingIds() as $autoId) {
            $job = Cache::lock("kling.auto.{$autoId}", 120)->get(function () use ($autoId, $remote): array {
                if (! $this->pending($autoId)) {
                    return [];
                }
                $task = File::json($this->path($autoId));
                if (($task['driver'] ?? 'api') !== 'cli' || $task['next'] > now()->timestamp) {
                    return [];
                }
                if (now()->timestamp - $task['started'] >= 86400) {
                    $this->finish($autoId, self::EXPIRED);

                    return [];
                }
                $job = $this->prepareJob($task, $autoId, $remote);
                if (! $job) {
                    return [];
                }
                $task['next'] = now()->timestamp + 60;
                $this->save($autoId, $task);

                return $job;
            });
            if ($job) {
                return $job;
            }
        }

        return [];
    }

    private function prepareJob(array $task, int $autoId, bool $remote): array
    {
        $job = ['auto' => $autoId, 'reference' => $task['reference'], 'task_id' => $task['task_id']];
        if (isset($task['shots'])) {
            $temp = Storage::disk('local')->path("kling/{$task['reference']}.jpg");
            try {
                if (! $this->validSelection($autoId, $task)) {
                    $this->finish($autoId, self::INVALID);

                    return [];
                }
                $input = $this->reference->prepare($task['names'], $temp);
                $job['prompt'] = $input['prompt'];
                $job['multiple'] = count($task['names']) > 1;
                $job['type'] = getimagesize($input['image'])[2] === IMAGETYPE_PNG ? 'png' : 'jpg';
                if ($remote) {
                    $job['image'] = base64_encode(File::get($input['image']));
                } else {
                    $job['file'] = $input['image'];
                }
            } catch (Throwable $error) {
                logger()->warning('No se pudieron preparar las tomas de Kling.', ['auto' => $autoId, 'error' => $error::class]);
                $this->finish($autoId, self::INVALID);

                return [];
            } finally {
                if ($remote || ! isset($job['file'])) {
                    File::delete($temp);
                }
            }
        }

        return $job;
    }

    private function openDesktop(int $autoId, array $task): array
    {
        $ticket = bin2hex(random_bytes(32));
        $task['ticket'] = hash('sha256', $ticket);
        $task['ticket_expires'] = now()->timestamp + 300;
        $this->save($autoId, $task);
        $site = app()->isLocal() && in_array(request()->getHost(), ['localhost', '127.0.0.1'], true) ? 'local' : 'web';

        return $this->desktopStatus($task, $task['user']) + [
            'open' => "harokling://video/{$site}/{$autoId}/{$task['reference']}/{$ticket}",
        ];
    }

    private function desktopStatus(array $task, ?int $user): array
    {
        $status = $task['notice'] ?? self::PENDING;
        if ($user === $task['user'] && $this->cli->authorized($user)) {
            $status['reference'] = $task['reference'];
            $status['cancel'] = isset($task['shots']);
            $status['reopen'] = isset($task['shots']) || now()->timestamp - ($task['contact'] ?? 0) > 120;
        }

        return $status;
    }

    public function desktop(int $autoId, int $user, array $data): array
    {
        abort_unless($this->cli->desktop() && $this->cli->authorized($user), 403);

        return Cache::lock("kling.auto.{$autoId}", 120)->get(function () use ($autoId, $user, $data): array {
            abort_unless($this->pending($autoId), 409);
            $task = File::json($this->path($autoId));
            abort_unless(($task['driver'] ?? '') === 'desktop' && $task['user'] === $user
                && $task['reference'] === $data['reference'], 403);

            if ($data['action'] === 'cancel') {
                abort_unless(isset($task['shots']), 409);

                return $this->finish($autoId, self::CANCELLED);
            }
            abort_unless($this->desktopStatus($task, $user)['reopen'], 409);

            return $this->openDesktop($autoId, $task);
        }) ?: self::PENDING;
    }

    public function updateLocal(array $data, ?string $secret = null): array
    {
        $autoId = (int) $data['auto'];

        return Cache::lock("kling.auto.{$autoId}", 120)->get(function () use ($autoId, $data, $secret): array {
            if (! $this->pending($autoId)) {
                return ['ok' => false];
            }
            $task = File::json($this->path($autoId));
            $driver = $secret === null ? 'cli' : 'desktop';
            if (($task['driver'] ?? 'api') !== $driver || $task['reference'] !== $data['reference']) {
                return ['ok' => false];
            }
            if ($secret !== null) {
                $claim = $data['action'] === 'claim';
                $key = $claim ? 'ticket' : 'device';
                abort_unless(isset($task[$key]) && hash_equals($task[$key], hash('sha256', $secret)), 403);
                abort_if(now()->timestamp - $task['started'] >= 86400, 410);
                $task['contact'] = now()->timestamp;
                if ($claim) {
                    abort_if($task['ticket_expires'] <= now()->timestamp, 410);
                    if (($data['clip'] ?? null) !== 'trim-1s') {
                        $task['notice'] = ['estado' => 'procesando', 'mensaje' => 'Actualiza Haro Kling desde «Instalar Haro Kling en este equipo» y vuelve a abrir el pedido para recortar el video.'];
                        $this->save($autoId, $task);

                        return ['ok' => false];
                    }
                    $job = $this->prepareJob($task, $autoId, true);
                    if (! $job) {
                        return ['ok' => false];
                    }
                    unset($task['ticket'], $task['ticket_expires']);
                    $session = bin2hex(random_bytes(32));
                    $task['device'] = hash('sha256', $session);
                    if (isset($task['shots'])) {
                        $task['notice'] = ['estado' => 'procesando', 'mensaje' => 'Confirma el pedido en Haro Kling en esta computadora.'];
                    }
                    $this->save($autoId, $task);

                    return $job + ['ok' => true, 'session' => $session, 'clip' => 'trim-1s'];
                }
                if ($data['action'] === 'cancel') {
                    abort_unless(isset($task['shots']), 409);
                    $this->finish($autoId, self::CANCELLED);

                    return ['ok' => true];
                }
            }
            if ($data['action'] === 'reserve') {
                if (! isset($task['shots'])) {
                    return ['ok' => false];
                }
                try {
                    $valid = $this->validSelection($autoId, $task);
                } catch (ValidationException) {
                    $valid = false;
                }
                if (! $valid) {
                    $this->finish($autoId, self::INVALID);

                    return ['ok' => false];
                }
                // Persistir antes del único envío de pago. Un reinicio solo puede consultar el recibo.
                unset($task['shots'], $task['names'], $task['ticket'], $task['ticket_expires']);
                $task['notice'] = self::CHECKING;
                $task['next'] = now()->timestamp + 180;
                $this->save($autoId, $task);

                return ['ok' => true];
            }

            $id = $data['task_id'] ?? null;
            if (isset($task['shots']) || ($task['task_id'] && $id !== $task['task_id'])) {
                return ['ok' => false];
            }
            if ($data['status'] === 'rejected' && ! $id) {
                $this->finish($autoId, ['estado' => 'error', 'mensaje' => 'Kling rechazó el envío. Revisa la sesión, los créditos y las fotos.']);
            } else {
                $task['task_id'] = $id;
                $result = ! $id || $data['status'] === 'unknown' ? null : [
                    'status' => $data['status'], 'outputs' => [['type' => 'video', 'url' => $data['url'] ?? null]],
                ];
                $state = $this->settle($autoId, $task, $result, $secret !== null ? ($data['video'] ?? null) : null);
                if ($secret !== null) {
                    return ['ok' => true, 'estado' => $state['estado']];
                }
            }

            return ['ok' => true];
        }) ?: ['ok' => false];
    }

    public function refresh(int $autoId, ?int $user = null): array
    {
        return Cache::lock("kling.auto.{$autoId}", 120)->get(function () use ($autoId, $user): array {
            if (! $this->pending($autoId)) {
                $result = Cache::get("kling.result.{$autoId}");
                if (isset($result['video']['id']) && ! Imagen::where('id_auto', $autoId)->whereKey($result['video']['id'])->exists()) {
                    Cache::forget("kling.result.{$autoId}");
                    $result = null;
                }

                return $result ?? ['estado' => 'inactivo', 'mensaje' => 'No hay videos pendientes.'];
            }
            $task = File::json($this->path($autoId));
            if (($task['driver'] ?? '') === 'desktop') {
                if (now()->timestamp - $task['started'] >= 86400) {
                    return $this->finish($autoId, self::EXPIRED);
                }
                if (isset($task['shots']) && now()->timestamp - max($task['contact'] ?? 0, $task['ticket_expires'] ?? 0) > 600) {
                    return $this->finish($autoId, self::CANCELLED);
                }

                return $this->desktopStatus($task, $user);
            }
            if (($task['driver'] ?? 'api') === 'cli') {
                if (! Cache::has('kling.worker')) {
                    return ['estado' => 'procesando', 'mensaje' => 'En espera de la computadora de Haro. Comprueba que esté encendida y con la sesión de Windows iniciada.'];
                }

                return $task['notice'] ?? self::PENDING;
            }
            if ($task['next'] > now()->timestamp) {
                return $task['notice'] ?? self::PENDING;
            }

            try {
                $remote = $this->client->task($task['reference'], $task['task_id']);
            } catch (Throwable $error) {
                logger()->warning('No se pudo consultar Kling.', ['auto' => $autoId, 'error' => $error::class]);
                $remote = null;
            }

            return $this->settle($autoId, $task, $remote);
        }) ?: self::PENDING;
    }

    private function settle(int $autoId, array $task, ?array $remote, ?UploadedFile $clip = null): array
    {
        if (($remote['status'] ?? '') === 'failed') {
            return $this->finish($autoId, ['estado' => 'error', 'mensaje' => 'Kling no pudo crear el video. Revisa las tomas antes de volver a intentarlo.']);
        }
        $saving = ($remote['status'] ?? '') === 'succeeded';
        if ($saving) {
            try {
                $output = collect($remote['outputs'] ?? [])->firstWhere('type', 'video');
                $image = $this->storeVideo($autoId, $task['reference'], (string) ($output['url'] ?? ''), $clip);

                return $this->finish($autoId, [
                    'estado' => 'listo', 'mensaje' => 'Video guardado en la galería de esta unidad.',
                    'video' => ['id' => $image->id, 'url' => $image->url],
                ]);
            } catch (Throwable $error) {
                logger()->warning('No se pudo guardar el video de Kling.', ['auto' => $autoId, 'error' => $error::class]);
                $remote = null;
            }
        }

        if (now()->timestamp - $task['started'] > 86400) {
            return $this->finish($autoId, self::EXPIRED);
        }

        $task['failures'] = $remote ? 0 : min(5, ($task['failures'] ?? 0) + 1);
        $task['next'] = now()->timestamp + 10 * (2 ** $task['failures']);
        $task['notice'] = $saving ? self::SAVING : ($remote ? self::PENDING : self::CHECKING);
        $this->save($autoId, $task);

        return $task['notice'];
    }

    private function storeVideo(int $autoId, string $reference, string $url, ?UploadedFile $clip): Imagen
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
            if ($clip === null) {
                $this->client->download($url, $temp);
            } elseif (file_get_contents($clip->getPathname(), false, null, 4, 4) !== 'ftyp') {
                throw new \RuntimeException('El archivo recortado no es un video MP4 válido.');
            }

            return DB::transaction(function () use ($disk, $temp, $clip, $name, $autoId, $mediaUrl): Imagen {
                Auto::whereKey($autoId)->lockForUpdate()->firstOrFail();
                DB::afterRollBack(fn () => $disk->delete($name));
                if (! $disk->putFileAs('', $clip ?? $temp, $name)) {
                    throw new \RuntimeException('No se pudo guardar el video en el disco de autos.');
                }

                return Imagen::create(['id_auto' => $autoId, 'url' => $mediaUrl, 'fecha_subida' => now()]);
            });
        } finally {
            if ($clip === null) {
                File::delete($temp);
            }
        }
    }

    private function pendingIds(): iterable
    {
        foreach (Storage::disk('local')->files('kling') as $path) {
            if (preg_match('~^kling/(\d+)\.json$~D', $path, $match)) {
                yield (int) $match[1];
            }
        }
    }

    public function syncPending(): void
    {
        foreach ($this->pendingIds() as $autoId) {
            $this->refresh($autoId);
        }
    }
}
