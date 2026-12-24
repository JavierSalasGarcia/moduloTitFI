# Periodo y modalidad de los exámenes (licenciatura y posgrado)

Vale para el examen previo y el definitivo de los dos niveles. Indicación del responsable, 24-dic-2026.

## Reglas

- **El examen es presencial.** En línea procede solo en circunstancias especiales (una pandemia, alguien que no puede trasladarse) y viene
  **deshabilitado**. La persona explica antes su situación en la Coordinación de Estudios Avanzados (posgrado) o en el Departamento de
  Evaluación Profesional (licenciatura), que habilita la opción en su trámite. Mientras tanto, la opción no aparece.
- **Periodo de solicitudes:** por nivel y por examen. Sin fechas se reciben todo el año. Fuera del periodo no se envía la solicitud, pero sí
  se guardan borradores (posgrado) y se avanza en datos y documentos. Lo ya enviado sigue su curso, también si se modifica.
- «En línea para todos» existe para una contingencia general (pandemia, paro).
- **Examen de grado de posgrado, dos opciones** (decisión del responsable, 24-dic-2026): todo en línea, por contingencia o causa especial, y
  **un vocal a distancia** con el examen presencial, como dice el Art. 67 Bis del REA. Lo segundo se autoriza en la misma página (solo en
  posgrado): propietario de un sínodo ya propuesto, uno por examen, sin ser presidente ni secretario, con solicitud escrita 10 días hábiles
  antes. Se comprueba al autorizar y otra vez al programar (`ReglasExamen::problemasVocal`); lo dicen la invitación de ese vocal y la
  notificación al director. Columnas `vocal_*`, `plataforma` y `solicitado_el` de `exa_en_linea` (migración 140).
- Retirar la opción no cambia una solicitud que ya se envió en línea.

## Dónde

- `titulacion/configuracion/examenes` y `posgrado/configuracion/examenes`: la misma página (`Titulacion\ExamenesController`, que hereda
  `Posgrado\ExamenesController`). La ven y la cambian la Subdirección Académica y la administración, y el área de cada nivel
  (`ReglasExamen::puede`).
- Reglas en `app/Modules/Titulacion/Services/ReglasExamen.php`. Ajustes `examenes_<nivel>_<examen>_desde|hasta|en_linea`; autorizaciones por
  trámite en `exa_en_linea` (migración 139), con el motivo cifrado.
- Se comprueba en el servidor: licenciatura en `AgendaExamen::solicitar`; posgrado en `TramiteController::previo` y `sinodo` (quien se gradúa)
  y en `GestionController::previoProgramar` y `programacion` (quien programa).
- Licenciatura en línea: no se aparta ningún espacio; el lugar se guarda como «En línea (plataforma)» y dentro de una frase se escribe con
  `ReglasExamen::en()`.

## Qué dicen los reglamentos de la UAEMéx (consultados el 24-dic-2026 en cj.uaemex.mx)

| Reglamento | Qué dice |
|---|---|
| [Evaluación Profesional](https://cj.uaemex.mx/images/normatividad/phpoffice/pdf/reglamento/25.pdf) (última reforma: 31-oct-2024), Art. 4 | La sustentación puede ser presencial o por videoconferencia u otra tecnología, con interacción en tiempo real, cuando el jurado o el pasante no estén en el recinto. No exige una causa especial. El Consejo Universitario debía expedir lineamientos (transitorio Décimo); no se encontraron publicados. |
| [Estudios Avanzados](https://cj.uaemex.mx/images/normatividad/phpoffice/pdf/reglamento/18.pdf) (última reforma: 28-nov-2019), Art. 67 Bis | Con presencia física de los sinodales. Solo **uno de los vocales** puede participar a distancia: lo solicita por escrito al menos 10 días hábiles antes, la coordinación del programa analiza la justificación y lo aprueba, y el presidente firma en su lugar. No prevé un examen de grado totalmente en línea. |
| [Estudios Profesionales](https://cj.uaemex.mx/images/normatividad/phpoffice/pdf/reglamento/16.pdf) (última reforma: 28-jun-2023) | Regula la enseñanza virtual y a distancia (Art. 113 Bis), no los exámenes de titulación. |

Ninguno menciona el examen previo. La página de configuración muestra el fundamento junto a cada examen (`ReglasExamen::fundamento`).
