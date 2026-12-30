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
                <p class="text-sm text-slate-600">Kling 4.5 Preview · {{ $desktop ? '9 s finales' : '10 s' }} · 480p</p>
            </div>
        </div>
        <button type="button" class="btn-secondary" data-choose aria-haspopup="dialog" @disabled($tomas->isEmpty() || $auto->vendido || $videoPendiente || !$autorizado)>
            <x-icon name="image" /> Seleccionar tomas
        </button>
    </div>
    <p class="mt-3 text-sm text-slate-600" data-no-photos @if($tomas->isNotEmpty()) hidden @endif>Guarda al menos una foto JPG o PNG en esta unidad para crear un video.</p>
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
            <p class="mt-1">Elige tu sistema. El instalador descarga todo lo necesario una sola vez por equipo.</p>
            <div class="my-3 grid gap-3 sm:grid-cols-2">
                <div>
                    <a class="btn-secondary w-full sm:w-auto" href="{{ route('kling.installer', 'windows') }}" download>
                        <svg aria-hidden="true" viewBox="0 0 20 20" class="size-4" fill="currentColor"><path d="M1 3.4 8.7 2.3v7H1zm8.9-1.3L19 1v8.3H9.9zM1 10.5h7.7v7L1 16.4zm8.9 0H19V19l-9.1-1.3z"/></svg>
                        Descargar para Windows
                    </a>
                    <p class="mt-2 text-xs leading-5">Abre el archivo .exe y pulsa <strong>Instalar</strong>.</p>
                </div>
                <div>
                    <a class="btn-secondary w-full sm:w-auto" href="{{ route('kling.installer', 'mac') }}" download>
                        <svg aria-hidden="true" viewBox="0 0 20 20" class="size-4" fill="currentColor"><path d="M13.7.8c0 2.2-1.6 4.1-3.7 4.2C9.8 3 11.7 1 13.7.8ZM17 7a4.2 4.2 0 0 0-1.9 3.5c0 1.9 1 3.1 2.5 3.7-.7 2.1-2.4 5-4.1 5-1.2 0-1.8-.8-3.4-.8-1.5 0-2.3.8-3.4.8-2.1 0-5-4.9-5-8.5 0-3.2 2.1-5.5 4.9-5.5 1.4 0 2.6 1 3.5 1 1 0 2.3-1.1 4-1.1A4.3 4.3 0 0 1 17 7Z"/></svg>
                        Descargar para macOS
                    </a>
                    <p class="mt-2 text-xs leading-5">Descomprime el .zip, mueve Haro Kling a Aplicaciones y abre la app para instalar.</p>
                </div>
            </div>
            <p>Vuelve aquí, selecciona las tomas y permite abrir Haro Kling. Podrás iniciar sesión y confirmar el uso de créditos en ese equipo.</p>
            <details class="mt-2 text-xs">
                <summary class="cursor-pointer py-2 font-semibold">Instalación manual para Linux</summary>
                <p>Con Node.js 20 o posterior y npm, <a class="font-semibold text-red-700 underline" href="{{ route('kling.download') }}" download>descarga el conector</a> y ejecuta <code class="select-all break-words">node haro-kling.cjs instalar</code> en la carpeta de descarga.</p>
            </details>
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
            <p class="mt-3 text-xs leading-5 text-slate-600">
                Kling 4.5 Preview · 10 s · 480p · Horizontal.
                @if($desktop)
                    Confirma en esta computadora el uso de créditos. Haro quitará el primer segundo y guardará los 9 s restantes al inicio de la galería.
                @else
                    {{ $kling->enabled() ? 'Usa créditos de la cuenta de Kling conectada al procesador.' : 'Consume saldo de la API.' }} El video se guardará al inicio de la galería.
                @endif
            </p>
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
