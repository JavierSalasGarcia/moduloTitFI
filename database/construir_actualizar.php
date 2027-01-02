<?php
/**
 * Genera database/actualizar.sql: un solo archivo, acumulativo y repetible, que lleva una base de Traza FI desde
 * cualquier versión anterior (instalada con schema.sql) hasta la actual. Se importa en phpMyAdmin (o con la consola
 * mysql) las veces que haga falta: solo crea o cambia lo que falta y no borra datos.
 *
 * Uso, cada vez que cambie alguna migración:  php database/construir_actualizar.php
 */
declare(strict_types=1);

$dir = __DIR__;

/** Fuentes en el orden en que deben aplicarse. La 008 va antes que la 007: renombra las tablas sa_* antiguas. */
$fuentes = [
    'schema_reuniones.sql', 'seed_reuniones.sql', 'schema_documentos.sql', 'schema_portal_consultas.sql',
    'migrations/006_reuniones_minutas.sql', 'migrations/008_generalizar_asuntos.sql', 'migrations/007_asuntos.sql',
    'migrations/009_firma_pades_pki.sql', 'migrations/014_seguridad_otp.sql', 'migrations/015_estructura_organizacional.sql',
    'migrations/016_profesores_por_programa.sql', 'migrations/017_titulacion.sql',
    'migrations/018_anonimato_encuestas.sql', 'migrations/019_oficios_enviados.sql',
    'migrations/020_cambio_titulares_subdireccion_investigacion.sql', 'migrations/021_cuentas_subdireccion_y_admin.sql',
    'migrations/022_genero_no_binario.sql',
    'migrations/023_justificantes_faltas.sql',
    'migrations/024_roles_multiples.sql',
    'migrations/025_historico_sistema_anterior.sql',
    'migrations/026_directorio_profesores.sql',
    'migrations/027_identidad_estable.sql',
    'migrations/028_historial_titulos.sql',
    'migrations/029_formulario_galardonados.sql',
    'migrations/030_avisos_clasificados_y_asistencias.sql',
    'migrations/031_recordatorios_y_activacion.sql',
    'migrations/032_calaveritas_convocatoria.sql',
    'migrations/033_evento_publicacion_evidencia.sql',
    'migrations/034_programa_ingenieria_civil.sql',
    'migrations/035_encuesta_privada_viajes_2027.sql',
    'migrations/036_fecha_aprobacion_protocolo.sql',
    'migrations/037_historico_protocolos.sql',
    'migrations/038_protocolos_historicos.sql',
    'migrations/039_expediente_previo.sql',
    'migrations/040_titulacion_recientes.sql',
    'migrations/041_acceso_egresados.sql',
    'migrations/042_cifrado_totp.sql',
    'migrations/043_acceso_concesiones.sql',
    'migrations/044_ingesta_documental.sql',
    'migrations/045_titulacion_expediente_final.sql',
    'migrations/046_profesor_datos_editables.sql',
    'migrations/047_registro_profesor_posgrado.sql',
    'migrations/048_posgrado_evaluacion_grado.sql',
    'migrations/049_posgrado_firmas.sql',
    'migrations/050_abandono_modalidades.sql',
    'migrations/051_constancias.sql',
    'migrations/052_constancias_plantillas.sql',
    'migrations/053_posgrado_academico.sql',
    'migrations/061_consejos.sql',
    'migrations/062_consejos_observaciones_avisos.sql',
    'migrations/063_consejos_enlaces.sql',
    'migrations/064_consejos_origen_caso.sql',
    'migrations/065_consejos_aval_condiciona.sql',
    'migrations/066_consejos_solicitudes.sql',
    'migrations/067_consejos_solicitud_observaciones.sql',
    'migrations/068_consejos_adjuntos.sql',
    'migrations/069_constancias_adjuntos.sql',
    'migrations/070_oficios_subdireccion.sql',
    'migrations/071_oficios_destinos_profesores.sql',
    'migrations/072_oficios_api_tokens.sql',
    'migrations/073_ofs_adjuntos.sql',
    'migrations/075_perfil_semestre.sql',
    'migrations/076_perfil_cambios.sql',
    'migrations/077_cuerpos_reconocimientos.sql',
    'migrations/078_plazo_verificacion.sql',
    'migrations/081_asuntos_avances.sql',
    'migrations/082_asuntos_folios_retirados.sql',
    'migrations/083_libros_donacion.sql',
    'migrations/084_puestos.sql',
    'migrations/085_puestos_pendientes.sql',
    'migrations/086_oficios_firma_autografa.sql',
    'migrations/087_oficios_destinos_correo_alumnos.sql',
    'migrations/088_oficios_ccp.sql',
    'migrations/089_firmas_autografas.sql',
    'migrations/090_titulacion_comite_modo.sql',
    'migrations/091_oficios_areas.sql',
    'migrations/092_nombre_licenciatura_ises.sql',
    'migrations/093_espacios_tipos.sql',
    'migrations/094_libros_donacion_datos.sql',
    'migrations/095_coasesoria_consejos_firma_area.sql',
    'migrations/096_posgrado_firma_direccion.sql',
    'migrations/097_posgrado_firma_codirector.sql',
    'migrations/098_validacion_cotejo_apoyo_grado.sql',
    'migrations/099_posgrado_comites_sinodo.sql',
    'migrations/100_garabato_guardado.sql',
    'migrations/101_posgrado_sinodo_reglas.sql',
    'migrations/102_consejos_redacciones_preparadas.sql',
    'migrations/103_planes_de_estudio.sql',
    'migrations/104_planes_anteriores.sql',
    'migrations/126_perfil_whatsapp.sql',
    'migrations/129_firma_lugar_y_correccion.sql',
    'migrations/130_acuerdos_evaluacion.sql',
    'migrations/131_mcp_solicitudes.sql',
    'migrations/132_mis_clases.sql',
    'migrations/133_pagos_examenes.sql',
    'migrations/134_pagos_examenes_tipos.sql',
    'migrations/135_departamento_de_contabilidad.sql',
    'migrations/136_pagos_examenes_fechas.sql',
    'migrations/137_avisos_de_firma.sql',
    'migrations/138_correos_retenidos.sql',
    'migrations/139_examenes_en_linea.sql',
    'migrations/140_vocal_a_distancia.sql',
    'migrations/141_alerta_de_asistencia.sql',
    'migrations/143_sin_catalogo_de_grupos.sql',
    'migrations/144_anotacion_de_sesion.sql',
    'migrations/145_parciales_del_grupo.sql',
    'migrations/146_acreditaciones_comision_y_cedulas.sql',
    'migrations/147_ayuda_videos.sql',
    'migrations/148_pagos_examenes_profesor.sql',
    'migrations/149_correos_alumnos.sql',
    'migrations/150_correos_de_avisos.sql',
    'migrations/151_asuntos_oficio_por_qr.sql',
    'migrations/152_ayuda_videos_vertical.sql',
    'migrations/153_oficios_series_comision_constancia.sql',
    'migrations/154_oficios_versiones.sql',
    'migrations/155_oficios_entregas.sql',
    'migrations/156_oficios_externos.sql',
    'migrations/157_reins_traslapes.sql',
    'migrations/158_reins_historial.sql',
];

