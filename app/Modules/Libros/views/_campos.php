<?php /** Campos de un libro. Espera $l (fila actual o arreglo vacío). */ ?>
<label>Título<input type="text" name="titulo" maxlength="500" required value="<?= e((string) ($l['titulo'] ?? '')) ?>"></label>
<label>Autor<input type="text" name="autor" maxlength="300" value="<?= e((string) ($l['autor'] ?? '')) ?>"></label>
<label>Editorial<input type="text" name="editorial" maxlength="150" value="<?= e((string) ($l['editorial'] ?? '')) ?>"></label>
<label>ISBN<input type="text" name="isbn" maxlength="60" value="<?= e((string) ($l['isbn'] ?? '')) ?>"></label>
<label>Edición<input type="text" name="edicion" maxlength="30" value="<?= e((string) ($l['edicion'] ?? '')) ?>"></label>
<label>Año<input type="number" name="anio" min="1800" max="<?= (int) date('Y') + 1 ?>" value="<?= e((string) ($l['anio'] ?? '')) ?>"></label>
<label>Unidades de aprendizaje que lo piden<input type="text" name="unidades" maxlength="1000" value="<?= e((string) ($l['unidades'] ?? '')) ?>"></label>
<label>Ejemplares requeridos<input type="number" name="requeridos" min="0" max="999" required value="<?= (int) ($l['requeridos'] ?? 2) ?>"></label>
<label><input type="checkbox" name="importacion" value="1"<?= !empty($l['importacion']) ? ' checked' : '' ?>> Es de importación (tarda más en llegar)</label>
