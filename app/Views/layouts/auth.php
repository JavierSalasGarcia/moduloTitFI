<?php $titulo = $titulo ?? 'Acceso'; ?>
<!DOCTYPE html>
<html lang="es">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= e($titulo) ?> · Plataforma FI</title>
  <link rel="stylesheet" href="<?= url('assets/css/app.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/app.css')) ?>">
  <link rel="stylesheet" href="<?= url('assets/css/ux.css?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/css/ux.css')) ?>">
  <link rel="stylesheet" href="<?= url('assets/css/traza.css?v=' . (string) filemtime(dirname(__DIR__, 3) . '/public/assets/css/traza.css')) ?>">
<?php require __DIR__ . '/_pwa.php'; ?>
</head>
<body class="cuerpo-auth">
  <?php $rutaPagina = trim(substr(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/', strlen(rtrim(parse_url(url(''), PHP_URL_PATH) ?? '', '/'))), '/'); if (\App\Core\Portada::leer() || \App\Core\RutasProceso::dePagina($rutaPagina)) { [$h1Texto, $migasHtml, $trasTitulo, $sinH1] = ['', '', '', str_contains((string) $contenido, '<h1')]; require dirname(__DIR__) . '/portada.php'; } ?>
  <?= $contenido ?>
  <?php require dirname(__DIR__) . '/identidad_pie.php'; ?>
  <script src="<?= url('assets/js/ux.js?v=' . filemtime(dirname(__DIR__, 3) . '/public/assets/js/ux.js')) ?>"></script>
</body>
</html>
