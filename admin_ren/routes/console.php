<?php

use App\Services\KlingCli;
use App\Services\KlingWorker;
use App\Services\VideoAutoService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

Schedule::call(fn (VideoAutoService $videos) => $videos->syncPending())
    ->name('autos:videos-kling')->everyMinute()->withoutOverlapping(15);

Artisan::command('autos:kling {--check} {--watch}', function (KlingCli $cli, KlingWorker $worker): int {
    if (! $cli->enabled() || ($this->option('check') && ! extension_loaded('gd'))) {
        $this->error('Se necesitan KLING_DRIVER=cli y PHP con GD.');

        return 1;
    }
    if ($this->option('check')) {
        if (! $cli->check()) {
            $this->error('No está disponible Kling 4.5 Preview. Revisa la instalación y ejecuta kling login.');

            return 1;
        }
        $this->info('Kling CLI conectado. Kling 4.5 Preview disponible. GD activo.');

        return 0;
    }

    $until = time() + 52;
    do {
        try {
            Cache::lock('kling.cli.sync', 600)->get(fn () => $worker->run());
        } catch (Throwable $error) {
            logger()->warning('No se pudo procesar la cola de Kling.', ['error' => $error::class]);
            $this->error('Error de conexión o configuración del procesador de Kling. Se reanudará en el siguiente ciclo.');

            return 1;
        }
        if (! $this->option('watch') || time() >= $until) {
            break;
        }
        sleep(5);
    } while (true);

    return 0;
})->purpose('Procesar la cola de videos con la sesión local de Kling');

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');
