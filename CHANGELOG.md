## [1.24.36] — 2027-01-02

### Cambiado

- **Compatibilidad declarada con WordPress 7.2**
- Sin cambios funcionales: `Tested up to: 7.2`.

## [1.24.35] — 2027-01-01

### Corregido

- **publisher#129** — El éxito de un reintento no marcaba la cuenta como enviada ni dejaba historial; el cron volvía a publicar.
- **publisher#130** — «Publicar solo en el canal de pruebas» y la simulación REST no usaban las cuentas y la política reales.
- **publisher#131** — «Compartir ahora» no daba el motivo del fallo, salía en borradores y no respetaba las cuentas desmarcadas.
- **publisher#132** — `composer test:cs` (formateador que siempre fallaba) retirado y documentado.
- **publisher#133** — `readme.txt` con la versión, los requisitos del CI, 5 intentos, las 14 variables y el changelog al día.
- **publisher#134** — Sin licencia PRO se ofrecían (y guardaban) cuentas de redes PRO entre los canales de la UI.
- **publisher#135** — Guardar Plantillas reseteaba otros ajustes y no llegaba a las redes sin cuenta.
- **publisher#136** — Historial: el motivo del fallo no se veía, los chips no llevaban su clase y el aviso de reenvío remitía a un dato ausente.
- **publisher#137** — Formularios sin nombre accesible (axe `label`/`select-name`) en Plantillas, Probar, Configuración, Cola y editor.
- **publisher#138** — Sin confirmación al guardar en Configuración, Plantillas y Probar (`$_POST['submit']` tras el redirect).
- **publisher#139** — Desbordes horizontales a 320 px en la cola y en los selectores (Cola a 320/320 con el enlace «Hoy» de vuelta).
- **publisher#140** — El aviso de reintentos salía en todo wp-admin, reaparecía al descartarlo y contaba intentos como «publicaciones».
- **publisher#141** — Un error de validación de la cuenta era un `wp_die` y perdía lo escrito.
- **publisher#142** — La ficha no mostraba el resultado de «Verificar conexión» y arrastraba `guardado=1`.
- **publisher#143** — Moderación con estilos en línea, tabla sin `scope` y acciones con otro nombre que las propuestas.
- **publisher#144** — Fechas en bruto y cuentas nombradas por su id en historial, cola, moderación, panel y chips del calendario.
- **publisher#145** — Textos auxiliares de 11 px y gris de red por debajo de AA.
- **publisher#146** — Probar nombraba un botón inexistente, pintaba la simulación con ❌ y enseñaba el id interno.
- **publisher#147** — Calendario de la cola sin manejo por teclado ni nombres en los controles.
- **publisher#148** — Sin aviso al borrar cuenta ni al tocar el límite, y el alta nueva llegaba con el nombre puesto.
- **publisher#149** — Aviso de privacidad duplicado en Configuración y salto h1 → h3.
- **publisher#150** — Guía sin decisión de plantilla de cuenta.
- **publisher#151** — Menú con submenú duplicado, vocabulario sin unificar, errores de red en inglés sin qué hacer (en los siete canales) y filtro «Red» con ids.
- **publisher#152** — «Qué hace cada cuenta» sin estado vacío ni enlace a Canales.
- **publisher#153** — Entidades HTML guardadas salían tal cual en las redes sin HTML.
- **publisher#154** — Límite real de TikTok y recorte por caracteres en X, GMB y TikTok.
- **publisher#155** — Hashtags inválidos (`#`, emoji, «C++») y tope de 5 contando descartados.
- **publisher#156** — El texto alternativo de la imagen destacada no llegaba a Mastodon ni a X; contrato de canales con `$image_alt`.
- **publisher#157** — `.pot` regenerado con las cadenas de todo el plugin (622 mensajes) y guardián que lo compara con el código.
- **publisher#158** — Enlace a la documentación de TikTok (`doc`, no `documentation`).
- **publisher#159** — README con la versión, requisitos reales, 8 redes en 7 canales y enlaces del proyecto.
- **publisher#160** — Criterio de tildes de los hashtags sin documentar.
- **publisher#161** — Catálogo en_US completo (56 cadenas nuevas) y `.mo` recompilado.
- **publisher#163** — El botón «Hoy» del calendario de la Cola se pintaba como texto con la URL y desbordaba a 320 px (regresión).

## [1.24.34] — 2026-12-22

### Corregido

- **H-032** — El recolocado por espaciado pospone sin fin una entrada programada con varias cuentas
- **H-033** — «Compartir ahora» publica borradores/privados y se salta moderación y observar
- **H-123** — Los tokens de los perfiles se sanitizan con sanitize_text_field y se corrompen
- **H-124** — El token de página de Facebook vuelve a la query string al comprobar Instagram
- **H-125** — Los reintentos automáticos publican sin la imagen destacada
- **H-126** — La desinstalación deja meta de entradas, adjuntos y transients (incluido un access token)
- **H-127** — La vista previa y el contador de la pestaña Plantillas no pueden funcionar
- **H-128** — La pestaña de Moderación hace un HEAD síncrono por propuesta al abrirse
- **H-130** — Catálogo inglés desfasado, cabecera POT con slug ajeno y .distignore deja pasar el plan interno

## [1.24.33] — 2026-12-15

### Añadido

- **Estado `observar` por cuenta.** Una cuenta marcada «Observar (registra sin publicar)» deja
  constancia de lo que se habría publicado en el historial (etiqueta `OBSERVADO`, filtro propio y sin
  botón de reintentar) y una fila `observado` en la cola, fuera del cron de reintentos y sin
  aprobación posible. No se llama al canal y no se crea propuesta. Se respeta en modo `auto` y sin
  licencia PRO; el default de las cuentas existentes no cambia.

### Pruebas

- `Policy`: combinaciones con `observar`, en modo `auto`/`cola` y con/sin licencia, y que la
  migración no produce `observar`.
- Integración con canal doble: `observar` → 0 llamadas y 1 fila `observado`; pasar a `auto` publica una
  vez; idempotencia al republicar; observación no aprobable; vista previa y log view.

## [1.24.32] — 2026-12-07

### Traducciones

- **Catálogo gettext al día.** El `.pot` se regenera con `wp i18n make-pot` contra la versión
  actual: las cadenas nuevas existen para quien traduce y las referencias apuntan a ficheros que
  están en el repositorio.

## [1.24.31] — 2026-12-06

### Traducciones

