@props(['required' => false])
@use('App\Services\AutoMedia')
<p id="upload-help" class="mb-4 text-sm leading-6 text-slate-600">
    Fotos JPG, PNG o WebP de hasta {{ AutoMedia::PHOTO_MB }} MB y videos MP4 o WebM de hasta {{ AutoMedia::VIDEO_MB }} MB.
    Puedes elegir hasta {{ AutoMedia::MAX_FILES }} archivos. Los videos aparecen primero en la ficha pública.
</p>
<div class="upload-zone flex flex-col gap-3 sm:flex-row">
    <input type="file" name="imagenes[]" multiple @required($required) accept="{{ implode(',', array_keys(AutoMedia::TYPES)) }}"
        aria-label="Fotos y videos para subir" aria-describedby="upload-help" class="field min-w-0 flex-1"
        data-upload-input data-max-files="{{ AutoMedia::MAX_FILES }}" data-photo-mb="{{ AutoMedia::PHOTO_MB }}" data-video-mb="{{ AutoMedia::VIDEO_MB }}">
    {{ $slot }}
</div>
<p data-upload-status class="mt-3 text-sm text-slate-600" aria-live="polite"></p>
<div data-upload-preview class="upload-preview"></div>
