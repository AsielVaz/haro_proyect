import './auto-video';

const sidebar = document.querySelector('#sidebar');
const overlay = document.querySelector('[data-sidebar-overlay]');
const sidebarToggle = document.querySelector('[data-sidebar-toggle]');
const desktop = window.matchMedia('(min-width: 1024px)');
const main = document.querySelector('#main-content');

const setSidebar = (open, restoreFocus = false) => {
    if (!sidebar) return;
    const mobileOpen = open && !desktop.matches;
    sidebar.classList.toggle('-translate-x-full', !mobileOpen);
    sidebar.inert = !desktop.matches && !mobileOpen;
    overlay?.classList.toggle('hidden', !mobileOpen);
    sidebarToggle?.setAttribute('aria-expanded', String(mobileOpen));
    sidebarToggle?.setAttribute('aria-label', mobileOpen ? 'Cerrar menú' : 'Abrir menú');
    document.body.classList.toggle('menu-open', mobileOpen);
    if (main) main.inert = mobileOpen;
    if (mobileOpen) sidebar.querySelector('[data-sidebar-close]')?.focus();
    else if (restoreFocus) sidebarToggle?.focus();
};
sidebarToggle?.addEventListener('click', () => setSidebar(sidebarToggle.getAttribute('aria-expanded') !== 'true'));
overlay?.addEventListener('click', () => setSidebar(false, true));
document.querySelector('[data-sidebar-close]')?.addEventListener('click', () => setSidebar(false, true));
desktop.addEventListener('change', () => setSidebar(false));
setSidebar(false);
document.addEventListener('keydown', (event) => {
    if (!document.body.classList.contains('menu-open')) return;
    if (event.key === 'Escape') setSidebar(false, true);
    if (event.key !== 'Tab') return;
    const focusable = [...sidebar.querySelectorAll('a[href], button, input, select')].filter(el => !el.disabled && el.getClientRects().length);
    const first = focusable[0];
    const last = focusable.at(-1);
    if (event.shiftKey && document.activeElement === first) { event.preventDefault(); last?.focus(); }
    else if (!event.shiftKey && document.activeElement === last) { event.preventDefault(); first?.focus(); }
});

const dismissAlert = (alert) => {
    if (!alert || alert.classList.contains('is-leaving')) return;
    alert.classList.add('is-leaving');
    window.setTimeout(() => alert.remove(), 450);
};

document.querySelectorAll('[data-liquid-alert]').forEach((alert, index) => {
    window.setTimeout(() => alert.classList.add('is-visible'), 80 * index);
    alert.querySelector('[data-alert-close]')?.addEventListener('click', () => dismissAlert(alert));
    if (alert.classList.contains('liquid-alert--success')) {
        window.setTimeout(() => dismissAlert(alert), 6000 + (index * 350));
    }
});

const confirmDialog = document.querySelector('[data-confirm-dialog]');
let pendingAction = null;

function confirmAction(title, message, label, danger, accept) {
    pendingAction = accept;
    confirmDialog.querySelector('[data-confirm-title]').textContent = title || '¿Deseas continuar?';
    confirmDialog.querySelector('[data-confirm-message]').textContent = message;
    confirmDialog.querySelector('[data-confirm-accept]').textContent = label || 'Confirmar';
    confirmDialog.classList.toggle('is-danger', danger);
    confirmDialog.showModal();
    confirmDialog.querySelector('[data-confirm-cancel]')?.focus();
}

document.addEventListener('submit', (event) => {
    const form = event.target.closest('form[data-confirm]');
    if (!form || form.dataset.confirmed === 'true' || !confirmDialog) return;

    event.preventDefault();
    confirmAction(form.dataset.confirmTitle, form.dataset.confirm, form.dataset.confirmAction, form.hasAttribute('data-confirm-danger'), () => {
        form.dataset.confirmed = 'true';
        form.requestSubmit();
        delete form.dataset.confirmed;
    });
});

confirmDialog?.querySelector('[data-confirm-cancel]')?.addEventListener('click', () => {
    confirmDialog.close();
    pendingAction = null;
});

confirmDialog?.querySelector('[data-confirm-accept]')?.addEventListener('click', () => {
    const accept = pendingAction;
    pendingAction = null;
    confirmDialog.close();
    accept?.();
});

