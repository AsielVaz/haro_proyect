<?php
require_once __DIR__ . '/home-icons.php';

$haroPagina = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$haroEnlaces = [
    'index.php' => 'Inicio',
    'inventory-list.php' => 'Inventario',
    'about.php' => 'Nosotros',
    'contacts.php' => 'Contacto',
    'car-hunter.php' => 'Car Hunter',
];
?>
<?php if ($haroPagina !== 'index.php'): ?>
<div id="page-preloader"><span class="spinner border-t_second_b border-t_prim_a"></span></div>
<?php endif; ?>

<style>
/* La barra fija y el espacio que deja en la página siempre miden lo mismo. */
:root { --haro-bar: 85px; scroll-padding-top: var(--haro-bar); }
.site-header { height: var(--haro-bar); transform: none; }
.site-header .header-row {
    position: fixed;
    z-index: 1000;
    top: 0;
    left: 0;
    width: 100%;
    max-width: 100vw;
    box-sizing: border-box;
    height: var(--haro-bar);
    padding-inline: max(5vw, (100% - 1200px) / 2);
    display: flex;
    align-items: center;
    gap: clamp(18px, 2.1vw, 32px);
    background: #fff;
    border-bottom: 1px solid #dfe3e8;
    color: #12161c;
    font: 600 15px/1.4 'DM Sans', 'Lato', Arial, sans-serif;
}
.site-header a, .site-header button {
    display: inline-flex;
    align-items: center;
    min-height: 44px;
    gap: 8px;
    color: inherit;
    font: inherit;
    text-decoration: none;
    white-space: nowrap;
    touch-action: manipulation;
}
.site-header :focus-visible { outline: 3px solid #1975cb; outline-offset: 2px; }
.site-header .icon {
    width: 20px;
    height: 20px;
    fill: none;
    stroke: currentColor;
    stroke-width: 1.75;
    stroke-linecap: round;
    stroke-linejoin: round;
}
.site-header .logo { margin-right: auto; }
.site-header .logo img { display: block; width: 102px; height: auto; }
.site-header .header-phones { display: none; }
.site-header .whatsapp {
    order: 2;
    padding: 0 16px;
    border-radius: 8px;
    background: #12161c;
    color: white;
    font-weight: 700;
}
.site-header .whatsapp:hover { background: #095e46; }
.site-header .menu-toggle { display: none; }
.site-header nav { display: flex; align-items: center; gap: clamp(16px, 2vw, 30px); }
.site-header nav a:hover, .site-header [aria-current] { color: #c8102e; }
.site-header .newsletter-link { padding-left: 20px; border-left: 1px solid #dfe3e8; }
.site-header .newsletter-link .icon { width: 18px; }

@media (min-width: 1200px) {
    .site-header .logo { margin-right: 0; }
    .site-header .header-phones { display: grid; margin-right: auto; font-size: 14px; color: #495361; }
    .site-header .header-phones a { min-height: 26px; }
    .site-header .header-phones a:hover { text-decoration: underline; }
}
@media (max-width: 1050px) {
    :root { --haro-bar: 73px; }
    .site-header .logo img { width: 90px; }
    .site-header .header-row { gap: 12px; }
    .site-header .menu-toggle {
        display: inline-flex;
        order: 3;
        justify-content: center;
        width: 44px;
        padding: 0;
        border: 0;
        border-radius: 50%;
        background: transparent;
        cursor: pointer;
    }
    .site-header .menu-toggle .icon { width: 22px; height: 22px; }
    .site-header [aria-expanded="true"] .icon:first-child,
    .site-header [aria-expanded="false"] .icon:last-child,
    .site-header [aria-expanded="false"] + nav { display: none; }
    .site-header nav {
        position: absolute;
        inset: 100% 0 auto;
        max-height: calc(100vh - var(--haro-bar));
        max-height: calc(100dvh - var(--haro-bar));
        overflow: auto;
        background: white;
        flex-direction: column;
        gap: 0;
        padding: 0 5vw 12px;
        box-shadow: 0 12px 18px #12161c12;
    }
    .site-header nav a { width: 100%; border-top: 1px solid #dfe3e8; min-height: 50px; }
    .site-header .newsletter-link { justify-content: flex-start; padding: 0; border-left: 0; }
}
@media (max-width: 700px) {
    :root { --haro-bar: 67px; }
    .site-header .header-row { gap: 2px; }
    .site-header .logo img { width: 82px; }
    .site-header .whatsapp { font-size: 14px; padding: 0 12px; gap: 6px; background: none; color: #12161c; }
    .site-header .whatsapp:hover { background: none; color: #095e46; }
    .site-header .whatsapp .icon { color: #08744d; }
}
</style>

<header class="site-header">
  <div class="header-row">
    <a class="logo" href="index.php"><img src="assets/media/general/logo.png" width="828" height="518" alt="Haro Seminuevos"></a>
    <div class="header-phones">
      <a href="tel:3336368433">33 3636 8433</a>
      <a href="tel:3319552634">33 1955 2634</a>
    </div>
    <a class="whatsapp" href="https://api.whatsapp.com/send?phone=523338082913" target="_blank" rel="noopener">
      <?php homeIcon('whatsapp'); ?> WhatsApp
    </a>
    <button class="menu-toggle" type="button" aria-expanded="false" aria-controls="menu" aria-label="Menú principal">
      <?php homeIcon('menu'); homeIcon('close'); ?>
    </button>
    <nav id="menu" aria-label="Principal">
      <?php foreach ($haroEnlaces as $haroUrl => $haroTexto): ?>
        <a href="<?= $haroUrl ?>"<?= $haroUrl === 'contacts.php' ? ' id="active-contact"' : '' ?>
           <?= $haroUrl === $haroPagina ? 'aria-current="page"' : '' ?>><?= $haroTexto ?></a>
      <?php endforeach; ?>
      <a class="newsletter-link" href="#form-boletin"><?php homeIcon('mail'); ?> Boletín</a>
    </nav>
  </div>
</header>

<script>
(() => {
  const header = document.querySelector('.site-header');
  const toggle = header.querySelector('.menu-toggle');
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
})();
</script>
