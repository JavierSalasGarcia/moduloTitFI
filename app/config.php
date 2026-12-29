<?php
/**
 * Configuración de la Plataforma FI.
 * Los valores por defecto son los del hosting de producción.
 * Para desarrollo local crea app/config.local.php (NO subirlo al hosting):
 *   <?php return ['db' => ['nombre' => 'plataforma_fi', 'usuario' => 'root', 'clave' => '']];
 */
$config = [
    'app' => [
        'nombre'  => 'Plataforma FI',
        'entidad' => 'Facultad de Ingeniería · UAEMéx',
        'url_publica' => 'https://fingenieria.mx',
        'debug'   => false,
    ],
    'db' => [
        'host'    => getenv('TRAZAFI_DB_HOST') ?: 'localhost',
        'nombre'  => getenv('TRAZAFI_DB_NAME') ?: '',
        'usuario' => getenv('TRAZAFI_DB_USER') ?: '',
        'clave'   => getenv('TRAZAFI_DB_PASSWORD') ?: '',
        'charset' => 'utf8mb4',
    ],
    'correo' => [
        'proveedor' => 'hostinger',
        'remitente' => 'contacto@fingenieria.mx',
        'nombre_remitente' => 'Traza FI',
        'api_token' => getenv('TRAZAFI_MAIL_TOKEN') ?: '',
    ],
    'archivos' => [
        // Fuera del webroot (public/), conforme a la plantilla de seguridad
        'storage'        => dirname(__DIR__, 2) . '/storage',
        // El sello oficial (cifrado) vive FUERA de public_html, junto a los demás secretos.
        'sello'          => dirname(__DIR__, 2) . '/.fi-secrets/sello.dat',
        'ext_permitidas' => ['pdf', 'jpg', 'jpeg', 'png', 'docx', 'xlsx', 'pptx', 'zip'],
        'max_bytes'      => 10 * 1024 * 1024, // 10 MB
    ],
    'cifrado' => [
        // Cifrado de campos sensibles en reposo (docs/CIFRADO_DE_DATOS.md). La llave NO se guarda en la base ni en el
        // repositorio: variable TRAZAFI_CIFRADO_LLAVE o este archivo JSON, que vive FUERA de public_html (.fi-secrets).
        'archivo'     => dirname(__DIR__, 2) . '/.fi-secrets/cifrado.json',
        // Con true, guardar un secreto sin llave configurada falla en lugar de guardarlo en claro. Activarlo una vez
        // instalada la llave y cifrados los datos existentes (tools/cifrar_totp.php).
        'obligatorio' => filter_var(getenv('TRAZAFI_CIFRADO_OBLIGATORIO') ?: '0', FILTER_VALIDATE_BOOLEAN),
    ],
    'firma_pki' => [
        // Activar únicamente después de la ceremonia institucional y de aplicar
        // database/migrations/009_firma_pades_pki.sql.
        'enabled'           => false,
        'python'            => PHP_OS_FAMILY === 'Windows' ? 'python' : '/opt/traza-fi-pades/bin/python3',
        'service_script'    => dirname(__DIR__) . '/services/pades/pades_service.py',
        // Los certificados públicos van en storage/; las llaves y contraseñas van FUERA de public_html (.fi-secrets).
        // La llave raíz NO reside en este servidor.
        'root_cert'         => dirname(__DIR__) . '/storage/pki/public/traza-fi-root-ca.crt.pem',
        'intermediate_cert' => dirname(__DIR__) . '/storage/pki/public/traza-fi-intermediate-ca.crt.pem',
        'intermediate_key'  => dirname(__DIR__, 2) . '/.fi-secrets/pki/traza-fi-intermediate-ca.key.pem',
        'intermediate_pass' => dirname(__DIR__, 2) . '/.fi-secrets/pki/intermediate-ca.pass',
        'master_key'        => dirname(__DIR__, 2) . '/.fi-secrets/pki/master.key',
        'audit_hmac_key'    => dirname(__DIR__, 2) . '/.fi-secrets/pki/audit-hmac.key',
        'user_dir'          => dirname(__DIR__) . '/storage/pki/users',
        'user_cert_days'    => 365,
    ],
    'titulacion' => [
        // Personal que valida trámites de titulación: cuentas de estas dependencias
        // (roles titular, operativo o coordinador) y los correos listados como gestores.
        'departamentos' => [
            'departamento_de_evaluacion_profesional_y_grado',
            'subdireccion_academica',
            'titular_de_la_subdireccion_academica',
        ],
        'gestores' => ['jsalasg@uaemex.mx'],
    ],
    'posgrado' => [
        // false: el módulo no aparece en el menú y sus rutas (incluidos los enlaces de firma) muestran «próximamente».
        'publicado' => true,
        // La Auxiliar de Estudios Avanzados que valida trámites de evaluación de grado: cuentas de estas dependencias
        // (roles titular, operativo o coordinador) y los correos listados como gestores.
        'departamentos' => ['coordinacion_de_estudios_avanzados', 'titular_de_la_coordinacion_de_investigacion_y_estudios_avanzados'],
        // Dependencia con la que se asigna el papel «Auxiliar de Estudios Avanzados» (Ajustes → Usuarios, o Puestos y relevos).
        'apoyo' => ['apoyo_a_grado'],
        'gestores' => ['jsalasg@uaemex.mx'],
    ],
    // Cuentas que pueden tener llave del servidor MCP (docs/MCP.md). Se amplía aquí o con el ajuste «mcp_cuentas».
    'mcp' => [
        'cuentas' => ['jsalasg@uaemex.mx'],
    ],
    'asuntos' => [
        // Se aceptan el dominio exacto y sus subdominios institucionales.
        'dominios_correo' => ['uaemex.mx', 'fingenieria.mx'],
        'max_consultas_15_min' => 120,
        // Cada oficina define su prefijo, segmento de URL y gestores. Agregar
        // oficinas aquí no requiere crear controladores ni tablas adicionales.
        'oficinas' => [
            'SA' => [
                'ruta' => 'sa',
                'nombre' => 'Subdirección Académica',
                // Quien tiene la hoja puede enviar su oficio desde el QR (docs/CASOS_DEL_CUADERNO.md).
                'recibe_oficios' => true,
                'departamentos' => [
                    'subdireccion_academica',
                    'titular_de_la_subdireccion_academica',
                ],
                'gestores' => ['jsalasg@uaemex.mx'],
            ],
            // Tickets: seguimiento de los oficios que llegan a la Subdirección y su respuesta.
            'OF' => [
                'ruta' => 'of',
                'nombre' => 'Tickets de oficios · Subdirección Académica',
                'departamentos' => [
                    'subdireccion_academica',
                    'titular_de_la_subdireccion_academica',
                ],
                'gestores' => ['jsalasg@uaemex.mx'],
            ],
        ],
    ],
];

$local = __DIR__ . '/config.local.php';
if (is_file($local)) {
    $config = array_replace_recursive($config, require $local);
}

return $config;