confirmDialog?.addEventListener('click', (event) => {
    const bounds = confirmDialog.getBoundingClientRect();
    if (event.target === confirmDialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
        confirmDialog.close();
        pendingAction = null;
    }
});

window.HaroAlert = (message, type = 'success', title = 'Haro Smart') => {
    const stack = document.querySelector('.liquid-alert-stack');
    if (!stack) return;
    const alert = document.createElement('article');
    alert.className = `liquid-alert liquid-alert--${type}`;
    alert.dataset.liquidAlert = '';
    alert.setAttribute('role', 'status');
    alert.innerHTML = `<div class="liquid-alert__shine"></div><div class="liquid-alert__icon">${type === 'success' ? '✓' : type === 'warning' ? '!' : '×'}</div><div class="min-w-0 flex-1"><p class="liquid-alert__title"></p><p class="liquid-alert__message"></p></div><button type="button" class="liquid-alert__close" aria-label="Cerrar alerta">×</button><span class="liquid-alert__timer"></span>`;
    alert.querySelector('.liquid-alert__title').textContent = title;
    alert.querySelector('.liquid-alert__message').textContent = message;
    alert.querySelector('.liquid-alert__close').addEventListener('click', () => dismissAlert(alert));
    stack.append(alert);
    requestAnimationFrame(() => alert.classList.add('is-visible'));
    if (type === 'success') window.setTimeout(() => dismissAlert(alert), 6000);
    else alert.querySelector('.liquid-alert__timer')?.remove();
};

window.HaroAdmin = {
    filterModels() {
        const brand = document.querySelector('#brand');
        const model = document.querySelector('#model');
        if (!brand || !model) return;

        const filter = () => {
            [...model.options].forEach((option) => {
                if (!option.dataset.brand) return;
                option.hidden = option.dataset.brand !== brand.value;
            });
            if (model.selectedOptions[0]?.hidden) model.value = '';
        };
        brand.addEventListener('change', filter);
        filter();
    },
};

confirmDialog?.addEventListener('close', () => { if (!confirmDialog.open) pendingAction = null; });

