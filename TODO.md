# TODO de touch-data

## Objetivo

`touch-data` da a las rutas de [Touch](https://github.com/ericktucto/touch) objetos con tipos (DTO) hechos con el
cuerpo, la query y los parámetros de la ruta, ya validados con [Valinor](https://github.com/CuyZ/Valinor). Es un
paquete aparte (`ericktucto/touch-data`), y usa el punto de extensión `Touch\Http\ArgumentResolver` de Touch
`v1.10.0`. `validate()` de Touch, con arrays, sigue igual: las dos formas conviven.

Lo primero es que se lea fácil, tanto una ruta que lo usa como el código del paquete.

## Ahora

### `v0.1.0`: la primera versión

**Por qué.** El 2026-12-28 el autor decidió que el DTO va en un paquete aparte, con Valinor y no con Symfony
Serializer y Validator (la comparación y sus motivos están en el `TODO.md` de Touch, en "En proyectos aparte"). Creó
el repositorio `ericktucto/touch-data` y pidió prepararlo para publicarlo en Packagist.

**Objetivo:** que una ruta reciba un DTO del cuerpo o de la query, y los parámetros de su path con su tipo, con los
errores en el mismo formato que `validate()` de Touch.

**Terminado cuando:** funcione con tests de punta a punta (una aplicación de Touch con el provider); las rutas de
siempre de Touch respondan igual; funcione con el contenedor compilado; y `composer check` esté en verde, también en
la CI.

#### Decisiones

1. **Una ruta pide sus datos con atributos del paquete**, no con los de Valinor (`#[FromBody(asRoot: true)]`), que
   se leen peor:
   ```php
   $app->route()->post('/users', fn(#[Body] CreateUser $user) => Response::created($user, '/users/1'));
   $app->route()->get('/users', fn(#[Query] UserFilters $filters) => ...);
   $app->route()->put('/users/{id:number}', fn(int $id, #[Body] UpdateUser $data, Request $request) => ...);
   ```
   - `#[Body]`: el cuerpo entero, JSON o formulario (lo que da `body()` de Touch), a la clase del parámetro.
   - `#[Query]`: la query entera, a la clase del parámetro.
   - **Un parámetro con el nombre de un parámetro del path** (`int $id` en `/users/{id}`) recibe ese valor, con el
     tipo del parámetro: `int`, `float`, `string`, `bool` o un enum respaldado.
   - **Un parámetro del tipo de la petición** (`Request`, `ServerRequestInterface`) recibe la petición.
   - **Un parámetro con valor por defecto** que no es nada de lo anterior se queda con su valor por defecto.
   No hay campos sueltos del cuerpo por nombre (como hace Valinor sin atributos): una ruta con cinco parámetros
   del cuerpo se lee peor que una con un DTO.
2. **Solo atiende las rutas que lo piden**: las que tienen un parámetro con `#[Body]` o `#[Query]`, o con el nombre
   de un parámetro de su path. A las demás el resolver les devuelve `null`, y Touch las llama como siempre, con
   `($request, $args)`. Un parámetro que no sabe llenar en una ruta que sí atiende es un error de programación: un
   `500` con un mensaje que dice qué parámetro es y cómo pedirlo.
3. **Errores:**
   - Del cuerpo y de la query: un `422` con la `ValidationException` de Touch, con los errores de cada campo
     (`address.city`, `tags.1`) y todos a la vez: los del cuerpo y los de la query juntos. Es el mismo formato que
     `validate()`.
   - De un parámetro del path que no es de su tipo (`/users/abc` para `int $id`): un `404`, como una URL que no
     existe. El README recomienda además la condición en la ruta (`{id:number}`), y así esa petición ni llega.
   - Un JSON mal formado ya es un `400` de Touch (`body()`).
   - **Mensajes cortos en inglés y sin el valor enviado**: podría ser una contraseña, y con el plugin de
     formularios HTML de Touch los errores se guardan en la sesión.
4. **Tipos:**
   - El cuerpo JSON se lee estricto: JSON trae tipos, y `"30"` donde se espera un número es un error del cliente.
   - Un formulario, la query y el path solo traen texto, así que se convierte (`"30"` a `30`).
   - Las claves que sobran se ignoran: el DTO solo recibe lo que declara, un formulario trae campos como `_token`,
     y `validate()` de Touch también devuelve solo los campos que tienen reglas.
5. **Reglas:** lo que dicen los tipos de Valinor (`non-empty-string`, `int<18, max>`, `list<Address>`, enums) y
   tres atributos del paquete para lo que los tipos no dicen: `#[Email]`, `#[Length(min: ..., max: ...)]` y
   `#[Pattern('/.../')]`. Para una regla entre campos o que necesita la aplicación, el constructor del DTO lanza
   `InvalidData` con el mensaje. Valinor no aplica, ni avisa, un atributo cuyos tipos no coinciden con los de la
   propiedad, así que cada regla tiene tests con `string`, `?string`, `non-empty-string` y valor por defecto, y el
   README lo avisa a quien escriba reglas propias.
6. **Se activa con un provider:** `$kernel->addProvider(new DataProvider())`, que registra el `ArgumentResolver`.
   La opción `cacheDir` guarda la caché de Valinor en una carpeta, para producción. Funciona con el contenedor
   compilado de Touch.
7. **`v0.1.0`, antes de la 1.0:** la API puede cambiar entre versiones menores mientras se usa en un proyecto real;
   la `1.0.0` llega cuando esté probada. Pide PHP 8.4, `ericktucto/touch: ^1.10` y `cuyz/valinor: ^2.8`.
8. **Las mismas herramientas que Touch:** `composer check` (phpunit, phpcs, php-cs-fixer con PER-CS y psalm a nivel
   3), la CI en GitHub Actions con PHP 8.4, y para publicar un tag `v*` con `scripts/release.sh`, un workflow que
   crea la GitHub Release y avisa a Packagist (con secrets opcionales). Licencia MIT.

#### Decidido al implementar y en la revisión

- **Un campo vacío de un formulario o de la query cuenta como no enviado.** Así `?age=` para `?int $age = null` da
  `null`, `?search=` usa el valor por defecto, y un campo obligatorio vacío dice "This field is required.", que es lo
  que significa un input vacío en HTML. Un grupo con todos sus campos vacíos también cuenta como no enviado: un
  `?Address $address = null` queda en `null`. En un JSON, `""` sigue siendo un texto. Un checkbox manda `on`, que no
  es un booleano: el README recomienda `value="1"`.
- **Los números no finitos** (`1e400`) son un error: `422` en el cuerpo y la query, `404` en el path. Si no, la
  respuesta en JSON de ese número sale vacía.
- **Las claves que manda el cliente no aparecen en los errores** de una lista: el error va en la ruta de la lista
  (`tags`), no en `tags.<clave>`, y lo mismo con una clave que no vale en un `array<int, X>`. Las claves válidas de
  un mapa (`array<string, X>`) sí aparecen, y el README lo dice.
- **Errores de programación, cuanto antes:** un `#[Pattern]` con una regex que no vale lanza al usarse (un `500` que
  se registra, no un `422` en cada petición), y un `cacheDir` que no se puede escribir falla al crear la aplicación.
- **La carpeta de la caché ejecuta código** (Valinor hace `require` de sus archivos): el README pide que esté fuera
  del directorio público y que solo la aplicación pueda escribir en ella, y vaciarla en cada deploy, porque no se
  refresca cuando cambia una clase.
- **El nombre del campo de un error** es el del DTO: el de un enum que recibe un objeto es el campo, no el
  `campo.value` interno de Valinor. `InvalidData` pone su error en la ruta del objeto (`main`, `extras.1`), o en
  `body` o `query` cuando es el DTO de la raíz.
- **Límites que quedan documentados:** un objeto anidado de una sola propiedad no ignora las claves que sobran
  (Valinor lo lee como el valor de esa propiedad); un segmento opcional del path (`/users[/{id}]`) que falta deja
  la ruta sin el parámetro; un `array` sin tipo en el docblock (`list<…>`) es un `500`; y una regla en una lista
  (`list<string>`) no se aplica.
- **El formulario y la query solo se convierten a `bool`, `int` y `float`**, no a texto, para que un número no se
  salte las reglas de un texto.
- **`composer.json` declara lo que el código usa directamente**: `php-di/php-di`, `league/route`,
  `psr/http-message` y `ext-mbstring`, aunque lleguen con Touch.

#### Pasos

- [x] 1. El paquete: estructura, herramientas, CI, el provider, el resolver, los atributos, `InvalidData`, los
      tests y el README.
- [x] 2. Subir `main` a GitHub.
- [x] 3. Enviar el paquete a Packagist y activar su actualización automática (lo hace el autor).
- [x] 4. Publicar `v0.1.0`.

Publicada en Packagist como `v0.1.0`.

### `v0.2.0`: la caché de Valinor para quien vacía las cachés

**Por qué.** `touch-console` tendrá `cache:clear`, que vacía las cachés que declaran los providers con
`CachingProvider`, la interfaz de Touch `v1.12.0`. El autor lo decidió el 2026-12-29: así no hay que configurar las
carpetas a mano, y no se tocan las sesiones ni los límites de peticiones. El plan entero está en el `TODO.md` de
Touch, en "`touch-console` `v0.1.0`, con Touch `v1.12.0`".

**Objetivo:** que `DataProvider` diga cuál es su carpeta de caché.

**Terminado cuando:** `DataProvider` implemente `CachingProvider` con tests, y `composer check` siga en verde.

#### Decisiones

1. **`cacheDirectories()` devuelve `cacheDir`, o `[]` sin ella**, tal como se dio. Como pide la interfaz, la carpeta
   tiene que ser absoluta: una relativa se lee contra la carpeta actual, que no es la misma en el servidor web que en
   un comando. Lo dicen el docblock y el README.
2. **Pide Touch `^1.12`**, la primera versión con `CachingProvider`.
3. **Versión `v0.2.0`**: antes de la 1.0, una función nueva es una versión menor.

#### Pasos

- [x] 1. `DataProvider` implementa `CachingProvider`, con tests y el README.
- [x] 2. Publicar `v0.2.0`.

Publicada en Packagist como `v0.2.0`.

### `v0.3.0`: archivos subidos en el DTO

**Por qué.** Un formulario `multipart/form-data` trae el texto en `getParsedBody()` y los archivos aparte, en
`getUploadedFiles()`. `#[Body]` solo leía el texto, así que una ruta que recibe una foto tenía que pedir también la
petición y revisar el archivo a mano. El 2026-12-29 el autor pidió hacerlo sin él, por la ruta más obvia y legible
para quien lo usa.

**Objetivo:** que un DTO declare un archivo como un campo más, y lo reciba ya revisado:

```php
final class NewAvatar
{
    public function __construct(
        public readonly string $name,
        #[MaxSize('2M')] #[MediaType('image/png', 'image/jpeg')] public readonly UploadedFileInterface $photo,
    ) {}
}

$app->route()->post('/avatar', fn(#[Body] NewAvatar $data) => ...);
```

**Terminado cuando:** funcione con tests de punta a punta, también los errores de subida; las rutas sin archivos
respondan igual; y `composer check` siga en verde.

#### Decisiones

1. **Los archivos llegan con `#[Body]`, junto con el texto del formulario.** No hay un atributo nuevo para pedirlos:
   un formulario es uno solo para quien lo envía, y así lo recibe la ruta. Un campo con el tipo de PSR-7,
   `UploadedFileInterface`, recibe el archivo; `?UploadedFileInterface $cover = null`, uno opcional; y
   `list<UploadedFileInterface>`, los de un `photos[]`. También dentro de un objeto anidado (`profile[avatar]`). Si
   un texto y un archivo tienen el mismo nombre, gana el archivo. El tipo es la interfaz, no una clase de Guzzle.
2. **Un input de archivo vacío no cuenta como enviado**, igual que un input de texto vacío: el navegador lo manda
   con `UPLOAD_ERR_NO_FILE`. Así se aplica el valor por defecto, un campo nullable queda en `null` y uno obligatorio
   dice que es obligatorio.
3. **Un archivo que no subió bien no llega a la ruta.** Lo revisa un convertidor de Valinor para todo
   `UploadedFileInterface`, como `FiniteFloat` con los `float`:
   - un texto donde va un archivo: `422`, "Must be a file.";
   - más grande que lo que permite PHP (`UPLOAD_ERR_INI_SIZE`, `UPLOAD_ERR_FORM_SIZE`): `422`, "The file is too
     large.";
   - cortado a medio camino (`UPLOAD_ERR_PARTIAL`): `422`, "The file was not uploaded completely.";
   - sin carpeta temporal, sin poder escribirla o parado por una extensión de PHP (`UPLOAD_ERR_NO_TMP_DIR`,
     `UPLOAD_ERR_CANT_WRITE`, `UPLOAD_ERR_EXTENSION`): un `500` con el motivo en el log. Es un fallo del servidor, y
     el cliente no puede arreglarlo.
4. **Dos reglas, como atributos, igual que `#[Length]`:**
   - `#[MaxSize('2M')]`: el archivo pesa como mucho eso. En bytes, o con `K`, `M` o `G` (de 1024, como en
     `php.ini`), así se lee igual que `upload_max_filesize`. Un formato que no es válido es un `LogicException`, como
     una expresión mal escrita en `#[Pattern]`. Mensaje: "Must be at most 2 MB.".
   - `#[MediaType('image/png', 'image/jpeg')]`: el tipo real del archivo, que se lee de su contenido con `finfo`.
     `getClientMediaType()` lo pone el cliente, así que no sirve para revisarlo. Mensaje: "Must be a file of type:
     image/png, image/jpeg.".
   - Las dos llaman primero a `$next`: así solo ven archivos que subieron bien.
   - Como las reglas de texto, Valinor las ignora sin avisar en una lista: los archivos de un
     `list<UploadedFileInterface>` se revisan en el constructor, con `InvalidData`. Lo dice el README.
5. **`ext-fileinfo` pasa a `require`**: viene activada en PHP, y así `#[MediaType]` no falla en producción.
6. **El README** tiene una sección para los archivos, con:
   - los límites de `php.ini`: si el cuerpo entero pasa de `post_max_size`, PHP descarta todo, y el cliente recibe
     "This field is required." en cada campo;
   - el aviso que ya da Touch: no guardar el archivo con el nombre ni el tipo que manda el cliente, y no dejarlo en
     la carpeta pública;
   - no aceptar `image/svg+xml` si se sirven los archivos: un SVG puede llevar scripts.
7. **Versión `v0.3.0`**: antes de la 1.0, una función nueva es una versión menor. Sigue pidiendo Touch `^1.12`, que
   ya normaliza los archivos de PSR-7.

#### Decidido al implementar y en la revisión

- **Dos convertidores para los archivos, no uno.** Valinor llama al de `UploadedFileInterface` también con `null`,
  incluso en un `?UploadedFileInterface`, y un JSON `{"photo": null}` daba un `500`. `FileUpload::orNull()`, que solo
  usa donde cabe un `null`, lo deja pasar antes. Ahora el obligatorio dice "This field is required." y el nullable
  queda en `null`.
- **Un `?UploadedFileInterface` sin valor por defecto es obligatorio**, como ya pasa con `?int $age` en el texto.
  Para que sea opcional, `= null`, que es como lo muestra el README.
- **El texto y los archivos se juntan con un método propio, no con `array_replace_recursive`.** Con él, `items[0]`
  con solo un archivo quedaba después de `items[1]` con texto, y la lista daba "Must be a list.". Ahora las claves
  enteras se ordenan, también las de un mapa `array<int, X>` que llegue en un formulario. Es inofensivo.
- **Un `#[MaxSize]` que no cabe en un `int`** (`'99999999999999999999G'`) es un `LogicException`, como uno mal
  escrito. Antes daba un `TypeError`, Valinor descartaba el atributo y el archivo pasaba sin límite.
- **`#[MediaType]` con un stream que no se puede rebobinar es un `500`**: la ruta recibiría el archivo sin su
  principio. Los archivos que sube PHP sí se pueden rebobinar.
- **Con las dos reglas en un campo, se ve un solo error**: cada una revisa después de `$next`, así que la última en
  el código revisa primero, y si falla, la otra ya no revisa.
- Probado también con `php -S` y `curl`. Pasaron:
  - un PNG real, también si el cliente dice que es `text/plain`, y la ruta lo recibe entero;
  - un texto con nombre `.png`, que no pasa;
  - el input de archivo vacío;
  - una lista con archivos y texto en filas distintas.

#### Pasos

- [x] 1. Archivos en `#[Body]`, sus errores de subida y las reglas `#[MaxSize]` y `#[MediaType]`, con tests y el
      README.
- [x] 2. Publicar `v0.3.0`.

Publicada en Packagist como `v0.3.0`.

## Más adelante

- [ ] Más reglas (`Url`, `Uuid`, rangos de `float`), si hacen falta.
- [ ] Mensajes traducidos.
