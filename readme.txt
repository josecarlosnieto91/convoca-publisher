=== Convoca Publisher ===
Contributors: josecarlosnietoramos
Tags: social-media, publishing, scheduling, telegram, mastodon
Requires at least: 6.4
Tested up to: 7.2
Requires PHP: 8.2
Stable tag: 1.24.36
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Auto-publish WordPress posts to social media.

== Description ==

Automatically publish your WordPress posts to social media. No subscriptions, no external dependencies. Tokens are encrypted with AES-256-GCM.

Supported networks: Facebook, Instagram, LinkedIn, Twitter/X, TikTok, Google My Business, Telegram, Mastodon.

* Automatic publishing when a post is published
* Metabox with per-network checkboxes, status, and scheduling
* Customizable message templates per channel
* Variables: {title}, {titulo_negrita}, {excerpt}, {entradilla}, {url}, {hashtags}, {date}, {author}, {featured_image}, {categorias}, {categorias_hashtags}, {etiquetas}, {sitio}, {autor_url}
* Automatic retry queue (max 5 attempts)
* History of the last 200 posts
* REST API for external integrations
* Tokens encrypted with AES-256-GCM

PRO features (require a license):
* Social media post scheduling
* Scheduled publishing queue and advanced retries
* PRO networks: Telegram, Mastodon, TikTok and Google My Business (up to 5 accounts per network)

= External Services =

This plugin connects to the APIs of the configured social networks (Facebook, Instagram, LinkedIn, Twitter/X, TikTok, Google My Business, Telegram, Mastodon) to publish content. Credentials are stored encrypted locally. It may also contact getconvoca.app to validate PRO licenses.

== Installation ==

1. Upload the `convoca-publisher` folder to `/wp-content/plugins/`
2. Activate the plugin from the Plugins menu
3. Connect your social networks in Settings > Convoca Publisher

== Changelog ==

= 1.24.36 = (2027-01-02)
* **Compatibilidad** — `Tested up to: 7.2`. Sin cambios funcionales.

= 1.24.35 = (2027-01-01)
* **publisher#129** — El éxito de un reintento no marcaba la cuenta como enviada ni dejaba historial; el cron volvía a publicar.
* **publisher#130** — «Publicar solo en el canal de pruebas» y la simulación REST no usaban las cuentas y la política reales.
* **publisher#131** — «Compartir ahora» no daba el motivo del fallo, salía en borradores y no respetaba las cuentas desmarcadas.
* **publisher#132** — `composer test:cs` (formateador que siempre fallaba) retirado y documentado.
* **publisher#133** — `readme.txt` con la versión, los requisitos del CI, 5 intentos, las 14 variables y el changelog al día.
* **publisher#134** — Sin licencia PRO se ofrecían (y guardaban) cuentas de redes PRO entre los canales de la UI.
* **publisher#135** — Guardar Plantillas reseteaba otros ajustes y no llegaba a las redes sin cuenta.
* **publisher#136** — Historial: el motivo del fallo no se veía, los chips no llevaban su clase y el aviso de reenvío remitía a un dato ausente.
* **publisher#137** — Formularios sin nombre accesible (axe `label`/`select-name`) en Plantillas, Probar, Configuración, Cola y editor.
* **publisher#138** — Sin confirmación al guardar en Configuración, Plantillas y Probar (`$_POST['submit']` tras el redirect).
* **publisher#139** — Desbordes horizontales a 320 px en la cola y en los selectores (Cola a 320/320 con el enlace «Hoy» de vuelta).
* **publisher#140** — El aviso de reintentos salía en todo wp-admin, reaparecía al descartarlo y contaba intentos como «publicaciones».
* **publisher#141** — Un error de validación de la cuenta era un `wp_die` y perdía lo escrito.
* **publisher#142** — La ficha no mostraba el resultado de «Verificar conexión» y arrastraba `guardado=1`.
* **publisher#143** — Moderación con estilos en línea, tabla sin `scope` y acciones con otro nombre que las propuestas.
* **publisher#144** — Fechas en bruto y cuentas nombradas por su id en historial, cola, moderación, panel y chips del calendario.
* **publisher#145** — Textos auxiliares de 11 px y gris de red por debajo de AA.
* **publisher#146** — Probar nombraba un botón inexistente, pintaba la simulación con ❌ y enseñaba el id interno.
* **publisher#147** — Calendario de la cola sin manejo por teclado ni nombres en los controles.
* **publisher#148** — Sin aviso al borrar cuenta ni al tocar el límite, y el alta nueva llegaba con el nombre puesto.
* **publisher#149** — Aviso de privacidad duplicado en Configuración y salto h1 → h3.
* **publisher#150** — Guía sin decisión de plantilla de cuenta.
* **publisher#151** — Menú con submenú duplicado, vocabulario sin unificar, errores de red en inglés sin qué hacer (en los siete canales) y filtro «Red» con ids.
* **publisher#152** — «Qué hace cada cuenta» sin estado vacío ni enlace a Canales.
* **publisher#153** — Entidades HTML guardadas salían tal cual en las redes sin HTML.
* **publisher#154** — Límite real de TikTok y recorte por caracteres en X, GMB y TikTok.
* **publisher#155** — Hashtags inválidos (`#`, emoji, «C++») y tope de 5 contando descartados.
* **publisher#156** — El texto alternativo de la imagen destacada no llegaba a Mastodon ni a X; contrato de canales con `$image_alt`.
* **publisher#157** — `.pot` regenerado con las cadenas de todo el plugin (622 mensajes) y guardián que lo compara con el código.
* **publisher#158** — Enlace a la documentación de TikTok (`doc`, no `documentation`).
* **publisher#159** — README con la versión, requisitos reales, 8 redes en 7 canales y enlaces del proyecto.
* **publisher#160** — Criterio de tildes de los hashtags sin documentar.
* **publisher#161** — Catálogo en_US completo (56 cadenas nuevas) y `.mo` recompilado.
* **publisher#163** — El botón «Hoy» del calendario de la Cola se pintaba como texto con la URL y desbordaba a 320 px (regresión).