/** Sentencias de las fuentes que no son repetibles por sí mismas: se ejecutan solo si hace falta. */
$protegidas = [
    'schema_reuniones.sql' => [
        "ALTER TABLE usuarios\n  MODIFY COLUMN rol enum('admin','titular','operativo','profesor','alumno','coordinador')\n  NOT NULL DEFAULT 'operativo';"
        => "SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios MODIFY COLUMN rol enum(''admin'',''titular'',''operativo'',''profesor'',''alumno'',''coordinador'') NOT NULL DEFAULT ''operativo''', 'DO 0')\n"
         . "          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios' AND COLUMN_NAME = 'rol' AND COLUMN_TYPE NOT LIKE '%coordinador%');\n"
         . "PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;",
    ],
    'migrations/014_seguridad_otp.sql' => [
        "ALTER TABLE usuarios_codigos_otp\n  MODIFY COLUMN codigo VARCHAR(255) NOT NULL;"
        => "SET @s = (SELECT IF(COUNT(*) > 0, 'ALTER TABLE usuarios_codigos_otp MODIFY COLUMN codigo VARCHAR(255) NOT NULL', 'DO 0')\n"
         . "          FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'usuarios_codigos_otp' AND COLUMN_NAME = 'codigo' AND (DATA_TYPE <> 'varchar' OR CHARACTER_MAXIMUM_LENGTH < 255));\n"
         . "PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;",
    ],
];

$salida = "-- ============================================================================================================\n"
    . "-- Traza FI · Actualización acumulativa de la base de datos (generada: " . date('Y-m-d H:i') . ")\n"
    . "--\n"
    . "-- Lleva la base desde cualquier versión anterior hasta la actual. Es repetible: se puede importar las veces que\n"
    . "-- haga falta (phpMyAdmin → Importar, o mysql < actualizar.sql); solo crea o cambia lo que falta y no borra datos.\n"
    . "-- Requiere una base ya instalada con schema.sql. No editar a mano: se genera con database/construir_actualizar.php\n"
    . "-- a partir de las migraciones (" . count($fuentes) . " fuentes, en orden).\n"
    . "-- ============================================================================================================\n\n"
    . "SET NAMES utf8mb4;\n\n";

foreach ($fuentes as $f) {
    $sql = file_get_contents($dir . '/' . $f);
    if ($sql === false) {
        fwrite(STDERR, "No se encontró $f\n");
        exit(1);
    }
    $sql = str_replace("\r\n", "\n", $sql);
    foreach ($protegidas[$f] ?? [] as $original => $protegida) {
        if (!str_contains($sql, $original)) {
            fwrite(STDERR, "La sentencia protegida de $f cambió; revisa construir_actualizar.php\n");
            exit(1);
        }
        $sql = str_replace($original, $protegida, $sql);
    }
    $sql = preg_replace('/^\s*SET NAMES [^;]+;\s*$/mi', '', $sql) ?? $sql;
    $sql = str_replace("'SELECT 1'", "'DO 0'", $sql);   // «no hacer nada» sin dejar resultados vacíos en phpMyAdmin
    $salida .= "-- ------------------------------------------------------------------------------------------------------------\n"
        . "-- $f\n"
        . "-- ------------------------------------------------------------------------------------------------------------\n"
        . rtrim($sql) . "\n\n";
}

file_put_contents($dir . '/actualizar.sql', $salida);
echo 'database/actualizar.sql: ' . number_format(strlen($salida)) . " bytes, " . count($fuentes) . " fuentes\n";
