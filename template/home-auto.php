<?php
$foto = $auto->imagen ?: ($auto->imagenes[0]->url ?? '');
$fabricante = trim($auto->marca->marca);
$modelo = trim($auto->modelo->modelo);
$nombre = stripos($modelo, $fabricante . ' ') === 0 ? $modelo : $fabricante . ' ' . $modelo;
$precio = is_numeric($auto->precio) && $auto->precio > 0 ? '$' . number_format($auto->precio) : 'Consultar precio';
?>
<a class="car" href="vehicle-details.php?auto=<?= (int) $auto->id ?>">
  <?php if ($foto): ?>
    <div class="car-photo">
      <img src="<?= homeText($foto) ?>" loading="lazy" alt="">
    </div>
  <?php endif; ?>
  <div class="car-info">
    <?php if ($auto->banner): ?><span class="highlight">Destacado</span><?php endif; ?>
    <h3><?= homeText($nombre) ?></h3>
    <ul class="specs">
      <?php if ($auto->anio): ?><li class="year"><?= (int) $auto->anio ?></li><?php endif; ?>
      <?php if (is_numeric($auto->kilometrage)): ?>
        <li><?php homeIcon('km'); ?> <?= number_format($auto->kilometrage) ?> km</li>
      <?php endif; ?>
      <?php if ($auto->transmicion->transmicion ?? ''): ?>
        <li><?php homeIcon('gear'); ?> <?= homeText($auto->transmicion->transmicion) ?></li>
      <?php endif; ?>
      <?php if ($auto->combustible): ?>
        <li><?php homeIcon('fuel'); ?> <?= homeText($auto->combustible) ?></li>
      <?php endif; ?>
    </ul>
    <div class="car-action">
      <strong><?= $precio ?></strong>
      <span>Ver auto <?php homeIcon('arrow'); ?></span>
    </div>
  </div>
</a>
