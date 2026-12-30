@inject('kling', 'App\Services\KlingCli')
@php($tomas = $auto->imagenes->filter->klingPhoto())
@php($desktop = $kling->desktop())
@php($autorizado = (!$desktop && !$kling->enabled()) || $kling->authorized((int) session('haro_admin.id')))
@if($autorizado || $videoPendiente)
<section class="panel promo-video" aria-labelledby="promo-title" data-promo
         data-start="{{ route('autos.video.store', $auto) }}"
         data-refresh="{{ route('autos.video.refresh', $auto) }}"
         @if($desktop) data-desktop="{{ route('autos.video.desktop', $auto) }}" @endif
         data-locked="{{ (int) ($auto->vendido || !$autorizado) }}"
         data-pending="{{ (int) $videoPendiente }}">
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="cover-library__heading">
            <span class="cover-library__icon"><x-icon name="video" /></span>
            <div>
                <h3 class="text-lg font-bold tracking-tight text-slate-900" id="promo-title">Video promocional</h3>
                <p class="text-sm text-slate-600">Kling 4.5 Preview · 10 s · 480p</p>
            </div>
        </div>
        <button type="button" class="btn-secondary" data-choose aria-haspopup="dialog" @disabled($tomas->isEmpty() || $auto->vendido || $videoPendiente || !$autorizado)>
            <x-icon name="image" /> Seleccionar tomas
        </button>
    </div>
    @if($tomas->isEmpty())
        <p class="mt-3 text-sm text-slate-600">Guarda al menos una foto JPG o PNG en esta unidad para crear un video.</p>
    @endif
    <div class="promo-status" role="status" data-progress @if(!$videoPendiente) hidden @endif>
        <span data-message>Consultando el estado del video…</span>
        <progress aria-label="Generación del video"></progress>
    </div>
    @if($desktop && $autorizado)
        <div data-device-actions class="mt-3 flex flex-wrap items-center gap-3" hidden>
            <button class="btn-secondary" type="button" data-reopen hidden>Volver a abrir Kling</button>
            <button class="min-h-11 px-2 text-sm font-semibold text-slate-700 underline" type="button" data-cancel hidden>Cancelar pedido</button>
        </div>
        <details class="mt-3 border-t border-slate-200 pt-2 text-sm text-slate-600">
            <summary class="cursor-pointer py-2 font-semibold text-slate-700">Instalar Haro Kling en este equipo</summary>
            <p class="mt-1">Se instala una vez por computadora. Necesitas <a class="font-semibold underline" href="https://nodejs.org/es/download" target="_blank" rel="noopener noreferrer">Node.js 20 o posterior</a> con npm.</p>
            <ol class="mt-2 list-decimal space-y-2 pl-5">
                <li><a class="font-semibold text-red-700 underline" href="{{ route('kling.download') }}" download>Descarga el conector</a> para Windows, macOS o Linux.</li>
                <li>Abre una terminal en la carpeta de descarga y ejecuta <code class="select-all break-words font-semibold text-slate-900">node haro-kling.cjs instalar</code>.</li>
                <li>Selecciona las tomas y permite abrir Haro Kling. Si hace falta, inicia sesión en el navegador. Mantén abierta la terminal hasta que se guarde el video.</li>
            </ol>
        </details>
    @endif
    <dialog class="promo-dialog" aria-labelledby="shots-title" aria-describedby="shots-help">
        <div class="flex items-center justify-between gap-3 px-5 pt-4">
            <div>
                <p class="eyebrow">Video promocional</p>
                <h3 id="shots-title" class="text-xl font-bold text-slate-900">Seleccionar tomas</h3>
            </div>
            <button type="button" class="icon-button text-2xl" data-close aria-label="Cerrar selector">×</button>
        </div>
        <p id="shots-help" class="px-5 py-3 text-sm text-slate-600">Elige entre 1 y 6 fotos en el orden que prefieras. Toca una foto marcada para quitarla.</p>
        <div class="promo-grid">
            @foreach($tomas as $toma)
                <button type="button" class="promo-shot" data-shot="{{ $toma->id }}" aria-pressed="false" aria-label="Foto {{ $loop->iteration }}">
                    <img src="{{ $toma->url }}" loading="lazy" decoding="async" alt="">
                    <span aria-hidden="true"></span>
                </button>
            @endforeach
        </div>
        <div class="border-t border-slate-200 p-5">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <strong class="text-sm" aria-live="polite" data-count>0 de 6 tomas</strong>
                <button type="button" class="btn-primary" data-generate disabled><x-icon name="video" /> {{ $desktop ? 'Abrir Kling' : 'Generar video' }}</button>
            </div>
            <p class="mt-3 text-xs leading-5 text-slate-600">Kling 4.5 Preview · 10 s · 480p · Horizontal. {{ $desktop ? 'Confirma en esta computadora para usar los créditos de tu cuenta de Kling.' : ($kling->enabled() ? 'Usa créditos de la cuenta de Kling conectada al procesador.' : 'Consume saldo de la API.') }} El video se guardará al inicio de la galería.</p>
            @if(!$autorizado || $auto->vendido)
                <p class="mt-2 text-sm text-amber-900" data-no-key>La generación está deshabilitada para esta unidad o usuario.</p>
            @elseif(!$desktop && !$kling->enabled() && blank(config('services.kling.key')))
                <p class="mt-2 text-sm text-amber-900" data-no-key>Falta configurar KLING_API_KEY en el servidor.</p>
            @endif
            <p class="mt-2 text-sm text-red-700" role="alert" data-problem hidden></p>
        </div>
    </dialog>
    <template data-result><x-auto-video /></template>
</section>
@endif