const library = document.querySelector('[data-delete-url]');
if (library) {
    const grid = library.querySelector('.cover-library__grid');
    const feedback = library.querySelector('[data-media-feedback]');
    let removing = false;

    library.addEventListener('click', event => {
        const button = event.target.closest('[data-media-delete]');
        if (!button || removing) return;
        const card = button.closest('[data-media-id]');
        const id = card.dataset.mediaId;
        const video = card.hasAttribute('data-gallery-video');
        const cover = card.classList.contains('is-current');
        const replacement = grid.querySelector('.cover-card:not(.is-current):not([data-gallery-video])');
        let description = 'Se eliminará de la galería de esta unidad. Esta acción no se puede deshacer.';
        if (cover) description = (replacement ? 'Otra foto pasará a ser la portada.' : 'La unidad quedará sin foto de portada.') + ' Esta acción no se puede deshacer.';
        confirmAction('¿Eliminar ' + (video ? 'video' : 'foto') + ' #' + id + '?', description, 'Eliminar', true, async () => {
            removing = true;
            button.disabled = true;
            feedback.textContent = '';
            feedback.classList.remove('is-error');
            card.setAttribute('aria-busy', 'true');
            const label = button.lastChild;
            label.textContent = ' Eliminando…';
            try {
                const response = await fetch(library.dataset.deleteUrl.replace('__media__', id), {
                    method: 'DELETE',
                    headers: {Accept:'application/json', 'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content},
                });
                if (!response.ok || response.redirected) throw new Error();
                const result = await response.json();
                if (String(result.deleted) !== id) throw new Error();
                const next = card.nextElementSibling || card.previousElementSibling;
                const newCover = result.cover && grid.querySelector('[data-media-id="' + result.cover + '"]');
                if (cover && newCover) {
                    newCover.classList.add('is-current');
                    newCover.querySelector('.cover-card__photo').append(card.querySelector('.cover-card__badge'));
                    newCover.querySelector('.cover-card__button')?.replaceWith(card.querySelector('.cover-card__active'));
                }
                card.remove();
                document.getElementById('cover-' + id)?.remove();
                const count = grid.childElementCount;
                library.querySelector('.cover-library__total').textContent = count + (count === 1 ? ' archivo' : ' archivos');
                const firstVideo = grid.querySelector('[data-gallery-video] .cover-card__active');
                if (firstVideo) firstVideo.textContent = 'Primero en la ficha';
                if (!count) library.querySelector('.cover-library__description').hidden = true;
                document.dispatchEvent(new CustomEvent('haro:media-removed', {detail:id}));
                const message = video ? 'Video eliminado.' : 'Foto eliminada.';
                if (!count) feedback.textContent = 'Esta unidad todavía no tiene fotos ni videos.';
                window.HaroAlert(message + (newCover ? ' Portada actualizada.' : ''));
                (next?.querySelector('[data-media-delete]') || feedback).focus({preventScroll:true});
            } catch {
                feedback.textContent = 'No se pudo eliminar el archivo. Revisa tu conexión o actualiza la ficha.';
                feedback.classList.add('is-error');
                feedback.focus();
            } finally {
                label.textContent = ' Eliminar';
                button.disabled = false;
                card.removeAttribute('aria-busy');
                removing = false;
            }
        });
    });
}

window.HaroAdmin.filterModels();

document.querySelector('[data-password-toggle]')?.addEventListener('click', (event) => {
    const button = event.currentTarget;
    const password = document.getElementById(button.getAttribute('aria-controls'));
    const visible = password.type === 'password';
    password.type = visible ? 'text' : 'password';
    button.textContent = visible ? 'Ocultar' : 'Mostrar';
    button.setAttribute('aria-pressed', String(visible));
});

const upload = document.querySelector('[data-upload-input]');
if (upload && 'IntersectionObserver' in window) {
    const previews = new IntersectionObserver(entries => {
        for (const entry of entries) {
            if (!entry.isIntersecting) continue;
            entry.target.preload = 'metadata';
            previews.unobserve(entry.target);
        }
    }, { rootMargin: '200px' });
    document.querySelectorAll('video[preload="none"]').forEach(video => previews.observe(video));
}
let previewUrls = [];
upload?.addEventListener('change', () => {
    const preview = document.querySelector('[data-upload-preview]');
    const status = document.querySelector('[data-upload-status]');
    previewUrls.forEach(url => URL.revokeObjectURL(url));
    previewUrls = [];
    preview.replaceChildren();
    const files = [...upload.files];
    const allowed = upload.accept.split(',');
    const isVideo = file => file.type.startsWith('video/') || (!file.type && /\.(mp4|webm)$/i.test(file.name));
    const limit = file => Number(isVideo(file) ? upload.dataset.videoMb : upload.dataset.photoMb);
    const oversized = files.find(file => file.size > limit(file) * 1024 * 1024);
    let error = '';
    if (files.length > Number(upload.dataset.maxFiles)) error = 'Puedes subir hasta ' + upload.dataset.maxFiles + ' archivos a la vez.';
    else if (files.some(file => file.type && !allowed.includes(file.type))) error = 'Elige fotos JPG, PNG o WebP y videos MP4 o WebM.';
    else if (oversized) error = oversized.name + ' supera el límite de ' + limit(oversized) + ' MB.';
    upload.setCustomValidity(error);
    status.classList.toggle('upload-error', Boolean(error));
    status.textContent = error;
    if (!files.length) return;
    if (!error) status.textContent = files.length === 1 ? '1 archivo seleccionado.' : files.length + ' archivos seleccionados.';
    files.forEach((file, index) => {
        const item = document.createElement('div');
        item.className = 'min-w-0';
        if (index < 12 && allowed.includes(file.type) && file.size <= limit(file) * 1024 * 1024) {
            const url = URL.createObjectURL(file);
            previewUrls.push(url);
            const video = isVideo(file);
            const media = document.createElement(video ? 'video' : 'img');
            if (video) {
                media.controls = true;
                media.playsInline = true;
                media.preload = 'metadata';
                media.setAttribute('aria-label', file.name);
            } else {
                media.alt = file.name;
            }
            media.src = url;
            item.append(media);
        }
        const row = document.createElement('div');
        row.className = 'flex items-center justify-between gap-2 text-xs';
        const name = document.createElement('span');
        name.className = 'truncate';
        name.textContent = file.name;
        const remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'media-delete';
        remove.textContent = 'Quitar';
        remove.setAttribute('aria-label', 'Quitar ' + file.name);
        remove.addEventListener('click', () => {
            const remaining = new DataTransfer();
            files.forEach((current, i) => { if (i !== index) remaining.items.add(current); });
            upload.files = remaining.files;
            upload.dispatchEvent(new Event('change', {bubbles:true}));
            (preview.querySelectorAll('button')[Math.min(index, remaining.files.length - 1)] || upload).focus();
        });
        row.append(name, remove);
        item.append(row);
        preview.append(item);
    });
});
upload?.form.addEventListener('submit', () => {
    if (upload.files.length) document.querySelector('[data-upload-status]').textContent = 'Subiendo archivos…';
});
window.addEventListener('pagehide', event => {
    if (!event.persisted) previewUrls.forEach(url => URL.revokeObjectURL(url));
});

const mediaLibrary = document.querySelector('.media-library');
if (mediaLibrary) {
    const counter = mediaLibrary.querySelector('[data-gallery-count]');
    const updateGalleryCount = () => {
        const selected = mediaLibrary.querySelectorAll('input[name="gallery_images[]"]:checked').length;
        counter.hidden = false;
        counter.textContent = selected === 1 ? '1 archivo seleccionado' : selected + ' archivos seleccionados';
        counter.classList.toggle('has-selection', selected > 0);
    };
    mediaLibrary.addEventListener('change', updateGalleryCount);
    window.addEventListener('pageshow', updateGalleryCount);
    updateGalleryCount();
}

const inventoryRows = document.querySelectorAll('.inventory-row, [data-inventory-context]');
if (inventoryRows.length) {
    const contextMenu = document.createElement('div');
    contextMenu.className = 'inventory-context-menu';
    contextMenu.id = 'inventory-context-menu';
    contextMenu.setAttribute('role', 'menu');
    contextMenu.hidden = true;
    document.body.append(contextMenu);
    let activeRow = null;

    const closeContextMenu = (restoreFocus = false) => {
        contextMenu.hidden = true;
        if (activeRow) {
            activeRow.setAttribute('aria-expanded', 'false');
            if (restoreFocus) activeRow.focus({ preventScroll: true });
        }
        activeRow = null;
    };

    const openContextMenu = (row, x, y) => {
        closeContextMenu();
        const source = row.hasAttribute('data-context-all')
            ? row.querySelector('.inventory-actions')
            : row.querySelector('.inventory-more__content') || row.querySelector('.inventory-actions');
        const actions = source ? [...source.querySelectorAll('a[href], button:not(:disabled)')] : [];
        if (!actions.length) return;
        activeRow = row;
        row.setAttribute('aria-expanded', 'true');
        contextMenu.replaceChildren();
        contextMenu.setAttribute('aria-label', row.querySelector('.inventory-actions').getAttribute('aria-label'));

        actions.forEach(action => {
            const item = action.cloneNode(true);
            item.removeAttribute('id');
            item.removeAttribute('form');
            item.className = 'inventory-context-menu__item';
            item.classList.toggle('is-danger', action.classList.contains('inventory-option--danger'));
            item.setAttribute('role', 'menuitem');
            item.tabIndex = -1;
            if (item.tagName === 'BUTTON') {
                item.type = 'button';
                item.addEventListener('click', () => {
                    closeContextMenu(true);
                    action.form?.requestSubmit(action);
                });
            } else {
                item.addEventListener('click', () => closeContextMenu(true));
            }
            contextMenu.append(item);
        });

        contextMenu.hidden = false;
        const bounds = contextMenu.getBoundingClientRect();
        contextMenu.style.left = Math.max(8, Math.min(x, window.innerWidth - bounds.width - 8)) + 'px';
        contextMenu.style.top = Math.max(8, Math.min(y, window.innerHeight - bounds.height - 8)) + 'px';
        contextMenu.querySelector('[role="menuitem"]')?.focus({ preventScroll: true });
    };

    inventoryRows.forEach(row => {
        row.tabIndex = 0;
        row.setAttribute('aria-haspopup', 'menu');
        row.setAttribute('aria-controls', contextMenu.id);
        row.setAttribute('aria-expanded', 'false');
        row.addEventListener('contextmenu', event => {
            if (event.target.closest('input, textarea, select, [contenteditable="true"]')) return;
            event.preventDefault();
            const bounds = row.getBoundingClientRect();
            openContextMenu(row, event.clientX || bounds.left + 20, event.clientY || bounds.top + 20);
        });
        row.addEventListener('keydown', event => {
            if (event.key === 'ContextMenu' || (event.shiftKey && event.key === 'F10')) {
                event.preventDefault();
                const bounds = row.getBoundingClientRect();
                openContextMenu(row, bounds.left + 20, bounds.top + 20);
            }
        });
    });

    contextMenu.addEventListener('keydown', event => {
        if (event.key === 'Escape' || event.key === 'Tab') {
            event.preventDefault();
            closeContextMenu(true);
            return;
        }
        const items = [...contextMenu.querySelectorAll('[role="menuitem"]')];
        const current = items.indexOf(document.activeElement);
        let next;
        if (event.key === 'ArrowDown') next = (current + 1) % items.length;
        if (event.key === 'ArrowUp') next = (current - 1 + items.length) % items.length;
        if (event.key === 'Home') next = 0;
        if (event.key === 'End') next = items.length - 1;
        if (next !== undefined) {
            event.preventDefault();
            items[next].focus();
        }
    });
    document.addEventListener('pointerdown', event => {
        if (!contextMenu.contains(event.target)) closeContextMenu();
    });
    document.addEventListener('scroll', event => {
        if (!contextMenu.contains(event.target)) closeContextMenu();
    }, true);
    window.addEventListener('resize', () => closeContextMenu());
    window.addEventListener('blur', () => closeContextMenu());
}

let closeVehiclePicker = null;
document.querySelectorAll('[data-vehicle-picker]').forEach(picker => {
    const select = picker.querySelector('[data-vehicle-select]');
    const normalize = value => value.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
    const options = [...select.options].filter(option => option.value).map(option => ({ value: option.value, label: option.textContent, searchable: normalize(option.textContent) }));
    const trigger = document.createElement('button');
    trigger.type = 'button';
    trigger.className = 'field vehicle-picker__trigger';
    trigger.setAttribute('aria-haspopup', 'listbox');
    trigger.setAttribute('aria-expanded', 'false');
    trigger.setAttribute('aria-label', select.getAttribute('aria-label'));
    const caption = document.createElement('span');
    trigger.append(caption);
    const updateCaption = () => {
        caption.textContent = select.selectedOptions[0]?.textContent || 'Selecciona un auto';
        trigger.classList.toggle('has-value', Boolean(select.value));
        if (select.value) trigger.removeAttribute('aria-invalid');
    };
    picker.append(trigger);
    select.classList.add('sr-only');
    select.tabIndex = -1;
    select.setAttribute('aria-hidden', 'true');
    const popup = document.createElement('div');
    popup.className = 'vehicle-picker__popup';
    popup.hidden = true;
    const search = document.createElement('input');
    search.type = 'search';
    search.className = 'field vehicle-picker__input';
    search.placeholder = 'Folio, marca, modelo o año';
    search.autocomplete = 'off';
    search.setAttribute('aria-label', 'Buscar auto');
    search.setAttribute('role', 'combobox');
    search.setAttribute('aria-autocomplete', 'list');
    search.setAttribute('aria-expanded', 'false');
    const list = document.createElement('div');
    list.id = select.id + '-list';
    list.className = 'vehicle-picker__list';
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', 'Autos disponibles');
    search.setAttribute('aria-controls', list.id);
    trigger.setAttribute('aria-controls', list.id);
    const status = document.createElement('p');
    status.className = 'vehicle-picker__status';
    status.setAttribute('role', 'status');
    popup.append(search, list, status);
    document.body.append(popup);
    let matches = [];
    let active = -1;
    const close = (restore = false) => {
        popup.hidden = true;
        trigger.setAttribute('aria-expanded', 'false');
        search.setAttribute('aria-expanded', 'false');
        search.removeAttribute('aria-activedescendant');
        if (closeVehiclePicker === close) closeVehiclePicker = null;
        if (restore) trigger.focus({ preventScroll: true });
    };
    const highlight = index => {
        active = index;
        [...list.children].forEach((item, i) => item.classList.toggle('is-active', i === active));
        const item = list.children[active];
        if (item) {
            search.setAttribute('aria-activedescendant', item.id);
            item.scrollIntoView({ block: 'nearest' });
        } else search.removeAttribute('aria-activedescendant');
    };
    const choose = index => {
        if (!matches[index]) return;
        select.value = matches[index].value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        close(true);
    };
    const render = () => {
        const words = normalize(search.value).split(/\s+/).filter(Boolean);
        matches = options.filter(option => words.every(word => option.searchable.includes(word)));
        list.replaceChildren(...matches.map((option, index) => {
            const item = document.createElement('div');
            item.id = list.id + '-' + index;
            item.className = 'vehicle-picker__option';
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.value === select.value));
            item.textContent = option.label;
            item.addEventListener('pointerdown', event => event.preventDefault());
            item.addEventListener('click', () => choose(index));
            return item;
        }));
        status.textContent = matches.length ? matches.length + ' autos disponibles' : 'Sin coincidencias. Prueba otra búsqueda.';
        active = -1;
        search.removeAttribute('aria-activedescendant');
        list.scrollTop = 0;
    };
    const open = () => {
        closeVehiclePicker?.();
        closeVehiclePicker = close;
        search.value = '';
        render();
        popup.hidden = false;
        trigger.setAttribute('aria-expanded', 'true');
        search.setAttribute('aria-expanded', 'true');
        const rect = trigger.getBoundingClientRect();
        const below = window.innerHeight - rect.bottom - 12;
        const above = rect.top - 12;
        const upwards = below < 260 && above > below;
        const height = Math.min(340, Math.max(100, upwards ? above : below));
        const width = Math.min(Math.max(rect.width, 280), window.innerWidth - 16);
        popup.style.width = width + 'px';
        popup.style.maxHeight = height + 'px';
        list.style.maxHeight = Math.max(30, height - 108) + 'px';
        popup.style.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8)) + 'px';
        popup.style.top = upwards ? Math.max(8, rect.top - popup.offsetHeight - 6) + 'px' : rect.bottom + 6 + 'px';
        search.focus({ preventScroll: true });
    };
    trigger.addEventListener('click', () => popup.hidden ? open() : close(true));
    trigger.addEventListener('keydown', event => {
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') { event.preventDefault(); open(); }
    });
    search.addEventListener('input', render);
    search.addEventListener('keydown', event => {
        if (event.key === 'Escape') { event.preventDefault(); close(true); }
        if (event.key === 'Tab') close(true);
        if (event.key === 'Enter') { event.preventDefault(); choose(active); }
        if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && matches.length) {
            event.preventDefault();
            highlight(event.key === 'ArrowDown' ? (active + 1) % matches.length : (active <= 0 ? matches.length - 1 : active - 1));
        }
    });
    select.addEventListener('change', updateCaption);
    select.addEventListener('invalid', event => {
        event.preventDefault();
        trigger.setAttribute('aria-invalid', 'true');
        open();
        status.textContent = 'Selecciona un auto para asignar el archivo.';
    });
    document.addEventListener('pointerdown', event => {
        if (!popup.hidden && !picker.contains(event.target) && !popup.contains(event.target)) close();
    });
    document.addEventListener('scroll', event => {
        if (!popup.hidden && !popup.contains(event.target)) close();
    }, true);
    window.addEventListener('resize', () => close());
    updateCaption();
});

