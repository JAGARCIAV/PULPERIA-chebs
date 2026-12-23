<?php $esGet = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET'; ?>
<!doctype html>
<html lang="es">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <?php if ($esGet): ?><meta http-equiv="refresh" content="5"><?php endif; ?>
  <title>Pulpería Chebs</title>
</head>
<body style="margin:0;background:#eef5e8;font-family:system-ui,sans-serif;color:#1f2a17">
  <main style="max-width:480px;margin:14vh auto;padding:32px;background:#fff;border-radius:16px;border:1px solid #d5e3c8">
    <h1 style="font-size:24px;margin:0 0 12px">La base de datos todavía no responde</h1>
    <?php if ($esGet): ?>
      <p style="line-height:1.6;margin:0 0 12px">Si acabas de encender el equipo, espera un momento: esta página se vuelve a abrir sola cada 5 segundos.</p>
    <?php else: ?>
      <p style="line-height:1.6;margin:0 0 12px">Lo que enviaste no se guardó. Espera unos segundos, vuelve atrás e inténtalo de nuevo.</p>
      <p style="margin:0 0 12px"><a href="javascript:history.back()" style="color:#4e7a2b;font-weight:700">Volver atrás</a></p>
    <?php endif; ?>
    <p style="line-height:1.6;margin:0;color:#5b6652">Si pasan más de 2 minutos, reinicia el equipo. Si sigue igual, avisa al encargado del sistema.</p>
  </main>
</body>
</html>
