@extends('layouts.app')
@section('title', 'Galería de autos')
@section('content')
<section class="panel mb-6">
    <div class="panel-heading"><div><p class="eyebrow">Carga múltiple</p><h3>Agregar fotos y videos</h3></div></div>
    <form method="POST" enctype="multipart/form-data" action="{{ route('galeria.store') }}">
        @csrf
        <x-media-upload required><button class="btn-primary">Subir a galería</button></x-media-upload>
    </form>
</section>
<div class="mb-5 flex flex-wrap items-center justify-between gap-3"><div><p class="eyebrow">Banco disponible</p><h3 class="text-xl font-bold">Archivos sin asignar</h3><p class="mt-2 text-sm text-slate-500">Elige un auto para cada foto o video y guarda las asignaciones al terminar.</p></div><span class="badge badge-amber">{{ $imagenes->total() }} DISPONIBLES</span></div>
@if($imagenes->isNotEmpty())
    <form id="gallery-assignments" method="POST" action="{{ route('galeria.assign-batch') }}" data-gallery-assignments data-confirm="Se guardarán los archivos que tengan un auto seleccionado. Los demás seguirán sin asignar." data-confirm-title="¿Guardar asignaciones?" data-confirm-action="Guardar cambios">
        @csrf
        @method('PATCH')
        <div class="gallery-save-bar">
            <div><strong data-assignment-count aria-live="polite">Selecciona los autos para tus archivos</strong><p>Los cambios se aplican al guardar. Guarda antes de cambiar de página.</p></div>
            <button type="submit" class="btn-primary" data-save-assignments><x-icon name="check" /> Guardar cambios</button>
        </div>
    </form>
@endif
<div class="grid gap-4 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4 2xl:grid-cols-6">
    @forelse($imagenes as $image)
        <article class="gallery-assignment-card overflow-hidden rounded-2xl border border-slate-200 bg-white" data-assignment-card>
            @if($image->isVideo())
                <video controls playsinline preload="none" src="{{ $image->url }}" aria-label="Video de vehículo #{{ $image->id }}" class="aspect-[4/3] w-full bg-slate-950 object-contain"></video>
            @else
                <img loading="lazy" decoding="async" src="{{ $image->url }}" class="aspect-[4/3] w-full object-cover" alt="Fotografía de vehículo #{{ $image->id }}">
            @endif
            <div class="space-y-3 p-3">
                <div class="flex flex-wrap items-center justify-between gap-2"><span class="text-xs font-semibold text-slate-600">{{ $image->isVideo() ? 'Video' : 'Foto' }} #{{ $image->id }}</span><span class="badge badge-amber" data-assignment-pending hidden>Sin guardar</span></div>
                <input type="hidden" form="gallery-assignments" name="assignments[{{ $image->id }}][image_id]" value="{{ $image->id }}">
                <div class="vehicle-picker" data-vehicle-picker>
                    <select id="vehicle-select-{{ $image->id }}" form="gallery-assignments" aria-label="Auto para el archivo #{{ $image->id }}" name="assignments[{{ $image->id }}][auto_id]" class="field text-xs" data-vehicle-select>
                        <option value="">Selecciona un auto</option>
                        @foreach($autos as $auto)<option value="{{ $auto->id }}" @selected(old('assignments.'.$image->id.'.auto_id') == $auto->id)>#{{ $auto->id }} {{ $auto->marca?->marca }} {{ $auto->modelo?->modelo }} · {{ $auto->anio }}</option>@endforeach
                    </select>
                </div>
                <button type="button" class="text-xs font-medium text-slate-500 hover:text-red-700" data-clear-assignment hidden>Quitar selección</button>
                <form method="POST" action="{{ route('galeria.destroy',$image) }}" class="border-t border-slate-100 text-center" data-confirm="Se eliminará de la galería. Esta acción no se puede deshacer." data-confirm-title="¿Eliminar {{ $image->isVideo() ? 'video' : 'foto' }} #{{ $image->id }}?" data-confirm-action="Eliminar" data-confirm-danger>
                    @csrf @method('DELETE')
                    <button type="submit" class="media-delete" aria-label="Eliminar {{ $image->isVideo() ? 'video' : 'foto' }} #{{ $image->id }}"><x-icon name="trash" /> Eliminar</button>
                </form>
            </div>
        </article>
    @empty
        <div class="panel col-span-full py-12 text-center text-slate-500">No hay archivos pendientes de asignar.</div>
    @endforelse
</div>
<div class="mt-8">{{ $imagenes->links() }}</div>
@endsection
