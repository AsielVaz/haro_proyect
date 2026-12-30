<?php

namespace App\Services;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

class KlingWorker
{
    public function __construct(private KlingCli $cli, private VideoAutoService $videos) {}

    private function exchange(array $data): array
    {
        $url = rtrim((string) config('services.kling.worker_url'), '/');
        if ($url === '') {
            return $data['action'] === 'next' ? $this->videos->next() : $this->videos->updateLocal($data);
        }

        $token = (string) config('services.kling.worker_token');
        if (strlen($token) < 64 || ! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https') {
            throw new RuntimeException('Configura la URL HTTPS y la clave privada del procesador de Haro.');
        }
        $response = Http::acceptJson()->withToken($token)->withoutRedirecting()
            ->connectTimeout(6)->timeout(85)->post($url.'/api/kling/worker', $data);
        if (! $response->ok() || ! is_array($response->json())) {
            throw new RuntimeException('El administrador de Haro no pudo atender la solicitud.');
        }

        return $response->json();
    }

    public function run(): void
    {
        $job = $this->exchange(['action' => 'next']);
        if (! $job) {
            return;
        }
        $reference = $job['reference'] ?? '';
        if (! Str::isUuid($reference) || ! is_int($job['auto'] ?? null)) {
            throw new RuntimeException('El pedido de Haro no es válido.');
        }
        $key = ['auto' => $job['auto'], 'reference' => $reference];
        $id = $job['task_id'] ?? null;
        $status = 'unknown';
        $url = null;
        if (isset($job['prompt'])) {
            $temp = Storage::disk('local')->path("kling/{$reference}.jpg");
            try {
                if (filled(config('services.kling.worker_url'))) {
                    File::ensureDirectoryExists(dirname($temp));
                    $bytes = base64_decode($job['image'] ?? '', true);
                    if (! $bytes || strlen($bytes) > 30 * 1024 * 1024 || ! in_array(@getimagesizefromstring($bytes)[2] ?? null, [IMAGETYPE_JPEG, IMAGETYPE_PNG], true)) {
                        throw new RuntimeException('Referencia de Haro no válida.');
                    }
                    if ($job['type'] === 'png') {
                        $temp = Storage::disk('local')->path("kling/{$reference}.png");
                    }
                    File::put($temp, $bytes);
                    $job['file'] = $temp;
                }
                if (! ($this->exchange($key + ['action' => 'reserve'])['ok'] ?? false)) {
                    return;
                }
                $id = $this->cli->submit([
                    'image' => $job['file'], 'prompt' => $job['prompt'], 'multiple' => $job['multiple'] ?? false,
                ], $reference);
                $status = $id ? 'submitted' : 'unknown';
            } catch (ValidationException) {
                $status = 'rejected';
            } catch (Throwable $error) {
                logger()->warning('Envío de Kling sin confirmar.', ['error' => $error::class]);
            } finally {
                File::delete($temp);
            }
        } else {
            $id ??= $this->cli->recover($reference);
            if ($id) {
                $result = $this->cli->task($id);
                $status = $result['status'] ?? 'unknown';
                $url = $result['outputs'][0]['url'] ?? null;
            }
        }

        $report = $this->exchange($key + ['action' => 'report', 'task_id' => $id, 'status' => $status, 'url' => $url]);
        if (($report['ok'] ?? false) && $id) {
            File::delete($this->cli->receipt($reference));
        }
    }
}
