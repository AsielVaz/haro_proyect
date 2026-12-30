@props(['image' => null, 'first' => true])
<article class="cover-card" data-gallery-video data-media-id="{{ $image?->id }}">
    <div class="cover-card__photo">
        <video class="size-full bg-slate-950 object-contain" controls playsinline preload="none"
               @if($image) src="{{ $image->url }}" @endif aria-label="Video #{{ $image?->id }}"></video>
    </div>
    <div class="cover-card__body">
        <div class="cover-card__meta">
            <span>Video #{{ $image?->id }}</span>
            <button type="button" class="media-delete" data-media-delete aria-label="Eliminar video #{{ $image?->id }}"><x-icon name="trash" /> Eliminar</button>
        </div>
        <span class="cover-card__active">{{ $first ? 'Primero en la ficha' : 'Video de la unidad' }}</span>
    </div>
</article>