= 1.24.34 = (2026-12-22)
* **H-032** — El recolocado por espaciado pospone sin fin una entrada programada con varias cuentas
* **H-033** — «Compartir ahora» publica borradores/privados y se salta moderación y observar
* **H-123** — Los tokens de los perfiles se sanitizan con sanitize_text_field y se corrompen
* **H-124** — El token de página de Facebook vuelve a la query string al comprobar Instagram
* **H-125** — Los reintentos automáticos publican sin la imagen destacada
* **H-126** — La desinstalación deja meta de entradas, adjuntos y transients (incluido un access token)
* **H-127** — La vista previa y el contador de la pestaña Plantillas no pueden funcionar
* **H-128** — La pestaña de Moderación hace un HEAD síncrono por propuesta al abrirse
* **H-130** — Catálogo inglés desfasado, cabecera POT con slug ajeno y .distignore deja pasar el plan interno

= 1.24.33 = (2026-12-15)
* **Estado `observar` por cuenta.** Una cuenta marcada «Observar (registra sin publicar)» deja
* `Policy`: combinaciones con `observar`, en modo `auto`/`cola` y con/sin licencia, y que la
* Integración con canal doble: `observar` → 0 llamadas y 1 fila `observado`; pasar a `auto` publica una

= 1.24.32 = (2026-12-07)
* **Catálogo gettext al día.** El `.pot` se regenera con `wp i18n make-pot` contra la versión

