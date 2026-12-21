<?php
/** @var array<int,array{nombre:string,email:string,tipo:string,numero:string,acepta_en:string}> $filas */
?>
<p class="texto-suave">Números que alumnado y profesorado registraron por su cuenta en «Mi perfil», con su aceptación. Solo los ve la Subdirección Académica y solo se usan para notificaciones académicas de la Facultad. Cada consulta queda registrada.</p>
<?php if (!$filas): ?>
  <p class="card" style="padding:18px">Todavía nadie ha registrado su WhatsApp.</p>
<?php else: ?>
  <label class="sr-only" for="wa-filtro">Buscar a una persona</label>
  <input id="wa-filtro" type="search" placeholder="Buscar por nombre, correo o número…" style="width:100%;max-width:420px;margin:0 0 10px" autocomplete="off">
  <p class="texto-suave" style="margin:0 0 10px"><?= count($filas) ?> <?= count($filas) === 1 ? 'persona' : 'personas' ?></p>
  <div class="card sin-relleno tabla-contenedor">
    <table class="tabla" data-no-tools data-no-cards id="wa-tabla">
      <thead><tr><th>Nombre</th><th>WhatsApp</th><th>Tipo</th><th>Aceptó el</th></tr></thead>
      <tbody>
      <?php foreach ($filas as $f): ?>
        <tr data-texto="<?= e(mb_strtolower($f['nombre'] . ' ' . $f['email'] . ' ' . $f['numero'])) ?>">
          <td><?= e($f['nombre']) ?><br><small class="texto-suave"><?= e($f['email']) ?></small></td>
          <td class="monoespacio" style="white-space:nowrap"><?= e($f['numero']) ?></td>
          <td style="white-space:nowrap"><?= e($f['tipo']) ?></td>
          <td style="white-space:nowrap"><?= e(date('d/m/Y', strtotime($f['acepta_en']))) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <script>
    document.getElementById('wa-filtro').addEventListener('input', function () {
      var q = this.value.trim().toLowerCase();
      document.querySelectorAll('#wa-tabla tbody tr').forEach(function (tr) { tr.hidden = q !== '' && tr.getAttribute('data-texto').indexOf(q) === -1; });
    });
  </script>
<?php endif; ?>