- **`.pot` regenerado.** Estaba congelado en 565 cadenas y le faltaban las de esta tanda («Esa fecha
  ya ha pasado», «La fecha no es válida», «cuentas que ya no existen», las de los canales tras #124 y
  #125). Ahora son 581.
- Cuatro cadenas desaparecen porque **ya no existen en el código**: las de la validación antigua de
  LinkedIn y TikTok, que se sustituyeron al arreglar #125 y #124.
- **El `.po` en inglés se queda como está**, con sus 451 traducciones. `msgmerge` marcaba 57 como
  difusas y eso las saca del `.mo` por defecto: habría perdido 57 traducciones buenas para ganar
  coherencia de formato. No traduzco 127 cadenas nuevas al inglés sin criterio editorial del producto;
  quedan como pendientes y no se disimulan.

## [1.24.30] — 2026-12-06

### Cambiado

- **Los ajustes de una cuenta van por el plugin, no por un filtro global (#126).** Hasta ahora
  `Channel_Profile` inyectaba el token de la cuenta con `pre_option_<opción>`, un filtro **global** de
  WordPress con tres costes: cualquier código que corriera dentro del callback veía esas credenciales
  como si fueran las del sitio; la corrección dependía de que nadie enganchara el mismo filtro con
  más prioridad; y un canal nuevo no tenía forma de saber que sus credenciales venían de ahí.

  Ahora hay un contexto en `Ajustes::con( $valores, $callback )`: una pila del plugin. `Ajustes::texto()`
  mira arriba del todo y, si no hay nada, la opción del sitio. El contexto se quita con `finally`,
  aunque la operación reviente.

- **Y los 33 accesos a credenciales de los canales pasan por `Ajustes::texto()`.** Antes cada canal
  leía `get_option()` a su manera. De paso se acaban los `TypeError` de #106 en todos ellos, no solo
  en Facebook.

### Nota de diseño

El informe proponía añadir `set_settings()` a `ChannelInterface`. No hizo falta: el contexto cumple
los tres puntos sin tocar la interfaz ni obligar a cada canal a recordar de dónde leer. Google sí
tenía su propio `set_settings()` desde #26; se queda como está porque funciona y está probado.

### Pruebas

8 casos nuevos sobre el contexto: que sin contexto se lee el sitio, que con contexto manda la cuenta,
que **un `get_option()` directo dentro del contexto sigue viendo el sitio** (el coste que se elimina),
el anidamiento, la limpieza al fallar y los valores nulos. Y uno sobre el perfil real que comprueba que
un tercero no ve la credencial de la cuenta. 688 pruebas, 2004 aserciones.

## [1.24.29] — 2026-12-06

### Corregido

- **`$cuenta[0]` sobre una clave que no es texto (#71, #50).** Cuatro sitios comprobaban si la clave
  de un resultado era interna mirando su primer carácter. Con una clave numérica —los ids de cuenta
  pueden acabar siéndolo— `$cuenta[0]` da `null` con aviso en PHP 8, y no detecta `_warnings`. Con una
  cadena vacía, otro tanto. Ahora `Respuestas::es_interna()`.
- **La migración no marca la versión si la limpieza falla (#74).** Se limpiaban los ganchos heredados
  y se apuntaba la versión pasara lo que pasara: si alguno seguía programado, ya no se reintentaba
  nunca. Ahora, si queda alguno, no se marca y se vuelve a intentar. Y la opción va sin `autoload`.
- **Reprogramar valida la fecha (#51).** `createFromFormat` normaliza en silencio: `2030-02-31T10:00`
  se convertía en marzo sin avisar. Ahora se compara con lo escrito y se rechazan los días que no
  existen. Y una fecha de un día pasado se rechaza **con aviso**: antes se aceptaba, el envío caía en
  el siguiente cron y se publicaba solo. Además, una fecha ilegible ya no deja el botón sin respuesta
  visible.
- **Las constantes de versión mínima dicen lo mismo que la cabecera (#58).** Decían PHP 8.0 y WP 6.0
  mientras la cabecera pide 8.2 y 6.4: la comprobación de activación dejaba arrancar el plugin en
  versiones donde no funciona. Ahora hay una prueba que lee la cabecera y falla si se desincronizan.
- **Las clases propias se cargan después de la guarda del núcleo (#59).** Antes se cargaban las 17
  clases antes de comprobar que `Convoca\Core` está: una clase que hereda del núcleo reventaba con
  «class not found» en vez de verse el aviso.
- **`</td>` de más en la pestaña Probar (#55).** El navegador lo perdona y lo esconde; ahora una prueba
  vigila que no haya cierres de celda duplicados en las pantallas del panel.

### Pruebas

13 casos nuevos. 678 pruebas, 1988 aserciones.

## [1.24.28] — 2026-12-06

### Corregido

- **El extracto quita también los shortcodes que no están registrados (#76).** En 1.24.27 se añadió
  `strip_shortcodes`, y la prueba en la demo lo desmintió: `[galeria ids="1,2"]` de un plugin
  desactivado llegaba entero al mensaje, porque `strip_shortcodes` solo quita los shortcodes
  **registrados**. Ahora se quita cualquier corchete de plantilla y se colapsan los espacios.
- **El doble de `strip_shortcodes` de las pruebas mentía.** Quitaba cualquier `[...]` mientras
  WordPress solo quita los registrados: la prueba daba por bueno un extracto que en el sitio no lo
  era. Ahora el doble solo quita los registrados, como WordPress.

### Pruebas

El caso del extracto exige ahora que un shortcode **no registrado** tampoco se cuele. 669 pruebas,
1966 aserciones.

## [1.24.27] — 2026-12-06

### Corregido

- **Las plantillas sustituyen una sola vez (#75).** `str_ireplace` con arrays sustituye en secuencia:
  si el **título** de una entrada contiene `{url}`, en la pasada siguiente se expandía. Comprobado: con
  el título «Reunión sobre {url} y {author}» el mensaje salía como «Reunión sobre
  https://ejemplo.test/x y Test Author», que no es el título. Y un autor podía escribir
  `{featured_image}` en el título para inyectar una variable en el mensaje.
  Ahora una sola pasada con `preg_replace_callback` y el mapa en minúsculas: cada llave se sustituye
  una vez y el resultado no se vuelve a mirar.
- **El extracto no arrastra los filtros de todo el sitio (#76).** `get_the_excerpt()` está pensado para
  la plantilla: aplica los filtros de excerpt y, si está vacío, monta uno con `wp_trim_excerpt`.
  Llamarlo desde el editor o desde un cron ejecuta código de otros plugins fuera de su contexto.
  Ahora `Publisher::extracto()` lee lo guardado y, si no hay, recorta el contenido quitando etiquetas
  y shortcodes.
  - **Sobre la sospecha de XSS del informe: falsa.** `assets/js/metabox.js` usa `textContent` en todas
    sus escrituras y no hay un solo `innerHTML`; `wp_localize_script` serializa como JSON. Verificado.

### Pruebas

6 casos nuevos. El de la doble sustitución se comprobó **al revés**: volviendo a poner `str_ireplace`,
falla y muestra el título expandido. 669 pruebas, 1965 aserciones.

## [1.24.26] — 2026-12-06

### Corregido

- **Los mensajes de las API se convierten en texto una sola vez (#123, #109).** `Respuestas::mensaje()`
  busca el mensaje en las claves que usan los proveedores (`error.message`, `error_description`,
  `message`…), lo devuelve como texto, quita las etiquetas HTML —respetando los `<` de una comparación,
  que no son etiquetas— y lo pasa por `Secrets::redact()`.
- **El aviso del registro comprueba que el transient sea un array (#109).** Indexarlo a ciegas daba un
  aviso de PHP y un mensaje sin sentido; y si venía vacío, salía un recuadro con el icono y nada más.
  Ahora, sin mensaje no hay recuadro.
- **La vista de canales ya no concatena antes de `esc_html` (#123).** El informe sospechaba XSS; se
  comprobó y **no lo había** — la salida pasa por `esc_html`. Lo que sí pasaba es que un mensaje en
  forma de array salía como «Array» con un aviso de PHP en el log.

### Pruebas

8 casos nuevos sobre mensajes: anidados, en forma de array, con HTML, con el token dentro de la URL, y
el caso de LinkedIn que citaba el informe. 663 pruebas, 1954 aserciones.

## [1.24.25] — 2026-12-06

### Corregido

- **El enrutado dice por qué una entrada se queda sin destino (#92).** Cuando la regla de una
  categoría apuntaba a una cuenta que ya se había borrado, la entrada no se proponía a nadie y la
  nota decía «no coincide con ninguna regla» — falso, y mandaba al editor a revisar la categoría
  cuando el problema estaba en los ajustes. Ahora distingue los tres casos: no coincide, la cuenta ya
  no existe (revisa el enrutado) o las cuentas no tienen credenciales. Y los IDs se guardan como
  texto limpio, sin descartar un id por su forma.
- **Probar un canal exige poder editar la entrada (#89).** `manage_options` daba derecho a probar con
  cualquier entrada, incluido un borrador privado de otro autor, y el contenido de esa entrada se
  enviaba de verdad. Ahora `check_permission` exige `edit_post` cuando la petición trae un `post_id`,
  y `test_channel` responde 403 sin tocar el canal.

### Pruebas

6 casos nuevos. Uno de ellos me pilló un error: había escrito `assertFalse` donde tocaba `assertTrue`
en el caso sin `post_id`, y falló. 655 pruebas, 1938 aserciones.

## [1.24.24] — 2026-12-06

### Corregido

- **Las credenciales tienen una sola puerta (`Ajustes`).** Leer, limpiar y validar estaban repartidos
  por siete canales, cada uno a su manera.
  - **#56** — El registro de opciones usaba `sanitize_text_field` para los tokens, que está hecho para
    texto visible: colapsa espacios y quita `<` y `>`. Cambiarle un byte a una credencial es dejarla
    inválida con el usuario viendo que se ha guardado. Ahora los campos `password` pasan por
    `Ajustes::credencial()`, que solo quita caracteres de control y el espacio de los extremos.
  - **#106** — `get_option()` devuelve `mixed` y una función `: string` no lo garantizaba: un array
    guardado por error saltaba con `TypeError` en mitad de un envío. `Ajustes::texto()` devuelve
    siempre texto.
  - **#125** — `validate_settings` de LinkedIn solo miraba que no estuviera vacío. Ahora dice qué
    campo está mal y por qué (espacios en medio, URN sin `urn:li:`).
  - **#124** — El token de TikTok se medía con umbrales mágicos (20 a 512 caracteres). Un JWT de
    verdad pasa de 700 cuando el proveedor añade claims, y el umbral lo rechazaba con «longitud
    incorrecta». Fuera los umbrales: se comprueba lo que de verdad lo invalida.
- **Los errores de las API ya no llevan secretos (#72).** `Secrets::redact()` cubre ahora también
  `Bearer …`, `api_key=`, `refresh_token=` y `client_secret=`, y **se aplica al guardar**: antes solo
  se usaba en algunos canales, así que una URL con `?access_token=…` quedaba en el historial, se veía
  en el metabox y se mandaba por correo en claro.
- **Y no tienen tamaño libre (#73).** Los textos de error se recortan a 500 caracteres con «…» al
  final, para que se vea que están cortados.

### Pruebas

18 casos nuevos: lectura tipada, limpieza que no altera lo válido, validación por canal y redacción
de secretos en el punto de escritura. 649 pruebas, 1927 aserciones.

## [1.24.23] — 2026-12-06

### Corregido

- **La cola no vuelve a pedir cien veces lo mismo (#91).** `needs_help()` precargaba la meta post a
  post: cincuenta consultas para cincuenta entradas. Ahora se precarga en **una** (`update_meta_cache`)
  y el límite es un parámetro, no un 50 escrito a mano.
- **El límite de `overdue()` llega a la consulta (#90).** Traía hasta el tope global para devolver
  veinte. Ahora pide veinte con un margen de cinco por entrada (una entrada puede tener varias cuentas).
- **«Recuperar todos» no encadena doscientos envíos en una petición (#52).** Cada envío habla con una
  API externa con 30 s de espera: dos centenares no terminan nunca. Tope de diez por pulsación, y el
  aviso dice que vuelvas a pulsar. El corte salió a `ids_de_una_pasada()` para poder probarlo.
- **El historial tiene un solo escritor (#57).** `Retry::log_rejection()` escribía la opción por su
  cuenta, con el tope repetido a ciegas y **sin el cerrojo** que tiene `Historial::anadir()`. Un rechazo
  y un envío a la vez se pisaban y una de las dos entradas desaparecía.

### Pruebas

8 casos nuevos. Uno de ellos **recorre los ficheros** para exigir que nadie escriba
`convoca_publisher_publish_log` a mano: se comprobó que detecta la escritura (falló con un fichero de
prueba que la tenía) y que pasa al quitarla. 631 pruebas, 1893 aserciones.

## [1.24.22] — 2026-12-06

### Corregido

- **Las respuestas de las API se miran antes de indexarlas (#122).** Un cuerpo que no era JSON daba
  aviso al leerlo, y `result.message_id` se devolvía como entero en un campo que la interfaz declara
  como texto. Ahora se comprueba el cuerpo y el id sale normalizado en todos los canales (Telegram,
  LinkedIn, Mastodon, TikTok, Twitter y Facebook): el contrato es uno y se cumple en un sitio.
- **Un `details` de Google con otra forma no revienta (#110).** `(string)` de un array lanzaba «Array to
  string conversion» al construir el mensaje de error. Un detalle de texto se aprovecha; uno anidado se
  ignora.
- **El envío manual de lo atrasado comprueba la capacidad del post (#53).** Pedía `manage_options` y
  nada más. Funcionalmente era suficiente —un administrador puede editar cualquier entrada— pero la
  puerta no era la misma que en `handle_share_now`, y un cambio futuro de roles habría abierto un
  agujero por aquí. De paso, `wp_unslash` y `absint` explícitos.
- **El aviso de «guardado» de la vista de canales queda documentado (#88).** Solo se lee como booleano,
  así que no hay valor que sanear; el `phpcs:ignore` lleva ahora el motivo escrito.

### Pruebas

4 casos nuevos sobre respuestas de API: un `message_id` numérico sale como texto, un cuerpo no JSON
dice que no (y por qué), un `details` de Google con un texto suelto se aprovecha, y con `reason` y
`field` anidados no se convierte nada a texto. 623 pruebas, 1878 aserciones.

## [1.24.21] — 2026-12-06

### Corregido

- **Los enlaces que abren pestaña nueva llevan `rel` (#54, #107).** Catorce enlaces del panel y de las
  guías de canales abrían `target="_blank"` sin `rel="noopener noreferrer"`: en navegadores antiguos la
  página externa recibía `window.opener` y podía llevar la pestaña de origen a otro sitio; y con
  `noreferrer` de menos, recibía la URL desde la que se abrió, que en el panel puede llevar un nonce.
- **El calendario no desborda al mes siguiente (#108).** `queue_week_start()` acotaba el día a 31, así
  que `2026-02-31` caía el 3 de marzo: en la vista de febrero el título decía «Semana del 2 de marzo».
  Ahora el día se acota al último real del mes.

### Pruebas

7 casos nuevos: ningún `target="_blank"` sin `rel` en todo el plugin (recorre los ficheros, no una
lista escrita a mano), y la semana del 31 de febrero, del 30, del 15 de julio, del 1 y del 29 de
febrero bisiesto. 619 pruebas, 1867 aserciones.

## [1.24.20] — 2026-12-06

### Corregido

- **El reintento de Mastodon no publica dos veces (#115).** La `Idempotency-Key` se generaba nueva
  en cada llamada: un reintento creaba OTRO estado en vez de recuperar el ya creado. Ahora se
  deriva de entrada, servidor y texto.
- **La imagen de Mastodon va con su tipo real (#116).** Se mandaba siempre como `image.jpg` /
  `image/jpeg`, aunque fuera PNG o WebP, y Mastodon la rechazaba sin decir nada. Ahora el tipo sale
  de la respuesta (o de la imagen) y el nombre va acorde.
- **Y si la imagen no sube, se avisa (#116).** El estado sale sin foto con un aviso en el
  resultado, en vez del silencio.

## [1.24.19] — 2026-12-06

### Corregido

- **La limpieza de duplicados solo corre si el índice no existe (#84).** Era un `DELETE` a ciegas
  en cada migración: con el índice único puesto no puede haber duplicados, así que se borraba por
  nada. Ahora se comprueba `SHOW INDEX` antes.
- **Por tandas y con rastro.** `LIMIT 500` por vuelta, tope de 200 tandas, y las filas retiradas
  quedan en el log del sitio.

## [1.24.18] — 2026-12-06

### Corregido

- **La copia JPEG de Google no se pisa ni se lee a medias (#101).** Dos publicaciones simultáneas
  convertían el MISMO fichero: una podía leer el JPEG mientras la otra escribía. Ahora hay un
  cerrojo por adjunto (`add_option()`, con caducidad a los 30 s) y, si otro está convirtiendo, se
  espera un respiro y se usa la copia si ya existe.
- **Tope antes de convertir (#101).** Más de 20 MB o más de 8.000 px de lado: no se convierte. Una
  imagen así tumba el proceso y Google tampoco la admite.
- **`meta_value` se compara como número (#82).** La columna es `LONGTEXT` y el `<=` la comparaba
  como cadena: ahora `CAST(meta_value AS UNSIGNED)` en las dos condiciones del programado.

## [1.24.17] — 2026-12-06

### Corregido

- **La clave de caché del token de Google ya no se deriva de los secretos (#102).** Era
  `md5( refresh | client | location )`: un hash de las credenciales como identificador no hace falta
  para distinguir dos cuentas y es material de diccionario. Ahora solo entra la ubicación.
- **Los avisos de moderación son de quien los provoca (#45).** El transient era global: dos personas
  moderando a la vez se pisaban el aviso y una leía el resultado de la acción de la otra.
- **El estado de verificación se guarda redactado y con cerrojo (#46, #48).** El mensaje de la API
  pasa por `Crypto::redactar()` y la escritura del mapa toma un cerrojo, para que dos verificaciones
  simultáneas no se pisen.

## [1.24.16] — 2026-12-06

### Corregido

- **Los ids de Meta van codificados en la URL (#99).** `page_id` e `ig_id` venían de Ajustes y se
  interpolaban tal cual: ahora `rawurlencode()` en las cinco llamadas a `graph.facebook.com`.
- **La imagen tiene que ser pública para viajar a Meta (#100).** Meta la descarga desde sus
  servidores: una URL `http://192.168.x.x/foto.jpg` era un SSRF indirecto y no le servía de nada.
  Se valida con `Platform_Rules::url_segura()` en Facebook e Instagram, con un mensaje propio
  cuando la imagen existe pero la URL no vale.
- **Un `HEAD` sin respuesta ya no bloquea el envío (#65).** `url_status()` devuelve 0 cuando no pudo
  comprobar, y un 0 no es «la imagen está mal»: un CDN que rechaza `HEAD` con 405 impedía publicar
  aunque la imagen fuera servible. De paso, el código se pide una vez, no dos.

## [1.24.15] — 2026-12-06

### Corregido

- **La cola filtra por fecha en el SQL, no en PHP (#104).** `retry_entries()` traía 100 filas y
  `Vista_Cola` descartaba las de fuera del rango: con una cola larga, el día que se miraba podía no
  estar entre ellas. Ahora el rango va en el `WHERE` (`filtro_rango()`).
- **Los títulos se piden en bloque (#104, #105).** `_prime_post_caches()` sobre los `post_id` de la
  tanda, tanto en la cola como en el panel de moderación: una consulta en vez de una por fila.

## [1.24.14] — 2026-12-06

### Corregido

- **El historial de envíos ya no pierde entradas (#70, #86).** Era leer, añadir y escribir sobre una
  sola opción: dos envíos a la vez partían de la misma lista y el segundo pisaba la entrada del
  primero. Ahora `Historial::anadir()` toma un cerrojo con `add_option()` —que es atómico, es un
  INSERT con clave única—, con reintento corto y caducidad a los 10 s para no quedarse colgado.
- El almacén sale de `Publisher` (`includes/class-historial.php`): la clase pasaba del umbral de
  tamaño y esto le sumaba un método y cuarenta líneas.

## [1.24.13] — 2026-12-06

### Corregido

- **La cola de reintentos usa un solo reloj (#87).** `last_attempt` se escribía con
  `current_time('mysql')` (local) y `next_attempt` y el límite de huérfanos con `gmdate` (UTC): en
  Madrid un claim recién tomado parecía de hace dos horas y otro proceso se lo llevaba. Todo en UTC.
- **La programación se lee en la zona del sitio (#66).** El campo es `datetime-local` y `strtotime`
  la interpretaba en la del servidor: programar a las 20:00 publicaba a las 18:00. Ahora
  `DateTimeImmutable::createFromFormat(..., wp_timezone())`.
- **El historial no se desplaza dos horas (#103).** Se escribía en hora local y se leía con
  `strtotime` en UTC, así que la entrada aparecía en el día equivocado. Se lee con `wp_timezone()`.

## [1.24.12] — 2026-12-06

### Seguridad

- **Los errores de las redes ya no pueden llevarse el token (#83, #97, #98).** `Crypto::redactar()`
  sustituye por `***` cualquier valor de las opciones secretas, los `bot<token>` de las URLs y los
  `access_token=`/`token=`/`secret=` en claro, y recorta a 300 caracteres.
- Se aplica en el **único punto** por el que pasan todos los canales antes de ir al historial, al
  correo y a la pantalla (`Publisher::redactar_resultado()`), y en los mensajes de error de Facebook.

## [1.24.11] — 2026-12-06

### Corregido

- **El programado ya no publica dos veces (#81).** Dos vueltas del cron solapadas elegían la misma
  entrada. Ahora el turno se reclama con un `DELETE` condicionado sobre el meta de programación:
  solo una conexión puede borrar esa fila, y la que no lo consigue se va sin tocar nada.
- **El hueco de espaciado se reserva antes de publicar (#85).** Se anotaba después del envío: si el
  proceso caía entre publicar y anotar, el intervalo no se respetaba y salían dos seguidas.
  Consumir el hueco aunque el envío falle espacia de más, nunca de menos.

## [1.24.10] — 2026-12-06

### Seguridad

- **La comprobación de imagen ya no puede ir a la red interna (#64).** `wp_remote_head` aceptaba
  IPs privadas y seguía dos redirecciones; ahora se valida la URL y se usa `wp_safe_remote_head`
  sin redirecciones. La URL sale de un adjunto, así que la elige quien edita.
- **`save_post` no escribe en revisiones ni en tipos sin metabox (#67).** Se comprueban
  `wp_is_post_revision()`, `wp_is_post_autosave()`, el tipo (con el filtro
  `convoca_publisher_metabox_post_types`) y que `convoca_publisher_channels` llegue como array.
- **Compartir exige capacidad de publicar (#69).** El AJAX validaba el nonce pero no el permiso, y
  aceptaba cualquier cadena como cuenta. Ahora exige `publish_posts` y una cuenta del plugin, y
  ambas comprobaciones van antes de publicar.

### Pruebas

`wp_safe_remote_head()`, `wp_is_post_revision()`, `wp_is_post_autosave()`, `get_post_type()` y
`current_user_can()` por capacidad en el arnés.

## [1.24.9] — 2026-12-06

### Corregido

- **La prueba de publicación exige permiso (#42).** El nonce probaba la intención, no el permiso:
  cualquier usuario con la pantalla abierta podía lanzar una publicación real. Se exige
  `publish_posts` dentro del bloque.
- **El reenvío valida canal y entrada (#43, #44).** El canal tiene que ser una cuenta de este plugin
  y la entrada tiene que estar publicada; antes un id inventado llegaba a `publish_to_accounts()` y
  un borrador publicaba un enlace que no existe.
- **La redirección tras verificar no se rompe sin `Referer` (#47).** `wp_get_referer()` puede
  devolver `false`; ahora cae a la pantalla de canales.
- **La desinstalación no borra claves ajenas (#49).** El `_` de `convoca_publisher_dismiss_%` es
  comodín en `LIKE`: se escapa con `$wpdb->esc_like()`.

### Pruebas

Dobles nuevos: `wpdb::esc_like()`, `get_post_status()` y `wp_kses()` con lista blanca.

## [1.24.8] — 2026-12-06

### Corregido

- **Telegram ya no interpreta marcado ajeno (#119).** Tras `html_entity_decode` el texto se pasa
  por `wp_kses` con la lista de etiquetas que Telegram admite: un `<script>` o un `<div>` decodificado
  desde una entidad dejaba de viajar como marcado.
- **`parse_mode` y `visibility` con lista blanca (#118).** Un valor inventado en Ajustes hacía que
  Telegram o Mastodon rechazaran el envío; ahora cae a `HTML` y a `public`.
- **El servidor de Mastodon se valida (#117).** Se exige HTTPS y destino público con
  `wp_http_validate_url`: un valor apuntando a la red interna convertía el canal en un SSRF.
- **LinkedIn corta por caracteres (#120).** `substr` partía el UTF-8 a mitad de emoji y el JSON
  salía inválido; ahora `mb_substr`.
- **LinkedIn solo manda `originalUrl` si es pública (#121).** Cualquier otro valor hacía que la red
  rechazara la publicación entera.

### Pruebas

`wp_kses()` en el arnés (lista blanca real de etiquetas y atributos) y `get_option()` a prueba de un
almacén dejado a `null` por otra suite.

## [1.24.7] — 2026-12-06

### Corregido

- **El canal recibe el token en claro (#40).** El perfil guarda las credenciales cifradas
  (`convoca_publisher_enc:…`) y el gancho `pre_option_*` corría antes que el `option_*` que
  descifra: el canal mandaba el texto cifrado como token. Ahora el gancho descifra antes de
  inyectar.
- **Dos publicaciones seguidas no se pisan (#40).** Un contador de profundidad por opción evita
  que una llamada anidada quite el filtro del nivel de fuera o lo deje colgado al salir.

## [1.24.6] — 2026-11-28

### Corregido

- **Un reintento por entrada, cuenta y estado.** Índice único en la tabla y migración que limpia
  duplicados; si dos `enqueue()` compiten, la clave decide y el segundo actualiza la fila existente.

## [1.24.5] — 2026-11-28

### Corregido

- **Dos trabajadores ya no publican la misma entrada dos veces.** Cerrojo `GET_LOCK` por entrada y
  cuenta alrededor del envío; el segundo trabajador lo deja como `en_curso`. El cron deja de forzar
  el reenvío.

## [1.24.4] — 2026-11-28

### Corregido

- **El filtro `channels` del REST ya no publica a mano.** Pasa por el camino normal: políticas,
  límite diario, registro por cuenta, historial y cola; una segunda pasada no reenvía.

## [1.24.3] — 2026-11-28

### Corregido

- **La prueba de un canal ya no publica en los demás.** El REST llama a `publish_test()` y no al
  publicador completo; la pantalla sin canal de pruebas hace una simulación y no envía nada.

## [1.24.2] — 2026-11-24

### Corregido

- **La copia JPEG de una imagen webp salía en webp.** El editor de imágenes de WordPress
  (`WP_Image_Editor_Imagick`) conserva el formato de origen aunque se le pida `image/jpeg` y devuelve
  un `-gmb.webp`, que Google vuelve a rechazar. Ahora se valida el fichero generado y, si no es JPEG,
  se convierte con Imagick o GD. Una caché mala de la versión anterior se descarta sola.

## [1.24.1] — 2026-11-24

### Corregido

- **El cifrado de credenciales tumbaba el sitio al guardar opciones.** El hook `pre_update_option`
  se registraba con tres argumentos dando por hecho que el orden era `( valor, anterior, opción )`,
  cuando WordPress pasa `( valor, opción, anterior )`. El tercero podía ser un array (lo es en muchas
  opciones de terceros) y el `TypeError` cortaba la carga entera. Vuelve a dos argumentos, con el
  nombre de la opción donde toca y una guarda por si el segundo no es texto.
- **Se mantiene el cifrado de los `*_secret`** (client secret de OAuth) en opciones y perfiles.

### Nota

- El cifrado de tokens guardados con `update_option()` **ya funcionaba** en 1.23.1. La evidencia de
  #25 aplicaba el filtro con los argumentos en otro orden. Lo que sí queda fuera son las escrituras
  directas a la tabla (`wp option update`), que no pasan por ningún filtro de WordPress.

## [1.24.0] — 2026-11-24

### Añadido

- **Renovación automática del token de Google My Business (#26).** Con `refresh token`, `client ID` y
  `client secret`, el canal pide un access token nuevo antes de cada envío y lo reutiliza mientras
  vive: la conexión ya no se cae a la hora. Los tres campos se guardan cifrados.
- **La pantalla de conexión dice qué pasa con el token.** Sin refresh token avisa de que caduca en una
  hora; con él, de que se renueva solo.

### Corregido

- **Los tokens guardados con `update_option()` se guardan cifrados (#25).** El hook
  `pre_update_option` se registraba con dos argumentos y WordPress pasa tres: `$option` recibía el valor
  anterior, así que todo token escrito por esa vía quedaba en claro. Ahora se aceptan los tres y también
  se cifran los `*_secret`.
- **La clase del canal de GMB lee las credenciales del perfil (#26).** Leía solo opciones globales que
  una instalación configurada por el panel no tiene, y decía «no configurado» con el canal funcionando.
  El perfil le pasa sus ajustes y, si se instancia a mano, usa el primer perfil de GMB.
- **GMB publica con la foto aunque la destacada sea webp (#24).** La API solo acepta JPEG/PNG y devolvía
  un 400 sin decir el campo. Se usa el original del adjunto, o una copia JPEG generada al vuelo; si no se
  puede, se publica sin foto y el historial lo dice.
- **Los errores de GMB traen el detalle de Google.** Un 400 incluye `status` y `details[].reason`; un 401
  se explica como token caducado con la salida (refresh token o reconectar), no como un fallo opaco.

## [1.23.1] — 2026-11-24

### Corregido

- **Google My Business rechazaba todos los envíos (#22).** Se mandaba `alertType` con
  `UNSPECIFIED_ALERT_TYPE`, que es el valor por defecto del enum y no un valor enviable: la API
  devolvía «Invalid value at 'local_post.alert_type'». Con `topicType = STANDARD` el campo se omite.
- **La cola de reintentos ya no se duplica.** `Retry::enqueue()` insertaba una fila por cada fallo;
  ahora, si ya hay un `pending` para la misma entrada y cuenta, actualiza el mensaje y devuelve esa
  fila. En biodevas había 696 pendientes para tres entradas.
- **El reintento desde el historial tiene tope y backoff.** Antes recorría todas las filas fallidas
  cada hora sin límite ni espera y se realimentaba con sus propios fallos. Ahora lleva el contador por
  entrada y cuenta (`_convoca_publisher_retry_failures`), respeta el backoff de la cola, no toca las
  cuentas que ya tienen un pendiente y avisa **una sola vez** al agotar los intentos.

### Notas

- Los pendientes duplicados que ya existen se pueden consolidar sin tocar datos de publicación; la
  limpieza de la cola de biodevas se hizo aparte, con copia previa.

## [1.23.0] — 2026-11-23

### Añadido

- **Modo de publicación y estado por cuenta (#20).** Dos modos: `automático` (gratis; al publicar
  salen las cuentas configuradas) y `cola de moderación` (PRO). Dentro de la cola cada cuenta tiene
  su estado: `Enviar al publicar`, `Dejar propuesta para revisar` y `No enviar: solo a mano`.
- Ajustes enseña el modo y el estado de cada cuenta en una sola tabla. La migración traduce la
  configuración anterior: moderación total → cola con todo a revisar; moderación por canal → cola con
  esas cuentas a revisar y el resto automáticas; `auto_publish` desactivado → modo automático con todo
  «solo a mano» (antes dejaba una propuesta por entrada; ahora no envía ni encola, que es la decisión
  de producto para no llenar la cola de pendientes falsos).
- `_convoca_publisher_sent` guarda, por cuenta, cuándo salió la entrada, con su id y su permalink.
  Una entrada que salió por Google ya no bloquea el envío a Facebook ni el botón «Compartir ahora».

### Corregido

- **`manual` ya no ensucia la cola.** Antes, una cuenta que no debía publicarse sola generaba un
  pendiente por cada entrada; ahora no envía ni encola y se queda esperando al botón del editor.
- **Perder la licencia no publica lo que estaba en revisión.** Sin PRO, las cuentas en «revisar» se
  tratan como «solo a mano»; las automáticas siguen saliendo, que es la función gratis.
- El editor dice qué va a pasar con cada cuenta y sigue enseñando los fallos reales de envío.

## [1.22.24] — 2026-11-13

### Cambiado

- **propuestas con validación previa y enrutado**
- Publicar crea propuestas con preflight; auto_publish deja de ser el defecto; enrutado por categoría/etiqueta y límite diario.

## [1.22.23] — 2026-11-13

### Cambiado

- **guia de Facebook, Instagram y Google My Business completa**
- Documenta el allowlist de GMB, las tres APIs, la caducidad real del token y los requisitos de Instagram.

## [1.22.22] — 2026-11-02

### Cambiado

- **la pestaña de la cola sale a `Vista_Cola`**: doce métodos y 475 líneas menos en `class-admin.php`
  (1.561 → **1.086**). Calendario de mes y semana, lista, lo atascado y sus ayudantes, movidos sin
  tocar una etiqueta. La única dependencia que quedaba fuera era `tab_url`, que ya vivía en
  `Vista_Canales`.
- Verificado por captura: las ocho pantallas del panel salen **idénticas byte a byte**.

## [1.22.21] — 2026-11-02

### Cambiado

- **los cuatro manejadores de la cola devuelven un resultado.** La lógica sale a `Manejador_Cola`
  (`cancelar`, `reprogramar`, `recolocar`, `forzar_atrasados`), que no redirige ni sale: devuelve
  `ok` y el aviso. En `Admin` quedan la puerta (permiso y nonce) y un único `terminar()` que avisa,
  redirige y corta la petición.
- **Consecuencia, y es la que se buscaba:** el camino feliz ya se puede probar. Antes, ejecutar un
  manejador dentro de PHPUnit terminaba el proceso; ahora hay siete pruebas de efecto (quitar,
  reprogramar, recolocar, fechas) y se han comprobado en negativo.
- Quitar de la cola un envío que ya no estaba **lo dice** en vez de contestar «quitado»: el aviso
  anterior era falso en ese caso. Reprogramar con una fecha ilegible sigue sin avisar, como antes.

## [1.22.20] — 2026-11-02

### Cambiado

- **la pestaña de ajustes sale a `Vista_Ajustes`**: 121 líneas de vista menos.
  `register_settings()` y los cinco saneadores **se quedan en `Admin`** a propósito: son el
  contrato con WordPress y moverlos cambiaría dónde engancha el sitio con sus datos guardados.

## [1.22.19] — 2026-11-02

### Cambiado

- **las pantallas de canales salen a `Vista_Canales`**: la pestaña, la ficha de una cuenta y su
  estado, 577 líneas. `class-admin.php` queda en **1.764** (eran 2.817 al empezar).
  Los siete métodos públicos conservan su delegado en `Admin` con la misma firma: los usan las
  pruebas y son API del panel.

## [1.22.18] — 2026-11-02

### Cambiado

- **la pestaña de plantillas sale a `Vista_Plantillas`**, con sus dos ayudantes (`herramientas`
  y `candidatas`): 146 líneas menos. `class-admin.php` queda en **2.272** (eran 2.817).
  `Admin::test_candidates()` sigue pública como delegada: la usan las pruebas.

## [1.22.17] — 2026-11-02

### Cambiado

- **el registro de publicaciones y la cola de moderación salen de `Admin`** a `Vista_Registro`:
  253 líneas menos. `class-admin.php` queda en **2.396** líneas (eran 2.817 al empezar).
  `render_log_page()` sigue siendo público como delegado: lo usan las pruebas de pantalla.

## [1.22.16] — 2026-11-02

### Cambiado

- **la guía de configuración sale de `Admin`**: era el método más largo de la clase que no tocaba
  nada —solo HTML—, 168 líneas. Ahora es `Vista_Guia::render()` y `class-admin.php` baja de
  2.817 a **2.649** líneas. El HTML se compara byte a byte contra la captura previa del panel.

## [1.22.15] — 2026-11-02

### Cambiado

- **suelo de PHP a 8.2**: Core lo exige desde 2.3.55 (la librería de QR que ahora comparte pide 8.2). Declararlo evita prometer una versión en la que el plugin no puede funcionar.

## [1.22.14] — 2026-11-01

### Cambiado

- **las reglas de Instagram y los tipos del calendario**

## [1.22.13] — 2026-10-26

### Cambiado

- **contenedor y arnes de pruebas**
- El contenedor se puede soltar para probar el arranque.
- Los tres dobles del arnes copian el contrato real.

## [1.22.12] — 2026-10-20

### Arreglado

- **El plugin seguía cargándose sin el núcleo.** El aviso existía, pero colgado de `plugins_loaded` y
  sin parar el arranque: cualquier gancho suyo que tocara una clase de Convoca Core reventaba con
  «class not found» en front, en un cron o en una petición REST, donde el aviso del escritorio no lo
  ve nadie. Ahora hay guarda de arranque, como en las otras ocho extensiones.
- La comprobación pasa a ser por clase (`Convoca\Core\Utils`) y no por la constante
  `CONVOCA_COMMON_VERSION`, que es del nombre anterior del núcleo.

## [1.22.11] — 2026-10-16

### Arreglado
- **El ✅ de un canal salía sin haber comprobado nunca la credencial (issue #10).** `channel_status()`
  sólo miraba si había token: sin ninguna verificación guardada caía en el ✅ «Configurado», y la
  pantalla daba por buena una conexión que no había hecho ni una llamada. Ahora, si no hay verificación
  (o si la configuración cambió y la anterior ya no vale), el estado es **⚠️ «Sin comprobar»** con el
  mensaje que ya tenía `Credential_Health` («Todavía no se ha comprobado que esta credencial funcione»).
  El ✅ queda para lo que de verdad se ha verificado.

### Pruebas
- El test que daba por bueno el ✅ sin verificar se ha reescrito (codificaba el defecto) y se añade el
  caso contrario: un canal verificado sigue viéndose «Configurado». 267 tests, 1024 aserciones.

## [1.22.10] — 2026-10-16

### Arreglado
- **`composer test` moría antes de llegar a las pruebas (issue #9).** Empezaba por `test:cs`, el formateador
  (`php-cs-fixer` con las reglas por defecto), que salía con error en 35 de los 66 ficheros y cortaba la
  cadena: las 266 pruebas **no se ejecutaban nunca** y el comando parecía «rojo por estilo». Ahora el paso
  de estilo es el del proyecto (`phpcs --standard=.phpcs.xml.dist`), el mismo que exige el CI, y
  `composer test` termina en 0.
### Cambiado
- El formateador queda **fuera** de `composer test` (sigue disponible en `test:cs` y `test:cs-fix`), con el
  motivo escrito en el README: no se reformatean los 35 ficheros mientras no se decida hacerlo.

## [1.22.9] — 2026-10-15

### Arreglado
- **La traducción inglesa que viajaba con el plugin era de un mes antes que su catálogo.** El `.mo` era del
  11/09 y el `.po` se actualizó el 12/10, así que el inglés publicado no llegaba a las 451 cadenas del
  catálogo. Regenerado con `msgfmt`. Lo destapó la comprobación nueva `CatalogoDeTraduccionTest`, que exige que
  el `.mo` corresponda byte a byte a su `.po`: sin ella, un `.mo` viejo no se ve por ningún lado.

### Añadido
- **`CatalogoDeTraduccionTest`**: comprueba que cada `.po` y el `.pot` compilan con `msgfmt -c` y que el `.mo`
  corresponde a su `.po`. Si falta `msgfmt`, falla diciendo el motivo en vez de saltarse.

## 1.22.8 — 2026-10-15

### Arreglado
- **El reparto gratis/PRO de las redes ya existe en el código (#core17).** La web vende «3 redes gratis
  (Facebook, X, LinkedIn) y 7 con PRO» y el plugin **no consultaba la licencia en ningún sitio**: los ocho
  canales publicaban siempre, con licencia o sin ella. El reparto se aplica en el único sitio por el que
  pasan el editor, la cola, el REST y el historial, así que no queda una puerta que se olvide. Sin núcleo
  instalado no hay forma de validar nada, así que se aplica el mismo reparto, con el filtro
  `convoca_publisher_redes_pro` para quien gestione la licencia por otra vía.
- **Aviso en el panel** diciendo qué cuatro redes van con la licencia, para que no parezcan un fallo.
- Pruebas `tests/Unit/CanalesLicenciaTest.php`: sin licencia quedan Facebook (con Instagram), LinkedIn y X;
  con licencia pasan las ocho.

# Changelog

## 1.22.7 (2026-10-14)

### Arreglado

- **Un cron de una versión anterior seguía corriendo cada hora.** `convoca_publisher_retry_process`
  (nombre que ya no usa ningún fichero del plugin, y que no tenía callback) seguía agendado en Lugg y
  en la demo; WordPress reprograma los eventos recurrentes, y el único sitio que lo limpiaba era el
  hook de desactivación, que no llega a ejecutarse nunca en un despliegue por copia de ficheros.
  Ahora lo limpia una migración por versión enganchada en `init`, que corre también con el cron.

### Pruebas

- `MigradorDeGanchosHeredadosTest`: limpia al cambiar la versión; **no** repite con la versión al día;
  y falla si alguien vuelve a programar un gancho de la lista de heredados.

## 1.22.6 (2026-10-13)

### Arreglado

- **Desinstalación**: se limpian todas las tareas programadas del plugin (antes se quedaban puestas y
  seguían disparándose tras borrarlo). Prueba de contrato: todo gancho programado tiene que aparecer
  en `uninstall.php`.
  *(Entrada recuperada del `readme.txt`: esta versión se publicó sin entrada aquí.)*

## 1.22.5 (2026-10-13)

### Arreglado

- **`PHP Deprecated` en el historial de publicación**: el enlace «editar» de cada fila pasaba
  `get_edit_post_link()` directo a `esc_url()`; con una entrada borrada eso deja `ltrim( null )` en el
  registro. Ahora, si no hay enlace, se pinta el título sin `<a>`.

### Pruebas

- `EnlacesDeEdicionTest` (probado en negativo: con el defecto repuesto, falla).

## 1.22.4 (2026-10-12)

### Cambiado
- **Estilo y conformidad con el estándar del ecosistema (sin cambios de comportamiento).**
  El plugin era el único del ecosistema sin PHPCS en su CI. Se añade `.phpcs.xml.dist` con las
  mismas exclusiones documentadas que el resto, se reformatea con `phpcbf` (14.638 errores de
  formato) y se completa la descripción corta de 11 docblocks.
- Nuevo job de **PHPCS** en el CI, sin `|| true`.

## v1.22.3 (2026-10-12)

### Arreglado
- **El nombre de un cliente aparecia en el producto**: los ejemplos de nombre de cuenta
  («Telegram - Centro Social») salian en el `readme.txt` que se publica en la ficha de
  WordPress.org, en tres ficheros de `includes/` y en los catalogos de traduccion. Pasan a
  un ejemplo generico que no nombra a nadie. Lo caza el barrido de higiene de datos.

## [1.22.2] - 2026-09-23

### Arreglado
- **Los dos botones de la página de historial no funcionaban**: los enlaces apuntaban a `admin.php?action=convoca_publisher_delete_log` / `…_retry_log`, pero los handlers seguían registrados como `admin_action_cp_delete_log` / `admin_action_cp_retry_log`. El desajuste venía del refactor de prefijos, que renombró enlaces y nonces pero no los `add_action()`. Ahora «Limpiar historial» y «Reintentar» hacen lo que dicen.

### Eliminado (código muerto auditado)
- Cuatro acciones AJAX sin ningún productor y sin nonce que se genere en el plugin: `clear_log`, `republish`, `dismiss_notice` y `test_publish` (esta última, además, se saltaba el canal de pruebas). Se conservan sus flujos reales: el enlace de limpiar historial, el formulario de prueba y «Compartir ahora».
- El botón «Republicar» del metabox, al que no escuchaba ningún JavaScript.
- Auditoría completa y decisiones en `docs/deuda-tecnica.md`.


## [1.22.1] - 2026-09-23

### Cambiado (interno)
- Los identificadores internos pierden el prefijo `cp_`: 10 acciones `admin-post`, 6 acciones AJAX, 5 campos de formulario, sus atributos `data-*` y la constante `CP_MIN_WP` pasan a `convoca_publisher_*` / `CONVOCA_PUBLISHER_MIN_WP`.
- Verificado sobre WordPress real: los 10 + 6 ganchos cargan con el nombre nuevo, no queda ninguno con el viejo, los nonces validan y el panel registra sus páginas.
- Se conserva `cp_test_reset()`, ayudante del propio banco de pruebas (no es API ni identificador de producto).
 — convoca-publisher

## v1.21.1 (2026-09-11)

### 🐛 Correcciones
- Telegram no activaba el modo HTML cuando la opción estaba vacía y el `<b>` se veía como etiqueta; una opción vacía vuelve a significar HTML.
- Mastodon no acepta HTML al publicar (su API recibe texto plano), así que el título en negrita queda solo para Telegram.
- En las redes que interpretan HTML, los valores que vienen de la entrada se escapan (una sola vez) para que un `&` o un `<` no rompan el mensaje.

## v1.21.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- Nueva variable `{titulo_negrita}`: el título en negrita en las redes que admiten formato (Telegram en modo HTML y Mastodon) y tal cual en las demás, para que una misma plantilla valga en todas.

### 🐛 Correcciones
- El enlace ya no sale dos veces: Telegram, Mastodon y X solo lo añaden si el mensaje no lo lleva ya.

## v1.20.2 (2026-09-11)

### 🐛 Correcciones
- Los hashtags repetidos salen una sola vez: dos etiquetas que normalizan al mismo hashtag ya no lo duplican, y el tope de 5 cuenta hashtags distintos.

## v1.20.1 (2026-09-11)

### 🐛 Correcciones
- Guardar una plantilla daba un error 500 (bucle infinito en el saneador del intervalo de la cola).
- La sección del editor pasa a llamarse «Publicar en RRSS» y su texto ya no miente: dice la verdad según el ajuste de auto-publicación.

## v1.20.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Iconos de red propios** en SVG (sin peticiones externas), en la lista de canales y en la cabecera de cada cuenta.

### 🐛 Correcciones
- Una clase nueva no se cargaba en producción (el mapa de autoload desplegado estaba desactualizado); ahora las clases se cargan directamente, sin depender del paso de construcción.

## v1.19.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- Dos variables nuevas: `{categorias_hashtags}` (primeras 5 categorías como hashtags) y `{entradilla}` (el texto anterior a «seguir leyendo», o el extracto si no lo lleva).

### 🐛 Correcciones
- Las variables se sustituyen sin distinguir mayúsculas: un `{Title}` ya no se publica literal.
- `{categorias}` se comía el prefijo de `{categorias_hashtags}`; ahora se sustituye de la variable más larga a la más corta.

## v1.18.1 (2026-09-11)

### 🌍 Traducciones
- Catálogo regenerado y al día (453 cadenas), con las traducciones difusas corregidas a mano.

### 🐛 Correcciones
- La verificación de Instagram decía que la publicación por API no estaba implementada (desde la 1.17.0 sí lo está); corregido en el origen.

## v1.18.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Canal de pruebas**: en la pestaña Probar se puede elegir un único canal de destino (recomendado: un Telegram propio) para probar sin publicar en las redes reales. Sin canal elegido, se comporta como antes y avisa de que publica en las redes configuradas.

## v1.17.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Instagram se publica de verdad**: el canal de Facebook publica ahora también en Instagram con el flujo oficial de Meta (contenedor de medios y publicación). Sin imagen destacada no se intenta; si Instagram falla, el muro de Facebook ya publicado no se duplica.

## v1.16.2 (2026-09-11)

### 🔧 Mejoras
- Instagram deja de anunciarse como si publicara: la verificación pregunta ahora a Meta de verdad y confirma el ID, el permiso de publicación y la cuota restante de 24 h.

## v1.16.1 (2026-09-11)

### 🐛 Correcciones
- El aviso de caducidad de Facebook era falso: los tokens de página de larga duración no caducan, así que Facebook pasa a «no caduca».
- La pantalla de un canal mostraba un campo de plantilla vacío que no hacía nada; ahora no aparece.

## v1.16.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- Cuatro variables nuevas: `{categorias}`, `{etiquetas}`, `{sitio}` y `{autor_url}`. La categoría por defecto del sitio se ignora para no publicar «Uncategorized» en cada envío.

## v1.15.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Insertar variables con botones**: cada campo de plantilla trae botones para insertar las siete variables y volver a la plantilla de fábrica de esa red.
- **Contador y vista previa por red**: panel de vista previa con la entrada que se elija; el contador usa las reglas reales de cada red (en X muestra exactamente los caracteres que se enviarán).

## v1.14.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Plantillas multilínea**: los tres niveles (global, red y cuenta) pasan de campo de una línea a área de texto.
- **Plantilla de fábrica visible**: cada red muestra bajo su campo cuál es su plantilla por defecto y si ahora mismo usa esa o la global.

### 🔧 Mejoras
- La plantilla de fábrica de X pasa a ser corta y sin hashtags (no caben con el enlace).

## v1.13.1 (2026-09-11)

### 🐛 Correcciones
- La prueba de publicación no listaba las entradas (el desplegable salía vacío); ahora lista las entradas publicadas de verdad.

## v1.13.0 (2026-09-11)

### 🌍 Traducciones
- Traducción completa del plugin al inglés (en_US).
- Las traducciones al inglés viajan en el repositorio, de modo que un paquete hecho desde el repo ya no sale sin inglés.

## v1.12.2 (2026-09-11)

### 🧹 Mantenimiento
- Refactor interno del historial (sin cambios de comportamiento).

## v1.12.1 (2026-09-11)

### 🐛 Correcciones
- Los avisos de validación (falta de imagen destacada, título vacío o recortado) ya no aparecen como envíos fallidos en el historial.

## v1.12.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Historial con filtros** por red, cuenta y resultado.
- **Reintento individual**: se puede reintentar un envío concreto desde el historial, sin tocar las demás cuentas.

## v1.11.1 (2026-09-11)

### 🔧 Mejoras
- La pestaña Guía explica primero cómo funciona el plugin (varias cuentas por red, de dónde sale el mensaje, la cola y qué pasa cuando algo falla) antes de los pasos de cada red.

## v1.11.0 (2026-09-11)

### 🧹 Mantenimiento
- Formateo del código base (sin cambios de comportamiento).

## v1.10.2 (2026-09-11)

### 🐛 Correcciones
- El aviso de envíos parados contaba solo los que cabían en la lista (decía «5» con ocho parados); ahora cuenta el total real.

## v1.10.1 (2026-09-11)

### 🐛 Correcciones
- El widget mostraba la misma entrada dos veces (programada y con reintento vivo) y pintaba como fallidos los avisos del propio plugin.

## v1.10.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Widget de escritorio**: de un vistazo, lo que salió, lo que se quedó atascado y lo último. Si hay algo parado, avisa y lleva a la cola.

## v1.9.3 (2026-09-11)

### 🐛 Correcciones
- El plazo de caducidad ahora refleja el token real de cada red: TikTok (~24 h) y Google My Business (~1 h) caducan de verdad y ya no figuran como «no caduca».

## v1.9.2 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Aviso de caducidad de credenciales**: el canal avisa antes de que su token caduque («caduca pronto», «puede haber caducado») en vez de enterarse por un envío perdido. No inventa fechas, y las redes cuyo token no caduca (Telegram, Mastodon) no dan avisos falsos.

## v1.9.1 (2026-09-11)

### 🐛 Correcciones
- Un envío que fallaba se perdía: ahora se reintenta hasta cinco veces y, agotadas, queda a la vista para darle salida.
- La cola muestra lo que se quedó atrasado (cron sin correr, sitio caído, espaciado).

### ✨ Nuevas funcionalidades
- Aviso por correo (configurable) cuando un envío no sale tras varios intentos.

## v1.9.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Compartir por cuenta**: botón «compartir ahora en esta cuenta» en el editor y acción en el listado de entradas, con un único camino de publicación.
- **Mensaje propio de la entrada** con vista previa real y contador por red; manda sobre la plantilla de la cuenta.
- **Reglas por red**: límites (duros y recomendados), peso de los enlaces según la red y recorte que conserva el enlace; lo que no cabe ya no falla en silencio.

## v1.8.1 (2026-09-11)

### 🐛 Correcciones
- La vista de semana de la cola no avanzaba de semana (volvía a la primera del mes).
- El aviso de privacidad y el enlace de ajustes mandaban a una pestaña con otro nombre; ahora llevan a «Configuración».

## v1.8.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Calendario de cola**: rejilla de mes y semana con los envíos de cada día, lo que espera turno, lo atascado y lo último que salió.
- **Reprogramar arrastrando**: se puede mover un envío a otro día (o con formulario de fecha/hora), quitarlo de la cola y recolocar ahora.
- El espaciado entre envíos se configura en la pestaña Configuración.

## v1.7.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Cola unificada**: junta los envíos programados, los reintentos y lo ya enviado en una sola vista.
- **Espaciado entre envíos**: los envíos programados se reparten en el tiempo (sin espaciado, 15 o 30 min, 1 o 2 horas) en lugar de salir todos a la vez.

### 🐛 Correcciones
- La pestaña de plantillas listaba por cuenta y guardaba opciones que el publicador no leía; ahora lista por red y explica los tres niveles.

## v1.6.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Varias cuentas por red**: cada cuenta tiene su nombre visible, sus credenciales y su plantilla. El editor, la cola y el historial trabajan por cuenta (hasta cinco por red).
- La configuración previa de «un token por red» se migra automáticamente a una cuenta por red.

### 🔧 Mejoras
- Tokens cifrados por cuenta (AES-256-GCM), con el mismo formato que antes.

## v1.5.0 (2026-09-11)

### ✨ Nuevas funcionalidades
- **Pantalla por canal**: «Canales» pasa a ser la pantalla principal, con una tarjeta por red que muestra su estado (✅/❌/⚠️/🔑) y, al entrar, todo lo del canal junto: credenciales, plantilla, «Verificar conexión» y el enlace a su guía.
- **Asistente de inicio** que guía la primera configuración (Telegram → Mastodon → el resto) cuando no hay nada configurado.

### 🔧 Mejoras
- El estado de cada canal sale de la última verificación guardada y se ignora si cambió la configuración (no se muestra un error viejo con un token nuevo).
- CSS y JS en ficheros propios, cargados solo donde tocan; modo oscuro y foco visible.

## v1.4.5 (2026-09-11)

### 🐛 Correcciones
- El registro de canales dependía del mapa de clases de Composer: un canal nuevo sin regenerar el mapa desaparecía. Ahora se carga el fichero y se usa la clase declarada.

## v1.4.4 (2026-09-11)

### 🐛 Correcciones
- El registro encontraba cero canales y el plugin no publicaba en ninguna red; la pantalla de configuración tampoco mostraba los campos de token.

## v1.4.3 (2026-09-10)

### ✨ Nuevas funcionalidades
- **Reintentos con backoff real**: cuando una red falla, el envío se reintenta automáticamente con esperas crecientes (1 h, 4 h, 12 h, 24 h, 72 h) hasta 5 intentos; agotados, se marca como fallido y se avisa al administrador por correo.
- **Moderación previa configurable**: nueva pestaña «Moderación» con el listado de pendientes y acciones Aprobar/Rechazar. La publicación pendiente no se envía hasta aprobarla.

### 🐛 Correcciones
- El checkbox del aviso de privacidad no se podía marcar: el estado nunca se guardaba y el aviso no desaparecía.
- Dos crons solapados podían publicar el mismo post dos veces; ahora cada envío se reclama de forma atómica y solo un proceso lo gana.
- Al desactivar el plugin saltaba un error fatal (el hook no llevaba el namespace).
- La desinstalación dejaba tablas, opciones y eventos de cron huérfanos; ahora se limpian, con opción de conservar los datos.
- La constante de versión estaba congelada y el CDN servía JS/CSS antiguos; ahora sigue al header del plugin.

### 📦 Infraestructura
- Preparación para WordPress.org: Plugin Check 0 errores, textdomain duplicado eliminado, «Tested up to 7.1» y CI con plugin-check.
- Email de contacto unificado (hola@mg.getconvoca.app), fuera del dominio inexistente convoca.org.

## v1.4.2 (2026-09-05)

### 🔐 Security
- Cifrado de tokens solo para opciones propias (`convoca_publisher_*`)

## v1.4.1 (2026-08-07)

### ✨ Mejoras
- **Envío diferido a redes**: la publicación se programa vía cron (`convoca_publisher_async_publish`, ~5s después). El guardado del post ya no se bloquea por la latencia de las redes.

## v1.4.0 (2026-06-28)

### ✨ Nuevas funcionalidades
- **verify_connection()**: Verificación real de conexión con cada red social vía API. Botón "🔍 Verificar conexión" en pestaña Canales
- **Guía integrada**: Nueva pestaña "📖 Guía" con instrucciones paso a paso para obtener credenciales de cada red social
- **Programación por post**: Campo "Programar publicación" en el metabox del editor. Elige una fecha/hora futura para publicar en redes
- **Validaciones pre-publicación**: Avisa si falta el título o la imagen destacada antes de enviar a redes
- **Soporte para 7 canales**: Facebook/Instagram, LinkedIn, Twitter/X, TikTok, Google My Business, Telegram, Mastodon

### 🧪 Tests
- 32 tests unitarios (verify_connection, mensajes, imágenes destacadas)
- PHPStan nivel 6, 0 errores

### 🔧 Mejoras
- **get_channel()**: Nuevo método público en Plugin para obtener un canal por ID
- Cron cada 15 minutos para publicaciones programadas
- Warnings visibles en metabox del editor + registrados en historial

---

## v1.3.1 (2026-06-24)

### ✨ Improvements
- Añadido license gating: FREE=3 canales, PRO=7 canales
- Mejoras menores de estabilidad y rendimiento

### 📦 Infrastructure
- Updated release ZIPs on getconvoca.app
- Demo environment synchronized

---

*Las entradas desde la v1.4.3 se reconstruyeron desde el historial de git: estas versiones no tienen tag, así que la fuente son los mensajes de commit y las subidas de versión del header del plugin.*
