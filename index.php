<?php
header('Content-Type: text/html; charset=UTF-8');
require_once 'admin/api/adminAutos.php';

$adminAutos = new AdministradorAutos();
$autos = $adminAutos->dameAutosSinPausar();
$destacados = [];
$marcas = [];
$precios = [];
foreach ($autos as $auto) {
    if ($auto->banner) {
        $destacados[] = $auto;
    }
    $marcas[(int) $auto->marca->id] = trim($auto->marca->marca);
    if (is_numeric($auto->precio) && $auto->precio > 0) {
        $precios[] = (int) $auto->precio;
    }
}
natcasesort($marcas);
$precioMin = $precios ? min($precios) : 0;
$precioMax = $precios ? max($precios) : 0;
$paso = ($precioMax - $precioMin) % 1000 === 0 ? 1000 : 1;
$marca = (int) ($_GET['marca'] ?? 0);
if (!isset($marcas[$marca])) {
    $marca = 0;
}
$inventario = $marca ? array_filter($autos, fn($auto) => (int) $auto->marca->id === $marca) : $autos;
$enlaceInventario = 'inventory-list.php' . ($marca ? '?marca=' . $marca : '');
$enlaces = [
    'index.php' => 'Inicio',
    'inventory-list.php' => 'Inventario',
    'about.php' => 'Nosotros',
    'contacts.php' => 'Contacto',
    'car-hunter.php' => 'Car Hunter',
];

