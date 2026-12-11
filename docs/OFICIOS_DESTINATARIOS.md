# Destinatario de los oficios de la Subdirección

Cada oficio va a **un solo destinatario**, con tres datos: **nombre** (como se imprime), **cargo** (uno o más renglones) y **correo electrónico**.

## Formulario (`sub_form.php`, `public/assets/js/oficios-lienzo.js`)

- El nombre se busca con el buscador universal de personas (`GET /oficios/subdireccion/personas`, `BuscadorPersonas`): al elegir a alguien registrado se llenan su nombre con grado, un cargo probable (`Destinatarios::sugerencia`) y el correo de su cuenta. Si no está registrada, se escriben a mano el nombre y el correo.
- Sin correo el formulario advierte que el oficio no se enviará solo y habrá que hacerlo llegar por otro medio (aviso en el formulario, confirmación al guardar y renglón «Envío» en la ficha del oficio).
- **c.c.p.** (opcional): filas de nombre y cargo, con el mismo buscador; solo se imprimen («c.c.p. Nombre.- Cargo.»), no reciben el oficio.

## Al firmar (con e.firma o autógrafa)

1. `Destinatarios::indexar` lo deja en **Avisos y eventos → Oficios** del destinatario: por cuenta, por ficha de profesor o, si el correo aún no tiene cuenta, por huella ciega del correo (le aparece cuando lo verifique). Nunca se vincula por nombre.
2. `Entrega::enviar` manda el correo con enlace a la plataforma y deja una notificación. El servicio de correo no admite adjuntos: el PDF firmado se descarga desde la bandeja de Oficios. El resultado queda en el historial (`correo`, `correo_fallo`, `sin_correo`).

## Datos

- `ofs_oficios.destinatarios` guarda un solo elemento: nombre, cargo, `usuario_id`/`profesor_id` si el correo pertenece a una cuenta o ficha, `correo_huella` (sin cuenta) y `correo_cifrado` (contexto `ofs_oficios.destinatario.correo`; el correo nunca queda en claro).
- `ofs_oficios.ccp` (migración 088): lista JSON de copias.
- Los oficios anteriores con grupos o alumnado siguen consultándose con las claves de `ofs_oficio_destinos` (`grupo`, `alumnos:S:P`).
