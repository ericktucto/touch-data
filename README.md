# touch-data

Typed and validated objects (DTOs) for the routes of [Touch](https://github.com/ericktucto/touch), made from the body,
the query and the path with [Valinor](https://github.com/CuyZ/Valinor).

```php
$app->route()->post('/users', fn(#[Body] CreateUser $user) => Response::created(['email' => $user->email], '/users/1'));
```

The route only runs when the data is valid; otherwise the client gets a `422` with the errors of every field.
`$request->validate()` of Touch, with arrays, keeps working: use whichever suits each route.

## Installation

It needs PHP 8.4 and Touch 1.12 or later.

```bash
composer require ericktucto/touch-data
```

Add the provider before creating the application:

```php
<?php
use Touch\Application;
use Touch\Core\Kernel;
use Touch\Data\DataProvider;

$kernel = new Kernel(dirname(__DIR__));
$kernel->addProvider(new DataProvider());
$app = Application::create($kernel);
```

## Asking for data

A DTO is a plain class. Its constructor says what it takes and of which type:

```php
use Touch\Data\Email;
use Touch\Data\Length;

final class Address
{
    /** @param non-empty-string $city */
    public function __construct(public readonly string $city) {}
}

final class CreateUser
{
    /**
     * @param int<18, max>|null $age
     * @param list<Address> $addresses
     */
    public function __construct(
        #[Email] public readonly string $email,
        #[Length(min: 8)] public readonly string $password,
        public readonly ?int $age = null,
        public readonly array $addresses = [],
    ) {}
}
```

### The body

`#[Body]` gives the whole body, a form (with its [files](#files)) or JSON, as an object of the class:

```php
use Touch\Data\Body;
use Touch\Http\Response;

$app->route()->post('/users', fn(#[Body] CreateUser $user) => Response::created(['email' => $user->email], '/users/1'));
```

### Files

The files of a `multipart/form-data` form arrive with `#[Body]`, next to its text. Type the property as PSR-7's
`UploadedFileInterface`:

```php
use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\MaxSize;
use Touch\Data\MediaType;

final class NewAvatar
{
    public function __construct(
        public readonly string $name,
        #[MaxSize('2M')]
        #[MediaType('image/png', 'image/jpeg')]
        public readonly UploadedFileInterface $photo,
    ) {}
}

$app->route()->post('/avatar', fn(#[Body] NewAvatar $data) => ['size' => $data->photo->getSize()]);
```

An optional file is `?UploadedFileInterface $cover = null`, and the files of a `photos[]` input are a list:

```php
final class NewAlbum
{
    /** @param list<UploadedFileInterface> $photos */
    public function __construct(
        public readonly array $photos = [],
        public readonly ?UploadedFileInterface $cover = null,
    ) {}
}
```

A file can also be inside a nested object, such as `profile[avatar]`. An empty file input counts as not sent, like an
empty text input. The route only gets files that were uploaded well:

| What happens                                    | Answer                                        |
|-------------------------------------------------|-----------------------------------------------|
| A text where a file goes                        | `422` "Must be a file."                       |
| The file is larger than PHP or the form allows  | `422` "The file is too large."                |
| The upload was cut off                          | `422` "The file was not uploaded completely." |
| The server failed, such as a disk not writable  | `500`, with the reason in the log             |

Two [rules](#rules) check a file:

| Attribute                               | The file                                                      |
|-----------------------------------------|---------------------------------------------------------------|
| `#[MaxSize('2M')]`                      | weighs at most that: bytes, or `K`, `M`, `G` as in `php.ini`  |
| `#[MediaType('image/png', 'text/csv')]` | is of one of those types, told by its content with `fileinfo` |

They work on `UploadedFileInterface` and `?UploadedFileInterface` properties, but **not on a list**: Valinor skips
them there without any warning. Check the files of a list in the constructor:

```php
use Psr\Http\Message\UploadedFileInterface;
use Touch\Data\InvalidData;

final class Photos
{
    /** @param list<UploadedFileInterface> $photos */
    public function __construct(public readonly array $photos)
    {
        foreach ($photos as $photo) {
            if ($photo->getSize() === null || $photo->getSize() > 2 * 1024 * 1024) {
                throw new InvalidData('Each photo must be at most 2 MB.');
            }
        }
    }
}
```

Keep in mind:

- **The limits of `php.ini` come first:** `upload_max_filesize` for each file and `post_max_size` for the whole body.
  Over `post_max_size`, PHP throws everything away and the client gets "This field is required." for every field.
- **Do not trust what the client says about a file:** never save it with the name or the type it sends
  (`getClientFilename()`, `getClientMediaType()`), and do not leave it in the public directory.
- **Do not accept `image/svg+xml` if you serve the files:** an SVG can carry scripts.

### The query

`#[Query]` does the same with the query string, here `GET /users?page=2`:

```php
use Touch\Data\Query;

final class Pagination
{
    public function __construct(public readonly int $page = 1) {}
}

$app->route()->get('/users', fn(#[Query] Pagination $pagination) => ['page' => $pagination->page]);
```

### The path and the request

A parameter named as a parameter of the path receives its value with its type: `int`, `float`, `string`, `bool` or a
backed enum. A parameter typed as the request receives it, and one with a default value keeps it:

```php
use Touch\Http\Request;

$app->route()->put('/users/{id:number}', fn(int $id, #[Body] CreateUser $data, Request $request) => [
    'id' => $id,
    'email' => $data->email,
    'ip' => $request->clientIp(),
]);
```

Only the routes with `#[Body]`, `#[Query]` or a parameter named as one of their path are filled this way. The others
are called as always, with `($request, $args)`. In a route that is filled, a parameter that is none of the above is a
bug: a `500` whose log says which one.

A value of the path that is not of the type, such as `/users/abc` for `int $id`, is a `404`. A condition in the route
(`{id:number}`) is still a good idea: that request never reaches it.

A route with an optional segment, such as `/users[/{id}]`, is only recognized by `id` when the segment is there. Give
that parameter its own route, or keep `($request, $args)`.

## Rules

The types of Valinor are rules: `non-empty-string`, `positive-int`, `int<18, max>`, `list<Address>`, enums and the
[rest of them](https://valinor.cuyz.io). For what a type cannot say:

| Attribute                   | The string                                        |
|-----------------------------|---------------------------------------------------|
| `#[Email]`                  | is an email address                               |
| `#[Length(min: 2, max: 9)]` | has that many characters (either one is optional) |
| `#[Pattern('/^\d+$/')]`     | matches the regular expression                    |

They work on `string`, `?string` (`null` passes) and `non-empty-string` properties. A default value is not checked.

### Rules between fields

Throw `InvalidData` in the constructor, also for a rule that needs more than the types:

```php
use Touch\Data\InvalidData;

final class Period
{
    public function __construct(
        public readonly int $from,
        public readonly int $to,
    ) {
        if ($from > $to) {
            throw new InvalidData('The period ends before it starts.');
        }
    }
}
```

The message is the error of the object being built: its path (`period`, `bookings.1`) when it is inside another one,
and `body` or `query` when it is the whole body or query. It goes to the client, so do not put the value sent in it.
The constructor only runs when every field is valid. Any other exception thrown in it is a `500`.

A rule that needs a service, such as an email that is already registered, fits better in the route, with the
`ValidationException` of Touch.

### Your own rules

A rule is a [converter of Valinor](https://valinor.cuyz.io) that throws `InvalidData`:

```php
use CuyZ\Valinor\Mapper\AsConverter;
use Touch\Data\InvalidData;

#[AsConverter]
#[Attribute(Attribute::TARGET_PROPERTY | Attribute::TARGET_PARAMETER)]
final class Lowercase
{
    /**
     * @template T of string
     * @param T $value
     * @param callable(T): T $next
     * @return T
     */
    public function map(string $value, callable $next): string
    {
        if ($value !== mb_strtolower($value)) {
            throw new InvalidData('Must be lowercase.');
        }

        return $next($value);
    }
}
```

**Mind the types.** Valinor skips a converter, without any warning, when its types do not match the ones of the
property. With `string` as the return type and no `@template`, the rule would not run on a `non-empty-string`; a rule
for strings does not run on a `list<string>` either. Test every rule with a value that must fail.

## Errors

| Status | When                                                              |
|--------|-------------------------------------------------------------------|
| `422`  | The body or the query is not valid                                |
| `404`  | A value of the path is not of the type of its parameter           |
| `400`  | The JSON body is malformed                                        |
| `500`  | The server could not keep an uploaded file (see [Files](#files))  |

The `422` is the one of Touch's `ValidationException`, with the errors of the body and the query together:

```json
{
    "type": "about:blank",
    "title": "Unprocessable Entity",
    "status": 422,
    "errors": {
        "email": ["Must be a valid email address."],
        "addresses.1.city": ["This field is required."],
        "page": ["Must be an integer."]
    }
}
```

The messages are short and never contain the value sent, which may be a password. A key of a map that the client
chooses (`array<string, X>`) does appear in the field name, such as `labels.color`.

## Types and conversion

- **JSON is strict:** it has types, so `"30"` for an `int` is an error.
- **A form, the query and the path only have text**, so it is converted: `"30"` to `30`, and `"1"`, `"true"`, `"0"` or
  `"false"` to a boolean. A checkbox with no `value` sends `on`, which is not a boolean: give it `value="1"`.
- **An empty field of a form or of the query counts as not sent**, as it is what an empty HTML input means: `?age=`
  leaves `?int $age = null` in `null`, `?search=` uses the default, and a required field left empty says "This field
  is required.". A group whose fields are all empty counts as not sent too: an optional `?Address $address = null` is
  `null`, and a required one says `address` is required. In JSON, `""` is a string like any other.
- **A float must be finite:** `1e400` is rejected.
- **Give arrays a docblock type**, such as `list<Address>` or `array<string, int>`. An `array` property without one is
  a `500` (`PermissiveTypeNotAllowed` in the log).
- **Extra keys are ignored:** the DTO only receives what it declares, so a `_token` or a `utm_source` does no harm.
- A DTO inside another one that has a single property also accepts the bare value: `"email": "ana@example.com"` for
  a class `EmailAddress` with one property. Extra keys in such a nested object are taken as that value, so give it
  two properties or more if clients send them. The body and the query themselves are never read this way.

## Production

Valinor reads the constructors and docblocks of the classes. Keep what it reads in a folder:

```php
$kernel->addProvider(new DataProvider(cacheDir: dirname(__DIR__) . '/var/cache/data'));
```

> **Empty the folder on each deploy.** The cache is not refreshed when a class changes. Leave `cacheDir` out while
> developing.

`DataProvider` is a `CachingProvider` of Touch, so a deploy step that [empties the caches of the
providers](https://github.com/ericktucto/touch#service-providers) empties this folder too. Give it as an absolute path,
as above: a relative one is not the same folder for the web server and for a command.

> **Security:** Valinor `require`s the files of the cache, so whoever writes there runs code in your application. Keep
> the folder outside the public directory and writable only by the application.

The folder is created when it does not exist. When it cannot be created or written, creating the application fails.
The provider also works with the compiled container of PHP-DI.

## Versioning

While the version is `0.x`, the API may change between minor versions. `1.0.0` comes once it has been used in a real
project.

## License

[MIT](LICENSE.md)
