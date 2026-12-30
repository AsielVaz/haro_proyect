<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\AutoController;
use App\Http\Controllers\CatalogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GaleriaController;
use App\Http\Controllers\OperacionController;
use App\Http\Controllers\VideoAutoController;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

Route::middleware('guest')->group(function (): void {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->name('login.store');
});

Route::middleware('haro.auth')->group(function (): void {
    Route::get('/kling/instalador/{platform}', function (string $platform): BinaryFileResponse {
        $file = match ($platform) {
            'windows' => 'HaroKling-Setup.exe',
            'mac' => 'HaroKling-macOS.zip',
        };

        return response()->download(resource_path($file), $file, [
            'Content-Type' => $platform === 'mac' ? 'application/zip' : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    })->whereIn('platform', ['windows', 'mac'])->name('kling.installer');

    Route::get('/kling/conector', fn (): BinaryFileResponse => response()->download(
        resource_path('js/haro-kling.cjs'), 'haro-kling.cjs', ['Content-Type' => 'application/octet-stream', 'X-Content-Type-Options' => 'nosniff']
    ))->name('kling.download');
    // El servidor de desarrollo solo sirve public/. La galería se comparte con el sitio principal.
    if (app()->environment('local', 'testing')) {
        Route::get('/cat_autos_img/{name}', function (string $name): BinaryFileResponse {
            $path = Storage::disk('autos')->path($name);
            abort_unless(is_file($path) && ! is_link($path), 404);

            return response()->file($path, ['X-Content-Type-Options' => 'nosniff']);
        })->where('name', '[a-zA-Z0-9_-]+\.(?i:jpe?g|png|webp|mp4|webm)')->name('autos.media.local');
    }

    Route::get('/', DashboardController::class)->name('dashboard');
    Route::post('/logout', [AuthController::class, 'destroy'])->name('logout');
    Route::resource('autos', AutoController::class);
    Route::patch('/autos/{auto}/pausa', [AutoController::class, 'togglePause'])->name('autos.pause');
    Route::patch('/autos/{auto}/banner', [AutoController::class, 'toggleBanner'])->name('autos.banner');
    Route::patch('/autos/{auto}/renovar', [AutoController::class, 'renew'])->name('autos.renew');
    Route::patch('/autos/{auto}/recuperar', [AutoController::class, 'restore'])->name('autos.restore');
    Route::get('/autos/{auto}/qr', [AutoController::class, 'qr'])->name('autos.qr');
    Route::post('/autos/{auto}/video', [VideoAutoController::class, 'store'])->middleware('throttle:6,1')->name('autos.video.store');
    Route::post('/autos/{auto}/video/estado', [VideoAutoController::class, 'refresh'])->name('autos.video.refresh');
    Route::post('/autos/{auto}/video/equipo', [VideoAutoController::class, 'desktop'])->middleware('throttle:12,1')->name('autos.video.desktop');
    Route::patch('/autos/{auto}/portada/{imagen}', [AutoController::class, 'setCover'])->name('autos.cover');
    Route::delete('/autos/{auto}/archivos/{imagen}', [AutoController::class, 'destroyMedia'])->whereNumber('imagen')->name('autos.media.destroy');

    Route::get('/galeria', [GaleriaController::class, 'index'])->name('galeria.index');
    Route::post('/galeria', [GaleriaController::class, 'store'])->name('galeria.store');
    Route::patch('/galeria/asignaciones', [GaleriaController::class, 'assignBatch'])->name('galeria.assign-batch');
    Route::patch('/galeria/{imagen}/asignar', [GaleriaController::class, 'assign'])->name('galeria.assign');
    Route::delete('/galeria/{imagen}', [GaleriaController::class, 'destroy'])->name('galeria.destroy');

    Route::get('/catalogos', [CatalogoController::class, 'index'])->name('catalogos.index');
    Route::post('/catalogos/marcas', [CatalogoController::class, 'storeMarca'])->name('marcas.store');
    Route::delete('/catalogos/marcas/{marca}', [CatalogoController::class, 'destroyMarca'])->name('marcas.destroy');
    Route::post('/catalogos/modelos', [CatalogoController::class, 'storeModelo'])->name('modelos.store');
    Route::delete('/catalogos/modelos/{modelo}', [CatalogoController::class, 'destroyModelo'])->name('modelos.destroy');

    Route::get('/operaciones/{seccion}', [OperacionController::class, 'index'])->whereIn('seccion', ['clientes', 'ventas', 'pagos', 'almacenes', 'car-hunter', 'usuarios'])->name('operaciones.index');
    Route::post('/operaciones/{seccion}', [OperacionController::class, 'store'])->whereIn('seccion', ['clientes', 'ventas', 'pagos', 'almacenes', 'car-hunter', 'usuarios'])->name('operaciones.store');
    Route::patch('/operaciones/pagos/{pago}/aprobar', [OperacionController::class, 'approvePayment'])->name('pagos.approve');
    Route::patch('/operaciones/{seccion}/{registro}', [OperacionController::class, 'update'])->whereIn('seccion', ['clientes', 'almacenes', 'usuarios'])->whereNumber('registro')->name('operaciones.update');
    Route::delete('/operaciones/{seccion}/{registro}', [OperacionController::class, 'destroy'])->whereIn('seccion', ['clientes', 'almacenes', 'usuarios'])->whereNumber('registro')->name('operaciones.destroy');
});
