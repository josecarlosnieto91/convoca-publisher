# Publisher #18 — propuestas con validación previa y enrutado

Fecha: 2026-11-13
Estado: implementación fase 1

## Problema

`convoca_publisher_auto_publish` vale `true` por defecto: una instalación recién
configurada publica sola en todas las cuentas. La validación llega al enviar, cuando
Instagram ya no permite editar ni borrar. No hay forma de decir «esta entrada va solo a
las cuentas del centro».

## Alcance de esta fase

1. **Defecto seguro**: publicar deja de enviar. `auto_publish` pasa a `false` por defecto;
   activarlo es una decisión explícita.
2. **Propuestas**: al publicar (o al dispararse una programación) se crea una propuesta
   por cuenta en Convoca Publisher → Moderación. La aprobación es el envío.
3. **Preflight único**: `Preflight::validate()` calcula mensaje final, imagen, red,
   longitud y bloqueos/avisos. Lo usan la propuesta, el editor y el envío.
4. **Enrutado**: reglas categoría/etiqueta → cuentas en Configuración. Sin reglas, todas;
   con reglas y sin coincidencia, ninguna (y se explica).
5. **Límite diario por cuenta**: opción `convoca_publisher_daily_limit` (0 = sin límite).
6. **Historial**: guarda `post_id` y `permalink`; la lista enseña el enlace público.
7. **Editor**: enseña bloqueos/avisos antes de guardar, incluida la restricción de
   Instagram.

## Fuera de esta fase (issues aparte)

- Historias 9:16: requiere un tipo de envío nuevo (medio vertical, programación propia y
  soporte por red); no se resuelve con una plantilla.
- Refresh token de GMB: cambia el contrato de credenciales del canal.
- Edición del `message` de Facebook desde el historial y permisos de comentarios.
- Comentarios y mensajes directos: permisos y política de respuestas propios.

## Criterios de aceptación

- Una instalación sin opción guardada no envía nada al publicar: crea propuestas.
- Una entrada con reglas que no coinciden no genera propuestas y lo dice.
- La propuesta muestra mensaje, imagen, red y bloqueos antes de aprobar.
- Aprobar una propuesta envía con imagen y deja `post_id` + `permalink` en el historial.
- Suite, PHPCS, CI y Cobertura en verde.