function homeText($value): string
{
    return htmlspecialchars(trim((string) $value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="es-MX">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Haro Seminuevos | Autos seminuevos en Guadalajara</title>
  <meta name="description" content="Encuentra autos seminuevos en Guadalajara. Explora el inventario de Haro por marca, modelo o precio y consulta a nuestro equipo para vender tu auto.">
  <link rel="icon" href="favicon.ico">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bebas+Neue&amp;family=DM+Sans:wght@400;500;600;700&amp;display=swap">
  <link rel="stylesheet" href="assets/css/home.css">
  <script defer src="assets/js/home.js"></script>
</head>
<body id="inicio">
<?php require 'template/home-icons.php'; ?>
<a class="skip" href="#inventario">Saltar al inventario</a>
<header class="site-header">
  <div class="wrap header-row">
    <a class="logo" href="index.php"><img src="assets/media/general/logo.png" width="828" height="518" alt="Haro Seminuevos"></a>
    <a class="whatsapp" href="https://api.whatsapp.com/send?phone=523338082913" target="_blank" rel="noopener">
      <?php homeIcon('whatsapp'); ?> WhatsApp
    </a>
    <button class="icon-button menu-toggle" type="button" aria-expanded="false" aria-controls="menu" aria-label="Menú principal">
      <?php homeIcon('menu'); homeIcon('close'); ?>
    </button>
    <nav id="menu" aria-label="Principal">
      <?php foreach ($enlaces as $url => $texto): ?>
        <a href="<?= $url ?>"<?= $url === 'index.php' ? ' aria-current="page"' : '' ?>><?= $texto ?></a>
      <?php endforeach; ?>
      <a class="newsletter-link" href="#boletin"><?php homeIcon('mail'); ?> Boletín</a>
    </nav>
  </div>
</header>

<main>
  <section class="hero" aria-labelledby="titulo">
    <div class="wrap hero-inner">
      <div class="hero-copy">
        <p class="location"><?php homeIcon('pin'); ?> Guadalajara, Jalisco</p>
        <h1 id="titulo">Encuentra tu <br>próximo <em>auto.</em></h1>
      </div>
      <div class="hero-photo" aria-hidden="true">
        <img src="assets/media/content/b-welcome/bg-1.png" alt="" width="1812" height="960" fetchpriority="high">
      </div>
      <div class="finder">
        <div class="modes" role="group" aria-label="Buscar autos">
          <button type="button" aria-pressed="true" aria-controls="modelo"><?php homeIcon('car'); ?> Marca o modelo</button>
          <button type="button" aria-pressed="false" aria-controls="precio"><?php homeIcon('sliders'); ?> Precio</button>
        </div>
        <form id="modelo" class="model-search" action="inventory-list.php" role="search" aria-label="Autos por marca o modelo">
          <input type="search" aria-label="Marca o modelo" name="buscar" placeholder="Ej. Audi o Mustang" required>
          <button class="button" aria-label="Buscar autos"><?php homeIcon('search'); ?><span>Buscar</span></button>
        </form>
        <form id="precio" action="inventory-list.php" aria-label="Autos por precio" hidden>
          <div class="price-fields">
            <label>Desde
              <input type="text" name="min" inputmode="numeric" pattern="[0-9,]*[0-9][0-9,]*" value="<?= $precioMin ?>" required>
            </label>
            <label>Hasta
              <input type="text" name="max" inputmode="numeric" pattern="[0-9,]*[0-9][0-9,]*" value="<?= $precioMax ?: '' ?>" required>
            </label>
            <button class="button" aria-label="Buscar por precio"><?php homeIcon('search'); ?><span>Buscar</span></button>
          </div>
          <?php if ($precioMax > $precioMin): ?>
            <div class="range">
              <input type="range" min="<?= $precioMin ?>" max="<?= $precioMax ?>" step="<?= $paso ?>" value="<?= $precioMin ?>" aria-label="Precio mínimo en pesos">
              <input type="range" min="<?= $precioMin ?>" max="<?= $precioMax ?>" step="<?= $paso ?>" value="<?= $precioMax ?>" aria-label="Precio máximo en pesos">
            </div>
          <?php endif; ?>
        </form>
      </div>
    </div>
  </section>

  <?php if ($destacados): ?>
    <section class="spotlight" aria-label="Autos destacados">
      <div class="wrap">
        <h2 class="visually-hidden">Autos destacados</h2>
        <?php foreach ($destacados as $pos => $auto): ?>
          <article class="feature"<?= $pos ? ' hidden' : '' ?>>
            <?php require 'template/home-auto.php'; ?>
          </article>
        <?php endforeach; ?>
        <?php if (count($destacados) > 1): ?>
          <div class="slide-controls">
            <button type="button" class="icon-button prev" aria-label="Auto anterior"><?php homeIcon('chevron'); ?></button>
            <span aria-live="polite"><span id="slide-index">1</span> / <?= count($destacados) ?></span>
            <button type="button" class="icon-button next" aria-label="Auto siguiente"><?php homeIcon('chevron'); ?></button>
          </div>
        <?php endif; ?>
      </div>
    </section>
  <?php endif; ?>

  <section class="wrap inventory" id="inventario" aria-labelledby="titulo-inventario">
    <div class="section-head">
      <h2 id="titulo-inventario">Inventario</h2>
      <span><?= count($inventario) ?> <?= count($inventario) === 1 ? 'auto' : 'autos' ?></span>
    </div>
    <?php if ($autos): ?>
      <form class="brands" action="index.php#inventario">
        <nav aria-label="Marcas">
          <a href="index.php#inventario"<?= !$marca ? ' aria-current="true"' : '' ?>>Todas</a>
          <?php foreach ($marcas as $id => $nombre): ?>
            <a href="index.php?marca=<?= $id ?>#inventario"<?= $id === $marca ? ' aria-current="true"' : '' ?>><?= homeText($nombre) ?></a>
          <?php endforeach; ?>
        </nav>
        <label class="brand-select">
          <?php homeIcon('sliders'); ?> <span>Marcas</span>
          <select name="marca" aria-label="Filtrar inventario por marca">
            <option value="0">Todas las marcas</option>
            <?php foreach ($marcas as $id => $nombre): ?>
              <option value="<?= $id ?>"<?= $id === $marca ? ' selected' : '' ?>><?= homeText($nombre) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
      </form>
      <div class="car-grid">
        <?php foreach (array_slice($inventario, 0, 6) as $auto): ?>
          <article class="listing">
            <?php require 'template/home-auto.php'; ?>
          </article>
        <?php endforeach; ?>
      </div>
      <a class="button dark" href="<?= $enlaceInventario ?>">
        <?= $marca ? 'Ver inventario de ' . homeText($marcas[$marca]) : 'Ver inventario completo' ?> <?php homeIcon('arrow'); ?>
      </a>
    <?php else: ?>
      <p>Por ahora no hay autos disponibles. Escríbenos para buscar el modelo que te interesa.</p>
      <a class="button dark" href="contacts.php">Contáctanos <?php homeIcon('arrow'); ?></a>
    <?php endif; ?>
  </section>

  <section class="sell">
    <div class="wrap">
      <h2>¿Quieres vender tu auto?</h2>
      <p>Cuéntanos qué auto tienes y te ayudamos a venderlo.</p>
      <div class="actions">
        <a class="button" href="contacts.php">Contáctanos <?php homeIcon('arrow'); ?></a>
        <a class="whatsapp" href="https://api.whatsapp.com/send?phone=523336368433" target="_blank" rel="noopener">
          <?php homeIcon('whatsapp'); ?> WhatsApp
        </a>
      </div>
    </div>
  </section>
  <section class="wrap about">
    <div class="section-head">
      <h2>Haro Seminuevos</h2>
      <a href="about.php">Conócenos <?php homeIcon('arrow'); ?></a>
    </div>
    <ul>
      <li><?php homeIcon('car'); ?><h3>Selección de autos</h3><p>Elegimos cada seminuevo por su calidad y estado de conservación.</p></li>
      <li><?php homeIcon('shield'); ?><h3>Revisión de seguridad</h3><p>Revisamos cada vehículo antes de ponerlo a la venta.</p></li>
      <li><?php homeIcon('key'); ?><h3>Modelos exclusivos</h3><p>¿Buscas un modelo en particular? <a href="car-hunter.php">Pídelo en Car Hunter</a>.</p></li>
    </ul>
    <dl class="numbers">
      <div><dt>Autos disponibles</dt><dd><?= count($autos) ?></dd></div>
      <div><dt>Marcas</dt><dd><?= count($marcas) ?></dd></div>
      <div><dt>Clientes satisfechos</dt><dd><?= number_format($adminAutos->cuentaAutosHistorico() + 2400) ?></dd></div>
    </dl>
  </section>
</main>

<footer id="footer">
  <div class="wrap">
    <div class="footer-grid">
      <section>
        <h2>Contacto</h2>
        <a class="address" href="contacts.php"><?php homeIcon('pin'); ?>Av. Cvln. División del Nte. 1264, Jardines del Country, Guadalajara, Jal.</a>
        <div class="phones"><?php homeIcon('phone'); ?> <a href="tel:3336368433">33 3636 8433</a> <a href="tel:3319552634">33 1955 2634</a></div>
      </section>
      <nav aria-label="Pie de página">
        <h2>Haro Seminuevos</h2>
        <?php foreach ($enlaces as $url => $texto): ?>
          <a href="<?= $url ?>"><?= $texto ?></a>
        <?php endforeach; ?>
      </nav>
      <section id="boletin">
        <h2>Boletín de autos</h2>
        <p>Recibe por correo los autos que llegan al inventario.</p>
        <form id="form-boletin" action="admin/api/apiCarHunter.php" method="post">
          <input type="hidden" name="accion" value="suscribirse">
          <input type="email" name="subscripcion_correo" aria-label="Correo electrónico" placeholder="tu@correo.com" autocomplete="email" required>
          <button class="button">Suscribirme</button>
        </form>
        <p id="respuesta" role="status"></p>
      </section>
    </div>
    <div class="credits">
      <span>© <?= date('Y') ?> Haro Seminuevos</span>
      <a href="https://codigoychips.com" target="_blank" rel="noopener">Código y Chips</a>
      <a href="#inicio" class="icon-button" aria-label="Volver arriba"><?php homeIcon('arrow'); ?></a>
    </div>
  </div>
</footer>
</body>
</html>