const assignmentsForm = document.querySelector('[data-gallery-assignments]');
if (assignmentsForm) {
    const selects = [...document.querySelectorAll('[data-assignment-card] [data-vehicle-select]')];
    const count = assignmentsForm.querySelector('[data-assignment-count]');
    const save = assignmentsForm.querySelector('[data-save-assignments]');
    let pending = 0;
    let saving = false;
    const updateAssignments = () => {
        pending = selects.filter(select => select.value).length;
        count.textContent = pending === 1 ? '1 archivo por guardar' : pending + ' archivos por guardar';
        save.disabled = pending === 0;
        selects.forEach(select => {
            const card = select.closest('[data-assignment-card]');
            card.classList.toggle('has-assignment', Boolean(select.value));
            card.querySelector('[data-assignment-pending]').hidden = !select.value;
            card.querySelector('[data-clear-assignment]').hidden = !select.value;
        });
    };
    selects.forEach(select => {
        select.addEventListener('change', updateAssignments);
        select.closest('[data-assignment-card]').querySelector('[data-clear-assignment]').addEventListener('click', () => {
            select.value = '';
            select.dispatchEvent(new Event('change', { bubbles: true }));
        });
    });
    document.addEventListener('submit', event => {
        if (event.target === assignmentsForm && !event.defaultPrevented) saving = true;
    });
    window.addEventListener('beforeunload', event => {
        if (pending > 0 && !saving) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
    window.addEventListener('pageshow', () => { saving = false; updateAssignments(); });
    updateAssignments();
}
