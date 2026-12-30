const promo = document.querySelector('[data-promo]');

if (promo) {
    const dialog = promo.querySelector('dialog');
    const choose = promo.querySelector('[data-choose]');
    const submit = promo.querySelector('[data-generate]');
    const problem = promo.querySelector('[data-problem]');
    const progress = promo.querySelector('[data-progress]');
    const actions = promo.querySelector('[data-device-actions]');
    const reopen = promo.querySelector('[data-reopen]');
    const cancel = promo.querySelector('[data-cancel]');
    let reference;
    const shots = [...dialog.querySelectorAll('[data-shot]')];
    const selected = [];
    let sending = false;
    let timer;

    function updateShots() {
        shots.forEach((button, index) => {
            const order = selected.indexOf(button) + 1;
            button.disabled = sending || button.hasAttribute('data-missing') || (!order && selected.length >= 6);
            button.setAttribute('aria-pressed', String(order > 0));
            const detail = button.hasAttribute('data-missing') ? ', no disponible' : (order ? ', toma ' + order : '');
            button.setAttribute('aria-label', 'Foto ' + (index + 1) + detail);
            button.querySelector('span').textContent = order || '';
        });
        dialog.querySelector('[data-count]').textContent = selected.length + ' de 6 tomas';
        submit.disabled = sending || !selected.length || !!dialog.querySelector('[data-no-key]');
    }

    choose.addEventListener('click', () => dialog.showModal());
    dialog.querySelector('[data-close]').addEventListener('click', () => dialog.close());
    for (const button of shots) {
        const photo = button.querySelector('img');
        const unavailable = () => {
            button.dataset.missing = '';
            photo.replaceWith('Foto no disponible');
            const index = selected.indexOf(button);
            if (index >= 0) selected.splice(index, 1);
            updateShots();
        };
        photo.addEventListener('error', unavailable, { once: true });
        if (photo.complete && !photo.naturalWidth) unavailable();
        button.addEventListener('click', () => {
            const index = selected.indexOf(button);
            if (index >= 0) selected.splice(index, 1);
            else if (selected.length < 6) selected.push(button);
            problem.hidden = true;
            updateShots();
        });
    }

    function showVideo(video) {
        const gallery = document.querySelector('.cover-library__grid');
        if (!gallery || gallery.querySelector('[data-media-id="' + video.id + '"]')) return;
        const card = promo.querySelector('[data-result]').content.firstElementChild.cloneNode(true);
        card.dataset.mediaId = video.id;
        card.querySelector('[data-media-delete]').setAttribute('aria-label', 'Eliminar video #' + video.id);
        const player = card.querySelector('video');
        player.preload = 'metadata';
        player.src = video.url;
        player.setAttribute('aria-label', 'Video #' + video.id);
        card.querySelector('.cover-card__meta span').textContent = 'Video #' + video.id;
        const previous = gallery.querySelector('[data-gallery-video] .cover-card__active');
        if (previous) previous.textContent = 'Video de la unidad';
        gallery.prepend(card);
        document.querySelector('.cover-library__description').hidden = false;
        document.querySelector('[data-media-feedback]').textContent = '';
        const count = gallery.children.length;
        document.querySelector('.cover-library__total').textContent = count + (count === 1 ? ' archivo' : ' archivos');
    }

    document.addEventListener('haro:media-removed', ({detail:id}) => {
        const index = shots.findIndex(button => button.dataset.shot === id);
        if (index >= 0) {
            const [removed] = shots.splice(index, 1);
            const order = selected.indexOf(removed);
            if (order >= 0) selected.splice(order, 1);
            removed.remove();
            updateShots();
            if (!shots.length) {
                choose.disabled = true;
                promo.querySelector('[data-no-photos]').hidden = false;
            }
        }
        if (progress.dataset.videoId === id) progress.hidden = true;
    });

    function display(state, message, result = {}) {
        progress.dataset.videoId = result.video?.id ?? '';
        progress.hidden = false;
        progress.dataset.state = state;
        progress.querySelector('[data-message]').textContent = message;
        progress.querySelector('progress').hidden = state !== 'procesando';
        choose.disabled = state === 'procesando' || !shots.length || promo.dataset.locked === '1';
        if (actions) {
            reference = result.reference;
            reopen.hidden = !result.reopen;
            cancel.hidden = !result.cancel;
            actions.hidden = !result.reopen && !result.cancel;
        }
        if (state === 'procesando') timer = window.setTimeout(() => request(false), result.cancel ? 4000 : 11000);
    }

    async function request(start, action = null) {
        if (sending) return;
        clearTimeout(timer);
        sending = true;
        choose.disabled = true;
        if (actions) reopen.disabled = cancel.disabled = true;
        if (start) {
            problem.hidden = true;
            updateShots();
            dialog.close();
            progress.hidden = false;
            progress.dataset.state = 'procesando';
            progress.querySelector('[data-message]').textContent = promo.dataset.desktop ? 'Preparando el enlace a Kling…' : 'Enviando tomas a Kling…';
            progress.querySelector('progress').hidden = false;
        }
        try {
            const url = action ? promo.dataset.desktop : start ? promo.dataset.start : promo.dataset.refresh;
            const data = action ? { action, reference } : start ? { tomas: selected.map(button => Number(button.dataset.shot)) } : {};
            const response = await fetch(url, {
                method: 'POST',
                headers: {
                    Accept: 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                },
                body: JSON.stringify(data),
            });
            if (response.redirected || [401, 419].includes(response.status)) {
                display('error', 'Tu sesión caducó. Vuelve a iniciar sesión para consultar el video.');
                return;
            }
            if (response.status === 403) {
                display('error', 'Tu usuario no tiene permiso para gestionar este pedido de Kling.');
                return;
            }
            if (response.status === 429) {
                display('error', 'Demasiadas solicitudes. Espera un minuto antes de continuar.');
                return;
            }
            if (response.status === 422) {
                const error = await response.json();
                problem.textContent = error.message;
                problem.hidden = false;
                display('error', error.message);
                if (start) dialog.showModal();
                return;
            }
            if (!response.ok) throw new Error();
            const result = await response.json();
            if (result.estado === 'listo') {
                showVideo(result.video);
                selected.length = 0;
            }
            display(result.estado, result.mensaje, result);
            if ((start || action === 'open') && /^harokling:\/\/video\/(web|local)\/\d+\/[a-f0-9-]{36}\/[a-f0-9]{64}$/.test(result.open)) {
                window.location.assign(result.open);
            }
        } catch {
            display('procesando', 'Se interrumpió la conexión. Volveremos a consultar el estado sin generar otro video.');
        } finally {
            sending = false;
            if (actions) reopen.disabled = cancel.disabled = false;
            updateShots();
        }
    }

    submit.addEventListener('click', () => request(true));
    reopen?.addEventListener('click', () => request(false, 'open'));
    cancel?.addEventListener('click', () => request(false, 'cancel'));
    if (promo.dataset.pending === '1') request(false);
}
