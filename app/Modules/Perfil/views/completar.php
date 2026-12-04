<?php
use App\Core\Auth;
use App\Core\Profesores;
use App\Modules\Eventos\Clasificacion;

$genero = (string) ($usuarioPerfil['genero'] ?? '');
$miPrograma = (int) ($usuarioPerfil['programa_id'] ?? 0);
$semestre = $estudios['concluido'] ? 'concluido' : ($estudios['vigente'] ? (string) $estudios['semestre'] : '');
?>
<div class="auth-pantalla"><section class="auth-tarjeta">
  <h1>Completa tu perfil</h1>
  <p>Con estos datos te mostramos las funciones que te corresponden. Son necesarios para usar la plataforma.</p>
  <p class="flash flash-alerta" role="note"><strong>Atención: estos datos solo se pueden ingresar una vez.</strong> Revísalos antes de guardar: cualquier cambio posterior lo tendrá que validar la Administración o la Subdirección Académica.<?php if ($tipo === 'alumno'): ?> El semestre sí lo puedes actualizar tú.<?php else: ?> Los programas donde participas sí los puedes actualizar tú.<?php endif; ?></p>
  <?php if (!empty($flash)): ?><p role="status" class="flash flash-<?= e($flash['tipo']) ?>"><?= e($flash['mensaje']) ?></p><?php endif; ?>
  <form method="post" action="<?= url('perfil/completar') ?>" class="formulario">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <?php if ($tipo === 'profesor'): $bloqueado = true; $exigir = true; require __DIR__ . '/reconocimientos_campos.php'; endif; ?>
    <label>Género<select name="genero" required <?= $genero !== '' ? 'disabled' : '' ?>><option value="">Elige…</option>
      <option value="masculino" <?= $genero === 'masculino' ? 'selected' : '' ?>>Masculino</option>
      <option value="femenino" <?= $genero === 'femenino' ? 'selected' : '' ?>>Femenino</option>
      <option value="no_binario" <?= $genero === 'no_binario' ? 'selected' : '' ?>>No binario</option></select></label>
    <?php if ($tipo === 'alumno'): ?>
      <label>Carrera o programa que estudias<select name="programa_id" id="programa" required data-sin-filtro <?= $miPrograma ? 'disabled' : '' ?>><option value="">Elige…</option>
        <?php foreach (['licenciatura' => 'Licenciatura', 'posgrado' => 'Posgrado'] as $nivel => $nombreNivel): ?>
          <optgroup label="<?= $nombreNivel ?>">
            <?php foreach ($programas as $p): if ($p['nivel'] !== $nivel) continue; ?>
              <option value="<?= (int) $p['id'] ?>" data-nivel="<?= e($p['nivel']) ?>" <?= (int) $p['id'] === $miPrograma ? 'selected' : '' ?>><?= e($p['nombre']) ?></option>
            <?php endforeach; ?>
          </optgroup>
        <?php endforeach; ?>
      </select></label>
      <label id="campo-semestre">Semestre más avanzado que cursas (periodo <?= e(Clasificacion::periodo()) ?>)<select name="semestre" id="semestre" data-sin-filtro><option value="">Elige…</option>
        <?php for ($i = 1; $i <= Clasificacion::SEMESTRE_MAX; $i++): ?><option value="<?= $i ?>" <?= $semestre === (string) $i ? 'selected' : '' ?>><?= $i ?>.°</option><?php endfor; ?>
        <option value="concluido" <?= $semestre === 'concluido' ? 'selected' : '' ?>>Ya concluí mis estudios</option>
      </select><small>Si llevas materias de varios semestres, elige el más alto. Desde 7.° semestre se habilita Titulación.</small></label>
      <script>(function(){var p=document.getElementById('programa'),c=document.getElementById('campo-semestre'),s=document.getElementById('semestre');function ver(){var o=p.options[p.selectedIndex],pos=o&&o.getAttribute('data-nivel')==='posgrado';c.hidden=pos;s.required=!pos}p.addEventListener('change',ver);ver()})();</script>
    <?php else: ?>
      <?php if (in_array('programas', $faltan, true)): ?>
        <fieldset><legend>Programas en los que impartes clases</legend>
          <?php foreach ($programas as $p): ?>
            <label style="display:flex;gap:8px;align-items:center;font-weight:400"><input type="checkbox" name="programas[]" value="<?= (int) $p['id'] ?>"> <?= e($p['siglas'] . ' · ' . $p['nombre']) ?></label>
          <?php endforeach; ?>
        </fieldset>
      <?php else:
        $mios = $misProgramas ? array_map(static fn(array $p): string => $p['siglas'], $misProgramas) : array_map(static fn(array $x): string => $x['nombre'], $ficha['imparte'] ?? []); ?>
        <p class="ayuda-form">Impartes en: <?= e(implode(', ', $mios)) ?>. Puedes actualizarlos en «Mi perfil».</p>
      <?php endif; ?>
      <?php if ($ficha !== null): ?>
        <label>Categoría<select name="categoria" required data-sin-filtro <?= !empty($ficha['categoria']) ? 'disabled' : '' ?>><option value="">Elige…</option>
          <?php foreach (Profesores::CATEGORIAS as $k => $n): ?><option value="<?= e($k) ?>" <?= ($ficha['categoria'] ?? '') === $k ? 'selected' : '' ?>><?= e($n) ?></option><?php endforeach; ?>
        </select></label>
        <label>Número de empleado<input type="text" name="num_empleado" inputmode="numeric" pattern="[0-9]{1,12}" maxlength="12" required value="<?= e((string) ($ficha['num_empleado'] ?? '')) ?>" <?= !empty($ficha['num_empleado']) ? 'disabled' : '' ?>></label>
      <?php endif; ?>
    <?php endif; ?>
    <button class="btn btn-primario btn-bloque" type="submit">Guardar y continuar</button>
  </form>
  <form method="post" action="<?= url('logout') ?>" style="margin-top:14px;text-align:center">
    <input type="hidden" name="_csrf" value="<?= e(Auth::csrfToken()) ?>">
    <button class="btn" type="submit">Cerrar sesión</button>
  </form>
</section></div>
