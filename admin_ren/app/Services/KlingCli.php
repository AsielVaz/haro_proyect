<?php

namespace App\Services;

use Illuminate\Contracts\Process\ProcessResult;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class KlingCli
{
    private const MODEL = 'kling-video-v4_5_preview';

    public function enabled(): bool
    {
        return config('services.kling.driver') === 'cli';
    }

    public function desktop(): bool
    {
        return config('services.kling.driver') === 'desktop';
    }

    public function authorized(int $userId): bool
    {
        $users = config('services.kling.cli_users');

        return $userId > 0 && (($this->desktop() && $users === ['']) || in_array((string) $userId, $users, true));
    }

    private function run(array $arguments, int $timeout, array $environment = []): ProcessResult
    {
        $script = config('services.kling.cli_script');
        if (! $script && PHP_OS_FAMILY === 'Windows') {
            $script = getenv('APPDATA').'/npm/node_modules/@klingai/cli-global/dist/cli.js';
        }
        $command = $script ? [config('services.kling.node'), $script] : ['kling'];

        return Process::timeout($timeout)->env($environment)->run([...$command, ...$arguments, '--quiet']);
    }

    public function check(): bool
    {
        $result = $this->run(['who_am_i', '--tools', 'image_to_video'], 25);
        $data = json_decode($result->output(), true);
        $models = $data['body']['availableModels']['image_to_video']['models'] ?? [];

        $model = collect($models)->firstWhere('model', self::MODEL);
        $options = array_column($model['arguments'] ?? [], 'allowedValues', 'name');

        return $result->successful() && ($data['ok'] ?? false)
            && in_array('480p', $options['resolution'] ?? [], true)
            && in_array('10', $options['duration'] ?? [], true)
            && in_array('16:9', $options['aspect_ratio'] ?? [], true);
    }

    public function receipt(string $reference): string
    {
        return Storage::disk('local')->path("kling/{$reference}.receipt");
    }

    public function recover(string $reference): ?string
    {
        $path = $this->receipt($reference);

        return is_file($path) ? (File::json($path)['generationId'] ?? null) : null;
    }

    /** @param array{image: string, prompt: string, multiple: bool} $input */
    public function submit(array $input, string $reference): ?string
    {
        $args = [
            'image_to_video', '--model', self::MODEL, '--image', $input['image'],
            '--duration', '10', '--resolution', '480p', '--aspect_ratio', '16:9', '--imageCount', '1',
            '--prompt', $input['prompt'],
        ];
        if ($input['multiple']) {
            array_push($args, '--workflowSource', 'kling-45-preview-multi-image-ref-video-m-kling');
        }
        $result = $this->run($args, 150, ['KLING_BATCH_RECEIPT_FILE' => $this->receipt($reference)]);
        $data = json_decode($result->output(), true);
        $body = $data['body'] ?? [];
        $id = $body['generationId'] ?? $body['generation_id'] ?? $this->recover($reference);
        if (is_string($id) && filled($id)) {
            if (! $this->recover($reference)) {
                File::replace($this->receipt($reference), json_encode(['generationId' => $id], JSON_THROW_ON_ERROR));
            }

            return $id;
        }

        if ($result->exitCode() !== 3 && ($data['ok'] ?? null) === false
            && in_array($data['status'] ?? null, [400, 401, 402, 403, 413, 422, 429], true)
            && ($body['status'] ?? '') !== 'submitted' && ($body['creditsConsumed'] ?? $body['credits_consumed'] ?? 0) == 0) {
            throw ValidationException::withMessages(['tomas' => 'Kling rechazó el envío. Revisa la sesión de Kling CLI, los créditos y las fotos.']);
        }

        return null;
    }

    public function task(string $id): ?array
    {
        if (! filled($id) || str_starts_with($id, '-') || strlen($id) > 4096 || preg_match('/\s/', $id)) {
            throw new RuntimeException('Identificador de Kling no válido.');
        }
        $result = $this->run(['query_tasks', $id], 30);
        $response = json_decode($result->output(), true);
        $body = $response['body'] ?? [];
        if (! ($response['ok'] ?? false) || ($body['generationId'] ?? $body['generation_id'] ?? $id) !== $id) {
            return null;
        }

        $status = strtolower($body['status'] ?? '');
        if (in_array($status, ['failed', 'fail', 'cancelled', 'canceled', 'rejected', 'error', 'expired'], true)) {
            return ['status' => 'failed'];
        }
        if (! in_array($status, ['succeed', 'succeeded', 'success', 'completed', 'partial_completed'], true)) {
            return ['status' => 'processing'];
        }

        $work = $body['works'][0] ?? [];
        $url = ($work['urlWithoutWatermark'] ?? null) ?: ($work['url'] ?? null);

        return ['status' => 'succeeded', 'outputs' => [['type' => 'video', 'url' => $url]]];
    }
}
