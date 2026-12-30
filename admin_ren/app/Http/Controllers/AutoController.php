<?php

namespace App\Http\Controllers;

use App\Http\Requests\AutoRequest;
use App\Models\Almacen;
use App\Models\Auto;
use App\Models\ClienteBanca;
use App\Models\Imagen;
use App\Models\Interior;
use App\Models\Marca;
use App\Models\Modelo;
use App\Models\Transmision;
use App\Services\AutoMedia;
use App\Services\AutoQrLabelService;
use App\Services\VideoAutoService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class AutoController extends Controller
{
    public function __construct(private AutoMedia $media) {}

    /**
     * Display a listing of the resource.
     */
    public function index(Request $request): View
    {
        $autos = Auto::with(['marca:id,marca', 'modelo:id,modelo', 'imagenes:id,id_auto,url', 'almacen:id,des_gen'])
            ->when($request->string('q')->isNotEmpty(), function (Builder $query) use ($request): void {
                $term = '%'.$request->string('q')->toString().'%';
                $query->where(fn (Builder $sub) => $sub->where('descripcion', 'like', $term)->orWhere('anio', 'like', $term)->orWhereHas('marca', fn (Builder $brand) => $brand->where('marca', 'like', $term))->orWhereHas('modelo', fn (Builder $model) => $model->where('modelo', 'like', $term)));
            })
            ->when($request->filled('estado'), fn (Builder $query) => match ($request->string('estado')->toString()) {
                'vendidos' => $query->where('vendido', 1), 'consignacion' => $query->where('vendido', 0)->where('consig', 1), 'pausados' => $query->where('vendido', 0)->where('pausado', 1), default => $query->where('vendido', 0)
            })
            ->when(! $request->filled('estado'), fn (Builder $query) => $query->where('vendido', 0))
            ->orderByDesc('id')->paginate(30)->withQueryString();

        return view('autos.index', compact('autos'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(): View
    {
        return view('autos.form', $this->formData());
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(AutoRequest $request): RedirectResponse
    {
        $auto = DB::transaction(function () use ($request): Auto {
            $data = $this->normalizedData($request);
            $data += ['en_banner' => 0, 'pausado' => 0, 'imagen' => '', 'kilometragePermitido' => 0, 'fecha_subido' => now()->toDateString(), 'vendido' => 0, 'fecha_venta' => '1970-01-01 00:00:00', 'notificado' => 0, 'almacen_verificado' => 0];
            $auto = Auto::create($data);
            $this->assignMedia($auto, $request);

            return $auto;
        });

        return redirect()->route('autos.edit', $auto)->with('success', 'Auto registrado correctamente.');
    }

    /**
     * Display the specified resource.
     */
    public function show(Auto $auto): RedirectResponse
    {
        return redirect()->route('autos.edit', $auto);
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(Auto $auto, VideoAutoService $videos): View
    {
        return view('autos.form', $this->formData($auto) + ['videoPendiente' => $videos->pending($auto->id)]);
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(AutoRequest $request, Auto $auto): RedirectResponse
    {
        DB::transaction(function () use ($request, $auto): void {
            $auto->update($this->normalizedData($request));
            $this->assignMedia($auto, $request);
            DB::table('log_cambio_auto')->insert(['id_auto' => $auto->id, 'ip' => mb_substr((string) $request->ip(), 0, 20), 'mensaje' => "El auto con id {$auto->id} fue actualizado desde Laravel", 'ultima_act' => now(), 'id_usuario' => session('haro_admin.id')]);
        });

        return back()->with('success', 'Cambios guardados.');
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(Auto $auto): RedirectResponse
    {
        DB::transaction(function () use ($auto): void {
            $snapshot = Arr::except($auto->getAttributes(), ['id', 'fecha_subido', 'consig', 'vendido', 'fecha_venta', 'notificado', 'fecha_cap', 'id_almacen', 'almacen_verificado']);
            $snapshot['id_previo'] = $auto->id;
            $snapshot['fecha_eliminacion'] = now();
            DB::table('autohistorico')->insert($snapshot);
            $auto->update(['vendido' => 1, 'fecha_venta' => now(), 'en_banner' => 0, 'pausado' => 1, 'consig' => 0]);
        });

        return redirect()->route('autos.index')->with('success', 'Auto movido a vendidos.');
    }

    public function togglePause(Auto $auto): RedirectResponse
    {
        $auto->update(['pausado' => ! $auto->pausado]);

        return back()->with('success', 'Estado actualizado.');
    }

    public function toggleBanner(Auto $auto): RedirectResponse
    {
        if ($auto->vendido || $auto->pausado) {
            return back()->with('error', 'Un auto vendido u oculto no puede mostrarse en el banner.');
        }

        $auto->update(['en_banner' => ! $auto->en_banner]);

        return back()->with('success', $auto->en_banner ? 'Auto agregado al banner principal.' : 'Auto retirado del banner principal.');
    }

    public function renew(Auto $auto): RedirectResponse
    {
        if ($auto->vendido) {
            return back()->with('error', 'No se puede renovar una unidad vendida.');
        }

        $newId = DB::transaction(function () use ($auto): int {
            $highestId = DB::table('auto')->orderByDesc('id')->lockForUpdate()->value('id');
            $nextId = ((int) $highestId) + 1;
            DB::table('auto')->where('id', $auto->id)->update(['id' => $nextId, 'notificado' => 0, 'fecha_subido' => now()->toDateString()]);
            DB::table('imagen')->where('id_auto', $auto->id)->update(['id_auto' => $nextId]);
            DB::table('log_cambio_auto')->where('id_auto', $auto->id)->update(['id_auto' => $nextId]);

            return $nextId;
        });

        return redirect()->route('autos.edit', $newId)->with('success', "Unidad renovada correctamente. Su nuevo folio es #{$newId}.");
    }

    public function restore(Auto $auto): RedirectResponse
    {
        if (! $auto->vendido) {
            return back()->with('warning', 'La unidad ya se encuentra activa.');
        }

        DB::transaction(function () use ($auto): void {
            $auto->update(['vendido' => 0, 'fecha_venta' => '1970-01-01 00:00:00', 'pausado' => 1, 'en_banner' => 0]);
            DB::table('autohistorico')->where('id_previo', $auto->id)->delete();
        });

        return redirect()->route('autos.index', ['estado' => 'pausados'])->with('success', 'Auto recuperado. Quedó oculto hasta que decidas publicarlo nuevamente.');
    }

    public function qr(Auto $auto, AutoQrLabelService $label): Response
    {
        $png = $label->generate($auto);

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="etiqueta-qr-auto-'.$auto->id.'.png"',
            'Content-Length' => (string) strlen($png),
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    public function setCover(Auto $auto, Imagen $imagen): RedirectResponse
    {
        DB::transaction(function () use ($auto, $imagen): void {
            $unit = Auto::lockForUpdate()->findOrFail($auto->id);
            $photo = $unit->imagenes()->lockForUpdate()->find($imagen->id);
            abort_unless($photo && ! $photo->isVideo(), 422);
            $unit->update(['imagen' => $photo->url]);
        });

        return back()->with('success', 'Portada actualizada.');
    }

    public function destroyMedia(Auto $auto, Imagen $imagen): JsonResponse
    {
        $replacement = $this->media->remove($imagen, $auto);

        return response()->json(['deleted' => $imagen->id, 'cover' => $replacement]);
    }

    private function formData(?Auto $auto = null): array
    {
        if ($auto) {
            $auto->load(['imagenes' => fn ($query) => $query->orderBy('id'), 'marca', 'modelo']);
            $auto->setRelation('imagenes', $auto->imagenes
                ->sortByDesc(fn (Imagen $item) => $item->isVideo() ? $item->id : 0)->values());
        }

        return ['auto' => $auto, 'marcas' => Marca::orderBy('marca')->get(), 'modelos' => Modelo::orderBy('modelo')->get(), 'transmisiones' => Transmision::orderBy('transmision')->get(), 'interiores' => Interior::orderBy('interior')->get(), 'clientes' => ClienteBanca::orderBy('nombre')->get(), 'almacenes' => Almacen::orderBy('des_gen')->get(), 'galeria' => Imagen::where('id_auto', 0)->orderByDesc('id')->limit(80)->get()];
    }

    private function normalizedData(AutoRequest $request): array
    {
        $data = Arr::except($request->validated(), ['gallery_images', 'imagenes', 'consig']);
        $data['consig'] = $request->boolean('consig');

        return $data;
    }

    private function assignMedia(Auto $auto, AutoRequest $request): void
    {
        $imageIds = $request->validated('gallery_images') ?? [];
        $uploads = $request->validated('imagenes', []);
        if ($imageIds === [] && $uploads === []) {
            return;
        }
        if ($imageIds !== []) {
            Imagen::whereIn('id', $imageIds)->where('id_auto', 0)->update(['id_auto' => $auto->id]);
        }
        $this->media->store($uploads, $auto->id);
        if (empty($auto->imagen)) {
            $photo = $auto->imagenes()->orderBy('id')->get(['url'])->reject->isVideo()->first();
            if ($photo) {
                $auto->update(['imagen' => $photo->url]);
            }
        }
    }
}