= 1.24.31 = (2026-12-06)
* **`.pot` regenerado.** Estaba congelado en 565 cadenas y le faltaban las de esta tanda («Esa fecha
* Cuatro cadenas desaparecen porque **ya no existen en el código**: las de la validación antigua de
* **El `.po` en inglés se queda como está**, con sus 451 traducciones. `msgmerge` marcaba 57 como

= 1.24.30 = (2026-12-06)
* **Los ajustes de una cuenta van por el plugin, no por un filtro global (#126).** Hasta ahora
* **Y los 33 accesos a credenciales de los canales pasan por `Ajustes::texto()`.** Antes cada canal

= 1.24.29 = (2026-12-06)
* **`$cuenta[0]` sobre una clave que no es texto (#71, #50).** Cuatro sitios comprobaban si la clave
* **La migración no marca la versión si la limpieza falla (#74).** Se limpiaban los ganchos heredados
* **Reprogramar valida la fecha (#51).** `createFromFormat` normaliza en silencio: `2030-02-31T10:00`
* **Las constantes de versión mínima dicen lo mismo que la cabecera (#58).** Decían PHP 8.0 y WP 6.0
* **Las clases propias se cargan después de la guarda del núcleo (#59).** Antes se cargaban las 17
* **`</td>` de más en la pestaña Probar (#55).** El navegador lo perdona y lo esconde; ahora una prueba

= 1.24.28 = (2026-12-06)
* **El extracto quita también los shortcodes que no están registrados (#76).** En 1.24.27 se añadió
* **El doble de `strip_shortcodes` de las pruebas mentía.** Quitaba cualquier `[...]` mientras

= 1.24.27 = (2026-12-06)
* **Las plantillas sustituyen una sola vez (#75).** `str_ireplace` con arrays sustituye en secuencia:
* **El extracto no arrastra los filtros de todo el sitio (#76).** `get_the_excerpt()` está pensado para
* **Sobre la sospecha de XSS del informe: falsa.** `assets/js/metabox.js` usa `textContent` en todas

= 1.24.26 = (2026-12-06)
* **Los mensajes de las API se convierten en texto una sola vez (#123, #109).** `Respuestas::mensaje()`
* **El aviso del registro comprueba que el transient sea un array (#109).** Indexarlo a ciegas daba un
* **La vista de canales ya no concatena antes de `esc_html` (#123).** El informe sospechaba XSS; se

= 1.24.25 = (2026-12-06)
* **El enrutado dice por qué una entrada se queda sin destino (#92).** Cuando la regla de una
* **Probar un canal exige poder editar la entrada (#89).** `manage_options` daba derecho a probar con

= 1.24.24 = (2026-12-06)
* **Las credenciales tienen una sola puerta (`Ajustes`).** Leer, limpiar y validar estaban repartidos
* **#56** — El registro de opciones usaba `sanitize_text_field` para los tokens, que está hecho para
* **#106** — `get_option()` devuelve `mixed` y una función `: string` no lo garantizaba: un array
* **#125** — `validate_settings` de LinkedIn solo miraba que no estuviera vacío. Ahora dice qué
* **#124** — El token de TikTok se medía con umbrales mágicos (20 a 512 caracteres). Un JWT de
* **Los errores de las API ya no llevan secretos (#72).** `Secrets::redact()` cubre ahora también
* **Y no tienen tamaño libre (#73).** Los textos de error se recortan a 500 caracteres con «…» al

= 1.24.23 = (2026-12-06)
* **La cola no vuelve a pedir cien veces lo mismo (#91).** `needs_help()` precargaba la meta post a
* **El límite de `overdue()` llega a la consulta (#90).** Traía hasta el tope global para devolver
* **«Recuperar todos» no encadena doscientos envíos en una petición (#52).** Cada envío habla con una
* **El historial tiene un solo escritor (#57).** `Retry::log_rejection()` escribía la opción por su

= 1.24.22 = (2026-12-06)
* **Las respuestas de las API se miran antes de indexarlas (#122).** Un cuerpo que no era JSON daba
* **Un `details` de Google con otra forma no revienta (#110).** `(string)` de un array lanzaba «Array to
* **El envío manual de lo atrasado comprueba la capacidad del post (#53).** Pedía `manage_options` y
* **El aviso de «guardado» de la vista de canales queda documentado (#88).** Solo se lee como booleano,

= 1.24.21 = (2026-12-06)
* **Los enlaces que abren pestaña nueva llevan `rel` (#54, #107).** Catorce enlaces del panel y de las
* **El calendario no desborda al mes siguiente (#108).** `queue_week_start()` acotaba el día a 31, así

= 1.24.20 = (2026-12-06)
* **El reintento de Mastodon no publica dos veces (#115).** La `Idempotency-Key` se generaba nueva
* **La imagen de Mastodon va con su tipo real (#116).** Se mandaba siempre como `image.jpg` /
* **Y si la imagen no sube, se avisa (#116).** El estado sale sin foto con un aviso en el

= 1.24.19 = (2026-12-06)
* **La limpieza de duplicados solo corre si el índice no existe (#84).** Era un `DELETE` a ciegas
* **Por tandas y con rastro.** `LIMIT 500` por vuelta, tope de 200 tandas, y las filas retiradas

= 1.24.18 = (2026-12-06)
* **La copia JPEG de Google no se pisa ni se lee a medias (#101).** Dos publicaciones simultáneas
* **Tope antes de convertir (#101).** Más de 20 MB o más de 8.000 px de lado: no se convierte. Una
* **`meta_value` se compara como número (#82).** La columna es `LONGTEXT` y el `<=` la comparaba

= 1.24.17 = (2026-12-06)
* **La clave de caché del token de Google ya no se deriva de los secretos (#102).** Era
* **Los avisos de moderación son de quien los provoca (#45).** El transient era global: dos personas
* **El estado de verificación se guarda redactado y con cerrojo (#46, #48).** El mensaje de la API

= 1.24.16 = (2026-12-06)
* **Los ids de Meta van codificados en la URL (#99).** `page_id` e `ig_id` venían de Ajustes y se
* **La imagen tiene que ser pública para viajar a Meta (#100).** Meta la descarga desde sus
* **Un `HEAD` sin respuesta ya no bloquea el envío (#65).** `url_status()` devuelve 0 cuando no pudo

= 1.24.15 = (2026-12-06)
* **La cola filtra por fecha en el SQL, no en PHP (#104).** `retry_entries()` traía 100 filas y
* **Los títulos se piden en bloque (#104, #105).** `_prime_post_caches()` sobre los `post_id` de la

= 1.24.14 = (2026-12-06)
* **El historial de envíos ya no pierde entradas (#70, #86).** Era leer, añadir y escribir sobre una
* El almacén sale de `Publisher` (`includes/class-historial.php`): la clase pasaba del umbral de

= 1.24.13 = (2026-12-06)
* **La cola de reintentos usa un solo reloj (#87).** `last_attempt` se escribía con
* **La programación se lee en la zona del sitio (#66).** El campo es `datetime-local` y `strtotime`
* **El historial no se desplaza dos horas (#103).** Se escribía en hora local y se leía con

= 1.24.12 = (2026-12-06)
* **Los errores de las redes ya no pueden llevarse el token (#83, #97, #98).** `Crypto::redactar()`
* Se aplica en el **único punto** por el que pasan todos los canales antes de ir al historial, al

= 1.24.11 = (2026-12-06)
* **El programado ya no publica dos veces (#81).** Dos vueltas del cron solapadas elegían la misma
* **El hueco de espaciado se reserva antes de publicar (#85).** Se anotaba después del envío: si el

= 1.24.10 = (2026-12-06)
* **La comprobación de imagen ya no puede ir a la red interna (#64).** `wp_remote_head` aceptaba
* **`save_post` no escribe en revisiones ni en tipos sin metabox (#67).** Se comprueban
* **Compartir exige capacidad de publicar (#69).** El AJAX validaba el nonce pero no el permiso, y

= 1.24.9 = (2026-12-06)
* **La prueba de publicación exige permiso (#42).** El nonce probaba la intención, no el permiso:
* **El reenvío valida canal y entrada (#43, #44).** El canal tiene que ser una cuenta de este plugin
* **La redirección tras verificar no se rompe sin `Referer` (#47).** `wp_get_referer()` puede
* **La desinstalación no borra claves ajenas (#49).** El `_` de `convoca_publisher_dismiss_%` es

= 1.24.8 = (2026-12-06)
* **Telegram ya no interpreta marcado ajeno (#119).** Tras `html_entity_decode` el texto se pasa
* **`parse_mode` y `visibility` con lista blanca (#118).** Un valor inventado en Ajustes hacía que
* **El servidor de Mastodon se valida (#117).** Se exige HTTPS y destino público con
* **LinkedIn corta por caracteres (#120).** `substr` partía el UTF-8 a mitad de emoji y el JSON
* **LinkedIn solo manda `originalUrl` si es pública (#121).** Cualquier otro valor hacía que la red

= 1.24.7 = (2026-12-06)
* **El canal recibe el token en claro (#40).** El perfil guarda las credenciales cifradas
* **Dos publicaciones seguidas no se pisan (#40).** Un contador de profundidad por opción evita

= 1.24.6 = (2026-11-28)
* **Un reintento por entrada, cuenta y estado.** Índice único en la tabla y migración que limpia

= 1.24.5 = (2026-11-28)
* **Dos trabajadores ya no publican la misma entrada dos veces.** Cerrojo `GET_LOCK` por entrada y

= 1.24.4 = (2026-11-28)
* **El filtro `channels` del REST ya no publica a mano.** Pasa por el camino normal: políticas,

= 1.24.3 = (2026-11-28)
* **La prueba de un canal ya no publica en los demás.** El REST llama a `publish_test()` y no al

= 1.24.2 = (2026-11-24)
* **La copia JPEG de una imagen webp salía en webp.** El editor de imágenes de WordPress

= 1.24.1 = (2026-11-24)
* **El cifrado de credenciales tumbaba el sitio al guardar opciones.** El hook `pre_update_option`
* **Se mantiene el cifrado de los `*_secret`** (client secret de OAuth) en opciones y perfiles.
* El cifrado de tokens guardados con `update_option()` **ya funcionaba** en 1.23.1. La evidencia de

= 1.24.0 = (2026-11-24)
* **Renovación automática del token de Google My Business (#26).** Con `refresh token`, `client ID` y
* **La pantalla de conexión dice qué pasa con el token.** Sin refresh token avisa de que caduca en una
* **Los tokens guardados con `update_option()` se guardan cifrados (#25).** El hook
* **La clase del canal de GMB lee las credenciales del perfil (#26).** Leía solo opciones globales que
* **GMB publica con la foto aunque la destacada sea webp (#24).** La API solo acepta JPEG/PNG y devolvía
* **Los errores de GMB traen el detalle de Google.** Un 400 incluye `status` y `details[].reason`; un 401

= 1.23.1 = (2026-11-24)
* **Google My Business rechazaba todos los envíos (#22).** Se mandaba `alertType` con
* **La cola de reintentos ya no se duplica.** `Retry::enqueue()` insertaba una fila por cada fallo;
* **El reintento desde el historial tiene tope y backoff.** Antes recorría todas las filas fallidas
* Los pendientes duplicados que ya existen se pueden consolidar sin tocar datos de publicación; la

= 1.23.0 = (2026-11-23)
* **Modo de publicación y estado por cuenta (#20).** Dos modos: `automático` (gratis; al publicar
* Ajustes enseña el modo y el estado de cada cuenta en una sola tabla. La migración traduce la
* `_convoca_publisher_sent` guarda, por cuenta, cuándo salió la entrada, con su id y su permalink.
* **`manual` ya no ensucia la cola.** Antes, una cuenta que no debía publicarse sola generaba un
* **Perder la licencia no publica lo que estaba en revisión.** Sin PRO, las cuentas en «revisar» se
* El editor dice qué va a pasar con cada cuenta y sigue enseñando los fallos reales de envío.

= 1.22.24 = (2026-11-13)
* **propuestas con validación previa y enrutado**
* Publicar crea propuestas con preflight; auto_publish deja de ser el defecto; enrutado por categoría/etiqueta y límite diario.

= 1.22.23 = (2026-11-13)
* **guia de Facebook, Instagram y Google My Business completa**
* Documenta el allowlist de GMB, las tres APIs, la caducidad real del token y los requisitos de Instagram.

= 1.22.22 = (2026-11-02)
* **la pestaña de la cola sale a `Vista_Cola`**: doce métodos y 475 líneas menos en `class-admin.php`
* Verificado por captura: las ocho pantallas del panel salen **idénticas byte a byte**.

= 1.22.21 = (2026-11-02)
* **los cuatro manejadores de la cola devuelven un resultado.** La lógica sale a `Manejador_Cola`
* **Consecuencia, y es la que se buscaba:** el camino feliz ya se puede probar. Antes, ejecutar un
* Quitar de la cola un envío que ya no estaba **lo dice** en vez de contestar «quitado»: el aviso

= 1.22.20 = (2026-11-02)
* **la pestaña de ajustes sale a `Vista_Ajustes`**: 121 líneas de vista menos.

= 1.22.19 = (2026-11-02)
* **las pantallas de canales salen a `Vista_Canales`**: la pestaña, la ficha de una cuenta y su

= 1.22.18 = (2026-11-02)
* **la pestaña de plantillas sale a `Vista_Plantillas`**, con sus dos ayudantes (`herramientas`

= 1.22.17 = (2026-11-02)
* **el registro de publicaciones y la cola de moderación salen de `Admin`** a `Vista_Registro`:

= 1.22.16 = (2026-11-02)
* **la guía de configuración sale de `Admin`**: era el método más largo de la clase que no tocaba

= 1.22.15 = (2026-11-02)
* **suelo de PHP a 8.2**: Core lo exige desde 2.3.55 (la librería de QR que ahora comparte pide 8.2). Declararlo evita prometer una versión en la que el plugin no puede funcionar.

= 1.22.14 = (2026-11-01)
* **las reglas de Instagram y los tipos del calendario**

= 1.22.13 = (2026-10-26)
* **contenedor y arnes de pruebas**
* El contenedor se puede soltar para probar el arranque.
* Los tres dobles del arnes copian el contrato real.

= 1.22.12 = (2026-10-20)
* **El plugin seguía cargándose sin el núcleo.** El aviso existía, pero colgado de `plugins_loaded` y
* La comprobación pasa a ser por clase (`Convoca\Core\Utils`) y no por la constante

= 1.22.11 = (2026-10-16)
* **El ✅ de un canal salía sin haber comprobado nunca la credencial (issue #10).** `channel_status()`
* El test que daba por bueno el ✅ sin verificar se ha reescrito (codificaba el defecto) y se añade el

= 1.22.10 = (2026-10-16)
* **`composer test` moría antes de llegar a las pruebas (issue #9).** Empezaba por `test:cs`, el formateador
* El formateador queda **fuera** de `composer test` (sigue disponible en `test:cs` y `test:cs-fix`), con el

= 1.22.9 = (2026-10-15)
* **La traducción inglesa que viajaba con el plugin era de un mes antes que su catálogo.** El `.mo` era del
* **`CatalogoDeTraduccionTest`**: comprueba que cada `.po` y el `.pot` compilan con `msgfmt -c` y que el `.mo`
* **El reparto gratis/PRO de las redes ya existe en el código (#core17).** La web vende «3 redes gratis
* **Aviso en el panel** diciendo qué cuatro redes van con la licencia, para que no parezcan un fallo.
* Pruebas `tests/Unit/CanalesLicenciaTest.php`: sin licencia quedan Facebook (con Instagram), LinkedIn y X;
* **Un cron de una versión anterior seguía corriendo cada hora.** `convoca_publisher_retry_process`
* `MigradorDeGanchosHeredadosTest`: limpia al cambiar la versión; **no** repite con la versión al día;
* **Desinstalación**: se limpian todas las tareas programadas del plugin (antes se quedaban puestas y
* **`PHP Deprecated` en el historial de publicación**: el enlace «editar» de cada fila pasaba
* `EnlacesDeEdicionTest` (probado en negativo: con el defecto repuesto, falla).
* **Estilo y conformidad con el estándar del ecosistema (sin cambios de comportamiento).**
* Nuevo job de **PHPCS** en el CI, sin `|| true`.
* **El nombre de un cliente aparecia en el producto**: los ejemplos de nombre de cuenta

= 1.22.2 = (2026-09-23)
* **Los dos botones de la página de historial no funcionaban**: los enlaces apuntaban a `admin.php?action=convoca_publisher_delete_log` / `…_retry_log`, pero los handlers seguían registrados como `admin_action_cp_delete_log` / `admin_action_cp_retry_log`. El desajuste venía del refactor de prefijos, que renombró enlaces y nonces pero no los `add_action()`. Ahora «Limpiar historial» y «Reintentar» hacen lo que dicen.
* Cuatro acciones AJAX sin ningún productor y sin nonce que se genere en el plugin: `clear_log`, `republish`, `dismiss_notice` y `test_publish` (esta última, además, se saltaba el canal de pruebas). Se conservan sus flujos reales: el enlace de limpiar historial, el formulario de prueba y «Compartir ahora».
* El botón «Republicar» del metabox, al que no escuchaba ningún JavaScript.
* Auditoría completa y decisiones en `docs/deuda-tecnica.md`.

= 1.22.1 = (2026-09-23)
* Los identificadores internos pierden el prefijo `cp_`: 10 acciones `admin-post`, 6 acciones AJAX, 5 campos de formulario, sus atributos `data-*` y la constante `CP_MIN_WP` pasan a `convoca_publisher_*` / `CONVOCA_PUBLISHER_MIN_WP`.
* Verificado sobre WordPress real: los 10 + 6 ganchos cargan con el nombre nuevo, no queda ninguno con el viejo, los nonces validan y el panel registra sus páginas.
* Se conserva `cp_test_reset()`, ayudante del propio banco de pruebas (no es API ni identificador de producto).
* Telegram no activaba el modo HTML cuando la opción estaba vacía y el `<b>` se veía como etiqueta; una opción vacía vuelve a significar HTML.
* Mastodon no acepta HTML al publicar (su API recibe texto plano), así que el título en negrita queda solo para Telegram.
* En las redes que interpretan HTML, los valores que vienen de la entrada se escapan (una sola vez) para que un `&` o un `<` no rompan el mensaje.
* Nueva variable `{titulo_negrita}`: el título en negrita en las redes que admiten formato (Telegram en modo HTML y Mastodon) y tal cual en las demás, para que una misma plantilla valga en todas.
* El enlace ya no sale dos veces: Telegram, Mastodon y X solo lo añaden si el mensaje no lo lleva ya.
* Los hashtags repetidos salen una sola vez: dos etiquetas que normalizan al mismo hashtag ya no lo duplican, y el tope de 5 cuenta hashtags distintos.
* Guardar una plantilla daba un error 500 (bucle infinito en el saneador del intervalo de la cola).
* La sección del editor pasa a llamarse «Publicar en RRSS» y su texto ya no miente: dice la verdad según el ajuste de auto-publicación.
* **Iconos de red propios** en SVG (sin peticiones externas), en la lista de canales y en la cabecera de cada cuenta.
* Una clase nueva no se cargaba en producción (el mapa de autoload desplegado estaba desactualizado); ahora las clases se cargan directamente, sin depender del paso de construcción.
* Dos variables nuevas: `{categorias_hashtags}` (primeras 5 categorías como hashtags) y `{entradilla}` (el texto anterior a «seguir leyendo», o el extracto si no lo lleva).
* Las variables se sustituyen sin distinguir mayúsculas: un `{Title}` ya no se publica literal.
* `{categorias}` se comía el prefijo de `{categorias_hashtags}`; ahora se sustituye de la variable más larga a la más corta.
* Catálogo regenerado y al día (453 cadenas), con las traducciones difusas corregidas a mano.
* La verificación de Instagram decía que la publicación por API no estaba implementada (desde la 1.17.0 sí lo está); corregido en el origen.
* **Canal de pruebas**: en la pestaña Probar se puede elegir un único canal de destino (recomendado: un Telegram propio) para probar sin publicar en las redes reales. Sin canal elegido, se comporta como antes y avisa de que publica en las redes configuradas.
* **Instagram se publica de verdad**: el canal de Facebook publica ahora también en Instagram con el flujo oficial de Meta (contenedor de medios y publicación). Sin imagen destacada no se intenta; si Instagram falla, el muro de Facebook ya publicado no se duplica.
* Instagram deja de anunciarse como si publicara: la verificación pregunta ahora a Meta de verdad y confirma el ID, el permiso de publicación y la cuota restante de 24 h.
* El aviso de caducidad de Facebook era falso: los tokens de página de larga duración no caducan, así que Facebook pasa a «no caduca».
* La pantalla de un canal mostraba un campo de plantilla vacío que no hacía nada; ahora no aparece.
* Cuatro variables nuevas: `{categorias}`, `{etiquetas}`, `{sitio}` y `{autor_url}`. La categoría por defecto del sitio se ignora para no publicar «Uncategorized» en cada envío.
* **Insertar variables con botones**: cada campo de plantilla trae botones para insertar las siete variables y volver a la plantilla de fábrica de esa red.
* **Contador y vista previa por red**: panel de vista previa con la entrada que se elija; el contador usa las reglas reales de cada red (en X muestra exactamente los caracteres que se enviarán).
* **Plantillas multilínea**: los tres niveles (global, red y cuenta) pasan de campo de una línea a área de texto.
* **Plantilla de fábrica visible**: cada red muestra bajo su campo cuál es su plantilla por defecto y si ahora mismo usa esa o la global.
* La plantilla de fábrica de X pasa a ser corta y sin hashtags (no caben con el enlace).
* La prueba de publicación no listaba las entradas (el desplegable salía vacío); ahora lista las entradas publicadas de verdad.
* Traducción completa del plugin al inglés (en_US).
* Las traducciones al inglés viajan en el repositorio, de modo que un paquete hecho desde el repo ya no sale sin inglés.
* Refactor interno del historial (sin cambios de comportamiento).
* Los avisos de validación (falta de imagen destacada, título vacío o recortado) ya no aparecen como envíos fallidos en el historial.
* **Historial con filtros** por red, cuenta y resultado.
* **Reintento individual**: se puede reintentar un envío concreto desde el historial, sin tocar las demás cuentas.
* La pestaña Guía explica primero cómo funciona el plugin (varias cuentas por red, de dónde sale el mensaje, la cola y qué pasa cuando algo falla) antes de los pasos de cada red.
* Formateo del código base (sin cambios de comportamiento).
* El aviso de envíos parados contaba solo los que cabían en la lista (decía «5» con ocho parados); ahora cuenta el total real.
* El widget mostraba la misma entrada dos veces (programada y con reintento vivo) y pintaba como fallidos los avisos del propio plugin.
* **Widget de escritorio**: de un vistazo, lo que salió, lo que se quedó atascado y lo último. Si hay algo parado, avisa y lleva a la cola.
* El plazo de caducidad ahora refleja el token real de cada red: TikTok (~24 h) y Google My Business (~1 h) caducan de verdad y ya no figuran como «no caduca».
* **Aviso de caducidad de credenciales**: el canal avisa antes de que su token caduque («caduca pronto», «puede haber caducado») en vez de enterarse por un envío perdido. No inventa fechas, y las redes cuyo token no caduca (Telegram, Mastodon) no dan avisos falsos.
* Un envío que fallaba se perdía: ahora se reintenta hasta cinco veces y, agotadas, queda a la vista para darle salida.
* La cola muestra lo que se quedó atrasado (cron sin correr, sitio caído, espaciado).
* Aviso por correo (configurable) cuando un envío no sale tras varios intentos.
* **Compartir por cuenta**: botón «compartir ahora en esta cuenta» en el editor y acción en el listado de entradas, con un único camino de publicación.
* **Mensaje propio de la entrada** con vista previa real y contador por red; manda sobre la plantilla de la cuenta.
* **Reglas por red**: límites (duros y recomendados), peso de los enlaces según la red y recorte que conserva el enlace; lo que no cabe ya no falla en silencio.
* La vista de semana de la cola no avanzaba de semana (volvía a la primera del mes).
* El aviso de privacidad y el enlace de ajustes mandaban a una pestaña con otro nombre; ahora llevan a «Configuración».
* **Calendario de cola**: rejilla de mes y semana con los envíos de cada día, lo que espera turno, lo atascado y lo último que salió.
* **Reprogramar arrastrando**: se puede mover un envío a otro día (o con formulario de fecha/hora), quitarlo de la cola y recolocar ahora.
* El espaciado entre envíos se configura en la pestaña Configuración.
* **Cola unificada**: junta los envíos programados, los reintentos y lo ya enviado en una sola vista.
* **Espaciado entre envíos**: los envíos programados se reparten en el tiempo (sin espaciado, 15 o 30 min, 1 o 2 horas) en lugar de salir todos a la vez.
* La pestaña de plantillas listaba por cuenta y guardaba opciones que el publicador no leía; ahora lista por red y explica los tres niveles.
* **Varias cuentas por red**: cada cuenta tiene su nombre visible, sus credenciales y su plantilla. El editor, la cola y el historial trabajan por cuenta (hasta cinco por red).
* La configuración previa de «un token por red» se migra automáticamente a una cuenta por red.
* Tokens cifrados por cuenta (AES-256-GCM), con el mismo formato que antes.
* **Pantalla por canal**: «Canales» pasa a ser la pantalla principal, con una tarjeta por red que muestra su estado (✅/❌/⚠️/🔑) y, al entrar, todo lo del canal junto: credenciales, plantilla, «Verificar conexión» y el enlace a su guía.
* **Asistente de inicio** que guía la primera configuración (Telegram → Mastodon → el resto) cuando no hay nada configurado.
* El estado de cada canal sale de la última verificación guardada y se ignora si cambió la configuración (no se muestra un error viejo con un token nuevo).
* CSS y JS en ficheros propios, cargados solo donde tocan; modo oscuro y foco visible.
* El registro de canales dependía del mapa de clases de Composer: un canal nuevo sin regenerar el mapa desaparecía. Ahora se carga el fichero y se usa la clase declarada.
* El registro encontraba cero canales y el plugin no publicaba en ninguna red; la pantalla de configuración tampoco mostraba los campos de token.
* **Reintentos con backoff real**: cuando una red falla, el envío se reintenta automáticamente con esperas crecientes (1 h, 4 h, 12 h, 24 h, 72 h) hasta 5 intentos; agotados, se marca como fallido y se avisa al administrador por correo.
* **Moderación previa configurable**: nueva pestaña «Moderación» con el listado de pendientes y acciones Aprobar/Rechazar. La publicación pendiente no se envía hasta aprobarla.
* El checkbox del aviso de privacidad no se podía marcar: el estado nunca se guardaba y el aviso no desaparecía.
* Dos crons solapados podían publicar el mismo post dos veces; ahora cada envío se reclama de forma atómica y solo un proceso lo gana.
* Al desactivar el plugin saltaba un error fatal (el hook no llevaba el namespace).
* La desinstalación dejaba tablas, opciones y eventos de cron huérfanos; ahora se limpian, con opción de conservar los datos.
* La constante de versión estaba congelada y el CDN servía JS/CSS antiguos; ahora sigue al header del plugin.
* Preparación para WordPress.org: Plugin Check 0 errores, textdomain duplicado eliminado, «Tested up to 7.1» y CI con plugin-check.
* Email de contacto unificado (hola@mg.getconvoca.app), fuera del dominio inexistente convoca.org.
* Cifrado de tokens solo para opciones propias (`convoca_publisher_*`)
* **Envío diferido a redes**: la publicación se programa vía cron (`convoca_publisher_async_publish`, ~5s después). El guardado del post ya no se bloquea por la latencia de las redes.
* **verify_connection()**: Verificación real de conexión con cada red social vía API. Botón "🔍 Verificar conexión" en pestaña Canales
* **Guía integrada**: Nueva pestaña "📖 Guía" con instrucciones paso a paso para obtener credenciales de cada red social
* **Programación por post**: Campo "Programar publicación" en el metabox del editor. Elige una fecha/hora futura para publicar en redes
* **Validaciones pre-publicación**: Avisa si falta el título o la imagen destacada antes de enviar a redes
* **Soporte para 7 canales**: Facebook/Instagram, LinkedIn, Twitter/X, TikTok, Google My Business, Telegram, Mastodon
* 32 tests unitarios (verify_connection, mensajes, imágenes destacadas)
* PHPStan nivel 6, 0 errores
* **get_channel()**: Nuevo método público en Plugin para obtener un canal por ID
* Cron cada 15 minutos para publicaciones programadas
* Warnings visibles en metabox del editor + registrados en historial
* Añadido license gating: FREE=3 canales, PRO=7 canales
* Mejoras menores de estabilidad y rendimiento
* Updated release ZIPs on getconvoca.app
* Demo environment synchronized

= 1.22.7 =
* Migración automática al actualizar: el plugin limpia los ganchos de cron que dejaron versiones
  anteriores (`convoca_publisher_retry_process` seguía agendado cada hora y sin callback). Antes solo
  se limpiaban al desactivar, ruta que no se ejecuta en los despliegues por copia de ficheros.
* Pruebas nuevas: la migración limpia una vez y no repite, y ningún gancho heredado se programa en el
  código actual.

= 1.22.6 =
* Desinstalación: se limpian todas las tareas programadas del plugin. Antes se
  quedaban puestas y seguían disparándose tras borrarlo (medido en un WordPress limpio).
* Prueba nueva: todo gancho que el plugin programa tiene que aparecer en su desinstalación.

= 1.13.0 =
* Traducción completa al inglés (en_US): 421 cadenas, incluidos los avisos, las guías por red y las plantillas.
* La plantilla de traducción (.pot) se regenera: tenía dos meses y le faltaban 187 cadenas.

= 1.12.2 =
* Aseo interno: el criterio de «esto es un envío» vive en un solo sitio y el filtro por red recibe el mapa de cuentas directamente. Sin cambios de comportamiento.

= 1.12.1 =
* Los avisos (título vacío, sin imagen destacada, mensaje recortado) dejan de escribirse en el historial como si fueran envíos fallidos. Una entrada sin imagen destacada aparecía en rojo aunque se hubiera publicado bien.

= 1.12.0 =
* Historial con filtros por red, cuenta y resultado, y recuento de lo que se está viendo.
* Reintento individual de un envío que falló, desde su fila del historial, avisando del resultado.
* Los avisos internos del plugin dejan de aparecer como si fueran una red más.

= 1.11.1 =
* La pestaña Guía explica cómo funciona el plugin (varias cuentas por red, de dónde sale el mensaje, lo que admite cada red, la cola y qué pasa cuando algo falla) antes de los pasos de cada red.
* La documentación del plugin se pone al día: describía la versión 1.4.2, con cinco pestañas y los tokens en Configuración.

= 1.11.0 =
* Todo el código pasa el mismo control de estilo (46 de 46 ficheros): el proyecto queda con la línea base limpia, que es la que evita que cada cambio futuro traiga ruido.

= 1.10.2 =
* El widget cuenta **todos** los envíos parados, no solo los que caben en la lista: con ocho parados decía «5 envíos no han salido», que es mentir por omisión.

= 1.10.1 =
* El widget no repite un envío que además tiene un reintento vivo (es el mismo envío, no dos).
* Las filas de validación («no hay imagen destacada» y demás avisos del propio plugin) ya no se listan como si fueran envíos: en «lo último que salió» se leían como un fallo de la red, y no lo eran.

= 1.10.0 =
* Widget en el escritorio: lo siguiente que va a salir, lo que se ha quedado parado (con un enlace para ver qué pasó y reintentar) y lo último que salió con su resultado. Es lo que se ve sin entrar a buscar nada.

= 1.9.3 =
* Los plazos de caducidad miran la credencial que este plugin pide de verdad, que es un token pegado a mano y sin refresco: Facebook y LinkedIn 60 días, **TikTok 1 día** (su access token dura unas 24 h) y **Google My Business 1 día** (el de Google dura una hora). Antes esas dos últimas decían «no caduca», que era mentira.
* Twitter/X, Telegram y Mastodon siguen sin plazo: lo que se pega es un token de aplicación o de bot, que no caduca por su cuenta.
* Una prueba exige que las siete redes tengan plazo decidido: una red fuera de la tabla se trata como «no caduca» sin que nadie lo haya decidido.

= 1.9.2 =
* Aviso de credencial a punto de caducar: Facebook y LinkedIn caducan a los 60 días y el envío empezaba a fallar sin que nadie hubiera tocado nada. El canal lo dice **antes** («caduca pronto», «puede haber caducado»), con la fecha de la última comprobación y lo que dura el token de esa red.
* Las redes cuyo token no caduca por su cuenta (Telegram, Mastodon…) no generan avisos falsos, y una credencial que nunca se ha comprobado lo dice tal cual en vez de inventarse una fecha.

= 1.9.1 =
* Un programado que falla ya no se pierde: antes se borraba su marca aunque el envío no hubiera salido, así que no se reintentaba nunca. Ahora se le dan varias vueltas y, agotadas, se deja a la vista en la cola para darle salida a mano.
* La cola enseña lo que **se quedó atrás** (programados cuya hora pasó y no salieron: el cron de WordPress lo dispara el tráfico, y en un sitio tranquilo puede no llegar) con un botón para recuperarlos.
* Aviso por correo a quien administra el sitio cuando un envío no sale tras varios intentos, con la entrada, el motivo de cada red y dónde reintentarlo. Se puede apagar en Configuración.
* El cron de recuperación ya no abandona a los que fallaron más de una vez (que son justo los que necesitan otra vuelta).

= 1.9.0 =
* Compartir a mano en **una** cuenta concreta desde el editor, con un botón por cuenta, y «Compartir ahora» desde el listado de entradas.
* Mensaje propio de cada entrada (con las mismas variables), que manda sobre la plantilla de la cuenta y se guarda con la entrada.
* Vista previa real y contador de caracteres por red, con el peso que cada red da a los enlaces (X cuenta cualquiera como 23).
* Reglas por red antes de enviar en lugar de fallar al enviar: si no cabe se recorta conservando el enlace y queda avisado.

= 1.8.0 =
* Pantalla de la cola: calendario de mes y semana con los envíos de cada día (una entrada puede salir en varias cuentas: cada una es un envío), más la lista de lo que espera turno, lo que se ha atascado y lo último que salió.
* Arrastrar un envío a otro día para reprogramarlo, o cambiarle la hora y quitarlo de la cola desde la lista, sin entrar en la entrada.
* El espaciado entre envíos se elige en Configuración (sin espaciado, 15, 30 minutos, 1 o 2 horas) y hay un botón para recolocar la cola en el momento.

= 1.7.0 =
* La cola, como una sola cosa: los envíos programados (uno por cuenta), los reintentos y lo que ya salió, con su resultado.
* Espaciado entre envíos: intervalo mínimo configurable (media hora por defecto) para no soltar varias publicaciones en el mismo minuto. Lo que cae dentro del intervalo se recoloca solo, y la publicación programada publica el más antiguo y deja el resto para su turno.

= 1.6.0 =
* Varias cuentas por red: cada una con su nombre («Telegram — Cuenta principal», «Facebook — Grupo»), sus credenciales y su plantilla. El editor, la cola y el historial trabajan por cuenta y siguen diciendo a qué red pertenecen.
* La configuración que ya existía se convierte sola en una cuenta por red, sin perder tokens ni plantillas y sin tocar nada de lo publicado. Las opciones antiguas se quedan donde estaban.
* Las credenciales de cada cuenta se guardan cifradas (AES-256-GCM), como las de antes.
* Límite de cinco cuentas por red y borrado de una cuenta sin tocar las demás.

= 1.5.0 =
* Una pantalla por canal: estado, credenciales, plantilla, «Verificar conexión» y su guía, todo junto. Se acaban las vueltas por pestañas.
* Estado del canal visible: ✅ Configurado · ❌ Falta token · ⚠️ Error al verificar · 🔑 Necesita reconexión (con el resultado de la última verificación, que se ignora si la credencial ha cambiado).
* Asistente de inicio cuando no hay ningún canal configurado: por dónde empezar (Telegram → Mastodon → el resto).
* Estilos y scripts en ficheros propios (assets/css/admin.css, assets/js/admin.js), encolados solo en las pantallas del plugin; fuera el CSS pegado a dashicons y los style="" sueltos.
* Modo oscuro del escritorio, foco visible y etiquetas asociadas. Y ningún mensaje manda a una pestaña que no existe.

= 1.4.5 =
* El registro de canales ya no depende del classmap de Composer: si un canal es nuevo y nadie regeneró el classmap, se carga su fichero y se toma la clase declarada. Se comprueba en la propia batería de pruebas, con el autoloader real y un canal que el classmap no conoce.

= 1.4.4 =
* Arreglado: el plugin se quedaba **sin ningún canal**. El registro pedía el nombre de la clase en minúsculas («...\facebook») y el autoload de Composer no lo resolvía, así que no cargaba ningún canal: no publicaba en ninguna red y la pantalla de configuración no mostraba ningún campo de token (con el aviso «Configura al menos un token en la pestaña de Ajustes»).
* El registro ya no adivina nombres de clase: los deriva respetando su mayúscula real y, si un canal está declarado con otro nombre, también lo recoge. Se descartan la interfaz y las clases abstractas.
* Pruebas: nueva batería del registro de canales (nombres con su mayúscula real, los siete canales y lo que no debe registrarse).

= 1.4.3 =
* Fix: desactivar el plugin lanzaba un fatal («convoca_publisher_deactivation not found») porque el hook de desactivación se registraba sin el namespace. También afectaba a la desinstalación.
* Desinstalación: borra su tabla de cola, sus opciones y su cron; respeta el ajuste de conservar datos.

= 1.4.2 =
* Security: cifrado de tokens limitado a opciones propias (convoca_publisher_*) — antes cifraba cualquier opción *_token de terceros sin filtro de descifrado.

= 1.4.1 =
* Fix: callback de activación correcto (convoca_publisher_activation_check)

== Screenshots ==

(The same screens in Spanish are in `assets/es/`.)

1. Channels by network, each with its accounts and their status (configured, missing token, verification error, needs reconnecting).
2. Everything for one account on a single screen: its name, credentials, its own message template, the connection check and the step-by-step guide.
3. General settings: automatic publishing, scheduling, moderation and the privacy notice.
4. Message templates: the global template and the variables you can use.
5. Test screen: publish a post to the selected channels to check the setup.
6. Moderation queue: review what is about to go out before it does.
7. Step-by-step guide for every network, linked from the channel it configures.
8. The queue: a month and week calendar of what is going out (drag an item to another day to reschedule it), the list of what is waiting, what got stuck and what went out last.

== Frequently Asked Questions ==

= Does it require Convoca Core? =

Yes. Convoca Publisher requires Convoca Core to be active.

= Which networks are supported? =

Facebook, Instagram, LinkedIn, Twitter/X, TikTok, Google My Business, Telegram, and Mastodon.

= How are tokens stored? =

Tokens are encrypted with AES-256-GCM. No third-party service stores your credentials.

== Upgrade Notice ==

= 1.4.0 =
* New features and compatibility improvements. Recommended update.
