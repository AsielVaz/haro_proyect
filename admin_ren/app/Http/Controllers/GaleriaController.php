<?php

namespace App\Http\Controllers;

use App\Models\Auto;
use App\Models\Imagen;
use App\Services\AutoMedia;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class GaleriaController extends Controller
{
    public function index(): View
    {
        $imagenes = Imagen::where('id_auto', 0)->orderByDesc('id')->paginate(36);

        return view('galeria.index', ['imagenes' => $imagenes, 'autos' => Auto::with(['marca:id,marca', 'modelo:id,modelo'])->where('vendido', 0)->orderByDesc('id')->get()]);
    }

    public function store(Request $request, AutoMedia $media): RedirectResponse
    {
        $validated = $request->validate(AutoMedia::rules(required: true), AutoMedia::messages());
        DB::transaction(fn () => $media->store($validated['imagenes']));

        return back()->with('success', 'Archivos agregados a la galería.');
    }

    public function assignBatch(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'assignments' => ['required', 'array', 'min:1', 'max:36'],
            'assignments.*' => ['required', 'array:image_id,auto_id'],
            'assignments.*.image_id' => ['required', 'integer', 'distinct'],
            'assignments.*.auto_id' => ['nullable', 'integer'],
        ]);
        $assignments = collect($validated['assignments'])
            ->filter(fn (array $assignment): bool => ! empty($assignment['auto_id']));

        if ($assignments->isEmpty()) {
            throw ValidationException::withMessages(['assignments' => 'Selecciona un auto para al menos un archivo.']);
        }

        DB::transaction(function () use ($assignments): void {
            $autoIds = $assignments->pluck('auto_id')->unique();
            $autos = Auto::whereIn('id', $autoIds)->where('vendido', 0)
                ->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $imagenes = Imagen::whereIn('id', $assignments->pluck('image_id'))
                ->where('id_auto', 0)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ($autos->count() !== $autoIds->count()) {
                throw ValidationException::withMessages(['assignments' => 'Uno de los autos ya no está disponible. Revisa las selecciones antes de guardar.']);
            }
            if ($imagenes->count() !== $assignments->count()) {
                throw ValidationException::withMessages(['assignments' => 'Un archivo ya fue asignado o eliminado. Actualiza la galería y vuelve a seleccionar.']);
            }

            foreach ($assignments as $assignment) {
                $imagen = $imagenes->get($assignment['image_id']);
                $auto = $autos->get($assignment['auto_id']);
                $imagen->update(['id_auto' => $auto->id]);
                if (empty($auto->imagen) && ! $imagen->isVideo()) {
                    $auto->update(['imagen' => $imagen->url]);
                }
            }
        });

        return back()->with('success', 'Archivos asignados correctamente.');
    }

    public function assign(Request $request, Imagen $imagen): RedirectResponse
    {
        $validated = $request->validate(['auto_id' => ['required', 'integer', 'exists:auto,id']]);
        $imagen->update(['id_auto' => $validated['auto_id']]);
        $auto = Auto::findOrFail($validated['auto_id']);
        if (empty($auto->imagen) && ! $imagen->isVideo()) {
            $auto->update(['imagen' => $imagen->url]);
        }

        return back()->with('success', 'Archivo asignado al auto.');
    }

    public function destroy(Imagen $imagen): RedirectResponse
    {
        abort_unless((int) $imagen->id_auto === 0, 422, 'Solo se pueden eliminar archivos sin asignar.');
        $absolutePath = dirname(base_path()).str_replace('/', DIRECTORY_SEPARATOR, $imagen->url);
        $imagen->delete();
        if (is_file($absolutePath)) {
            unlink($absolutePath);
        }

        return back()->with('success', 'Archivo eliminado.');
    }
}
