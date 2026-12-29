(() => {
  const toggle = document.querySelector('.menu-toggle');
  const header = toggle.closest('header');
  const isOpen = () => toggle.getAttribute('aria-expanded') === 'true';
  const closeMenu = () => toggle.setAttribute('aria-expanded', 'false');
  toggle.addEventListener('click', () => toggle.setAttribute('aria-expanded', String(!isOpen())));
  document.addEventListener('click', event => {
    if (!header.contains(event.target) || event.target.closest('a')) closeMenu();
  });
  document.addEventListener('focusin', event => {
    if (!header.contains(event.target)) closeMenu();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && isOpen()) {
      closeMenu();
      toggle.focus();
    }
  });

  const modes = document.querySelectorAll('.modes button');
  modes.forEach(button => {
    button.addEventListener('click', () => {
      modes.forEach(mode => {
        mode.setAttribute('aria-pressed', String(mode === button));
        document.getElementById(mode.getAttribute('aria-controls')).hidden = mode !== button;
      });
    });
  });

  const priceFields = document.querySelectorAll('.price-fields input');
  const range = document.querySelector('.range');
  const sliders = document.querySelectorAll('.range input');
  const amount = field => field.value.replace(/,/g, '');
  const pesos = value => Number(value).toLocaleString('es-MX');

  function syncPrices() {
    const [low, high] = priceFields;
    high.setCustomValidity(high.value && +amount(low) > +amount(high) ? 'El precio máximo debe ser igual o mayor al mínimo.' : '');
    if (!range) return;
    sliders.forEach((slider, index) => {
      slider.value = amount(priceFields[index]) || (index ? slider.max : slider.min);
      const percent = (slider.value - slider.min) / (slider.max - slider.min) * 100;
      range.style.setProperty(index ? '--high' : '--low', percent + '%');
      slider.setAttribute('aria-valuetext', pesos(slider.value) + ' pesos');
    });
    sliders[0].style.zIndex = sliders[0].value === sliders[0].max ? '2' : '';
  }
  priceFields.forEach(field => {
    function format() {
      if (/^\d+$/.test(amount(field))) field.value = pesos(amount(field));
    }
    field.addEventListener('focus', () => field.select());
    field.addEventListener('blur', format);
    field.addEventListener('input', syncPrices);
    format();
  });
  document.getElementById('precio').addEventListener('formdata', event => {
    priceFields.forEach(field => event.formData.set(field.name, amount(field)));
  });
  sliders.forEach((slider, index) => {
    slider.addEventListener('input', () => {
      const other = sliders[1 - index].valueAsNumber;
      slider.value = index ? Math.max(slider.valueAsNumber, other) : Math.min(slider.valueAsNumber, other);
      priceFields[index].value = pesos(slider.value);
      syncPrices();
    });
  });
  syncPrices();

  const brands = document.querySelector('.brands');
  if (brands) {
    const select = brands.querySelector('select');
    select.addEventListener('change', () => brands.requestSubmit());
    const rail = brands.querySelector('nav');
    const active = rail.querySelector('[aria-current]');
    rail.scrollLeft = active.offsetLeft - rail.offsetLeft - (rail.clientWidth - active.offsetWidth) / 2;
  }

  // Si falta una foto, conservar la ficha y su enlace sin mostrar una imagen rota.
  document.querySelectorAll('.car-photo img').forEach(photo => {
    const removePhoto = () => photo.parentElement.remove();
    photo.addEventListener('error', removePhoto, { once: true });
    if (photo.complete && !photo.naturalWidth) removePhoto();
  });

  const controls = document.querySelector('.slide-controls');
  if (controls) {
    const slides = document.querySelectorAll('.feature');
    const stage = controls.closest('.spotlight');
    let current = 0;
    function changeSlide(step) {
      slides[current].hidden = true;
      current = (current + step + slides.length) % slides.length;
      slides[current].hidden = false;
      document.getElementById('slide-index').textContent = current + 1;
    }
    controls.querySelector('.prev').addEventListener('click', () => changeSlide(-1));
    controls.querySelector('.next').addEventListener('click', () => changeSlide(1));
    let start;
    stage.addEventListener('touchstart', event => {
      start = event.touches.length === 1 ? event.touches[0] : null;
    }, { passive: true });
    stage.addEventListener('touchend', event => {
      if (!start) return;
      const dx = event.changedTouches[0].clientX - start.clientX;
      const dy = event.changedTouches[0].clientY - start.clientY;
      if (Math.abs(dx) > Math.max(50, Math.abs(dy) * 1.5)) changeSlide(dx < 0 ? 1 : -1);
      start = null;
    }, { passive: true });
  }

  const form = document.getElementById('form-boletin');
  const message = document.getElementById('respuesta');
  const submit = form.querySelector('button');
  form.addEventListener('submit', async event => {
    event.preventDefault();
    if (submit.disabled) return;
    submit.disabled = true;
    message.textContent = 'Enviando…';
    try {
      const response = await fetch(form.action, { method: 'POST', body: new FormData(form) });
      const result = Number(await response.json());
      if (!response.ok || ![1, 3].includes(result)) throw new Error();
      message.textContent = result === 1 ? 'Gracias por suscribirte.' : 'Este correo ya está suscrito.';
      if (result === 1) form.reset();
    } catch {
      message.textContent = 'No pudimos suscribirte. Inténtalo de nuevo.';
    } finally {
      submit.disabled = false;
    }
  });
})();
