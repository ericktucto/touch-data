<?php

namespace Touch\Data\Tests;

use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\UploadedFile;
use GuzzleHttp\Psr7\Utils;
use PHPUnit\Framework\Attributes\DataProvider as Cases;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\UploadedFileInterface;
use Touch\Application;
use Touch\Data\Body;
use Touch\Data\Query;
use Touch\Data\Tests\Fixtures\Albums;
use Touch\Data\Tests\Fixtures\Attachment;
use Touch\Data\Tests\Fixtures\BrokenMaxSize;
use Touch\Data\Tests\Fixtures\BrokenMediaType;
use Touch\Data\Tests\Fixtures\Gallery;
use Touch\Data\Tests\Fixtures\HugeByteSize;
use Touch\Data\Tests\Fixtures\HugeMaxSize;
use Touch\Data\Tests\Fixtures\Item;
use Touch\Data\Tests\Fixtures\NewAvatar;
use Touch\Data\Tests\Fixtures\OptionalFiles;
use Touch\Data\Tests\Fixtures\Pagination;
use Touch\Data\Tests\Fixtures\SizedFiles;
use Touch\Data\Tests\Fixtures\TypedFiles;

/** The files of a `multipart/form-data` form, which arrive with #[Body] next to its text. */
class FilesTest extends TestCase
{
    /** The signature and the header chunk of a PNG of 1x1: enough for finfo. */
    private const string PNG = "\x89PNG\r\n\x1a\n\0\0\0\x0dIHDR\0\0\0\x01\0\0\0\x01\x08\x02\0\0\0\x90wS\xde";

    private static function file(
        string $content = self::PNG,
        int $error = UPLOAD_ERR_OK,
        string $name = 'a.png',
    ): UploadedFile {
        return new UploadedFile(Utils::streamFor($content), strlen($content), $error, $name, 'image/png');
    }

    private static function sized(int $size): UploadedFile
    {
        return new UploadedFile(Utils::streamFor(''), $size, UPLOAD_ERR_OK);
    }

    private static function noFile(): UploadedFile
    {
        return self::file('', UPLOAD_ERR_NO_FILE, '');
    }

    /** @param class-string $class */
    private function route(string $class): Application
    {
        $app = $this->app();
        $handler = match ($class) {
            NewAvatar::class => fn(#[Body] NewAvatar $data): array => [$data->name, $data->photo->getClientFilename()],
            Attachment::class => fn(#[Body] Attachment $data): array => [$data->file->getClientFilename()],
            OptionalFiles::class => fn(#[Body] OptionalFiles $data): array => [
                $data->cover?->getClientFilename(),
                $data->icon?->getClientFilename(),
                $data->logo->getClientFilename(),
            ],
            Gallery::class => fn(#[Body] Gallery $data): array => [
                array_map(fn(UploadedFileInterface $photo): ?string => $photo->getClientFilename(), $data->photos),
                $data->profile?->nickname,
                $data->profile?->avatar->getClientFilename(),
            ],
            SizedFiles::class => fn(#[Body] SizedFiles $data): array => [],
            TypedFiles::class => fn(#[Body] TypedFiles $data): array => [],
        };
        $app->route()->post('/', $handler);

        return $app;
    }

    #[Test]
    public function a_file_reaches_the_route_with_the_text(): void
    {
        $file = self::file();
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] NewAvatar $data): array => [$data->name, $data->photo === $file]);

        $this->assertResponse(200, ['ana', true], $this->upload($app, '/', ['name' => 'ana'], ['photo' => $file]));
    }

    #[Test]
    public function a_form_with_only_a_file_works(): void
    {
        $response = $this->upload($this->route(Attachment::class), '/', [], ['file' => self::file()]);

        $this->assertResponse(200, ['a.png'], $response);
    }

    #[Test]
    public function a_missing_file_is_required(): void
    {
        $required = ['photo' => ['This field is required.']];
        $app = $this->route(NewAvatar::class);

        $this->assertErrors($required, $this->upload($app, '/', ['name' => 'ana'], []));
        $this->assertErrors($required, $this->upload($app, '/', ['name' => 'ana'], ['photo' => self::noFile()]));
        $this->assertErrors($required, $this->json($app, '/', ['name' => 'ana', 'photo' => null]));
        $this->assertErrors(
            ['file' => ['This field is required.']],
            $this->upload($this->route(Attachment::class), '/', [], ['file' => self::noFile()]),
        );
    }

    #[Test]
    public function an_empty_file_input_is_null_or_the_default_and_its_rules_do_not_run(): void
    {
        $app = $this->route(OptionalFiles::class);
        $expected = [null, null, 'logo.png'];
        $empty = ['cover' => self::noFile(), 'icon' => self::noFile(), 'logo' => self::noFile()];

        $this->assertResponse(200, $expected, $this->upload($app, '/', [], $empty));
        $this->assertResponse(200, $expected, $this->upload($app, '/', ['other' => 'ana'], []));
        $this->assertResponse(200, $expected, $this->json($app, '/', ['cover' => null, 'icon' => null]));
    }

    #[Test]
    public function the_rules_of_an_optional_file_run_when_it_is_sent(): void
    {
        $files = ['cover' => self::file('ana'), 'icon' => self::file('ana')];

        $response = $this->upload($this->route(OptionalFiles::class), '/', [], $files);

        $this->assertErrors(
            ['cover' => ['Must be a file of type: image/png.'], 'icon' => ['Must be at most 1 byte.']],
            $response,
        );
    }

    #[Test]
    public function a_list_takes_the_files_of_the_form_without_the_empty_ones(): void
    {
        $photos = [self::file(name: 'one.png'), self::noFile(), self::file(name: 'two.png')];

        $response = $this->upload($this->route(Gallery::class), '/', [], ['photos' => $photos]);

        $this->assertResponse(200, [['one.png', 'two.png'], null, null], $response);
    }

    #[Test]
    public function a_file_inside_an_object_is_joined_with_its_text(): void
    {
        $app = $this->route(Gallery::class);

        $response = $this->upload($app, '/', ['profile' => ['nickname' => 'ana']], [
            'profile' => ['avatar' => self::file()],
        ]);

        $this->assertResponse(200, [[], 'ana', 'a.png'], $response);
        $this->assertResponse(
            200,
            [[], null, null],
            $this->upload($app, '/', ['profile' => ['nickname' => '']], ['profile' => ['avatar' => self::noFile()]]),
        );
    }

    #[Test]
    public function a_file_wins_over_a_text_with_the_same_name(): void
    {
        $response = $this->upload($this->route(Attachment::class), '/', ['file' => 'ana'], ['file' => self::file()]);

        $this->assertResponse(200, ['a.png'], $response);
    }

    #[Test]
    public function a_value_that_is_not_a_file_is_an_error(): void
    {
        $app = $this->route(NewAvatar::class);
        $error = ['photo' => ['Must be a file.']];

        $this->assertErrors($error, $this->form($app, '/', ['name' => 'ana', 'photo' => 'a.png']));
        $this->assertErrors($error, $this->json($app, '/', ['name' => 'ana', 'photo' => 'x']));
        $this->assertErrors($error, $this->json($app, '/', ['name' => 'ana', 'photo' => ['size' => 1]]));
        $this->assertErrors(
            ['cover' => ['Must be a file.']],
            $this->json($this->route(OptionalFiles::class), '/', ['cover' => 'x']),
        );
        $this->assertErrors(
            ['photos.0' => ['Must be a file.'], 'photos.1' => ['This field is required.']],
            $this->json($this->route(Gallery::class), '/', ['photos' => ['x', null]]),
        );
    }

    #[Test]
    public function a_file_where_a_text_goes_is_an_error(): void
    {
        $files = ['name' => self::file(), 'photo' => self::file()];

        $response = $this->upload($this->route(NewAvatar::class), '/', [], $files);

        $this->assertErrors(['name' => ['Must be a string.']], $response);
    }

    public static function clientErrors(): array
    {
        return [
            'larger than php.ini' => [UPLOAD_ERR_INI_SIZE, 'The file is too large.'],
            'larger than the form' => [UPLOAD_ERR_FORM_SIZE, 'The file is too large.'],
            'cut off' => [UPLOAD_ERR_PARTIAL, 'The file was not uploaded completely.'],
        ];
    }

    #[Test]
    #[Cases('clientErrors')]
    public function a_file_not_uploaded_well_is_an_error(int $error, string $message): void
    {
        $file = self::file(error: $error);

        $response = $this->upload($this->route(NewAvatar::class), '/', ['name' => 'ana'], ['photo' => $file]);
        $inList = $this->upload($this->route(Gallery::class), '/', [], ['photos' => [self::file(), $file]]);

        $this->assertErrors(['photo' => [$message]], $response);
        $this->assertErrors(['photos.1' => [$message]], $inList);
    }

    public static function serverErrors(): array
    {
        return [
            'no temporary folder' => [UPLOAD_ERR_NO_TMP_DIR, 'UPLOAD_ERR_NO_TMP_DIR'],
            'not written' => [UPLOAD_ERR_CANT_WRITE, 'UPLOAD_ERR_CANT_WRITE'],
            'stopped by an extension' => [UPLOAD_ERR_EXTENSION, 'UPLOAD_ERR_EXTENSION'],
        ];
    }

    #[Test]
    #[Cases('serverErrors')]
    public function a_failure_of_the_server_is_a_logged_500(int $error, string $reason): void
    {
        $file = self::file(error: $error);

        $response = $this->upload($this->route(NewAvatar::class), '/', ['name' => 'ana'], ['photo' => $file]);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString($reason, implode("\n", $this->logger->messages));
    }

    #[Test]
    public function the_errors_of_files_and_text_come_together(): void
    {
        $app = $this->route(NewAvatar::class);

        $response = $this->upload($app, '/', ['name' => ''], ['photo' => self::file('ana')]);

        $this->assertErrors([
            'name' => ['This field is required.'],
            'photo' => ['Must be a file of type: image/png, image/jpeg.'],
        ], $response);
    }

    public static function sizes(): array
    {
        return [
            '1' => ['byte', 1, '1 byte'],
            '10' => ['bytes', 10, '10 bytes'],
            '1K' => ['kilo', 1024, '1 KB'],
            '3k' => ['lowerKilo', 3 * 1024, '3 KB'],
            '2M' => ['mega', 2 * 1024 ** 2, '2 MB'],
            '1m' => ['lowerMega', 1024 ** 2, '1 MB'],
            '1G' => ['giga', 1024 ** 3, '1 GB'],
            '2g' => ['lowerGiga', 2 * 1024 ** 3, '2 GB'],
        ];
    }

    #[Test]
    #[Cases('sizes')]
    public function a_file_can_weigh_up_to_the_max_size(string $field, int $limit, string $readable): void
    {
        $app = $this->route(SizedFiles::class);

        $this->assertResponse(200, [], $this->upload($app, '/', [], [$field => self::sized($limit - 1)]));
        $this->assertResponse(200, [], $this->upload($app, '/', [], [$field => self::sized($limit)]));
        $this->assertErrors(
            [$field => ["Must be at most {$readable}."]],
            $this->upload($app, '/', [], [$field => self::sized($limit + 1)]),
        );
    }

    #[Test]
    public function the_size_of_the_stream_is_used_when_the_file_has_none(): void
    {
        $app = $this->route(SizedFiles::class);
        $known = new UploadedFile(Utils::streamFor('12345678901'), null, UPLOAD_ERR_OK);
        $unknown = new UploadedFile(new PumpStream(fn(): bool => false), null, UPLOAD_ERR_OK);

        $this->assertErrors(
            ['bytes' => ['Must be at most 10 bytes.']],
            $this->upload($app, '/', [], ['bytes' => $known]),
        );
        $this->assertErrors(
            ['bytes' => ['Must be at most 10 bytes.']],
            $this->upload($app, '/', [], ['bytes' => $unknown]),
        );
    }

    #[Test]
    public function the_media_type_is_told_by_the_content(): void
    {
        $app = $this->route(TypedFiles::class);

        $this->assertResponse(200, [], $this->upload($app, '/', [], ['image' => self::file()]));
        // The name and the type of the client say it is a PNG.
        $this->assertErrors(
            ['image' => ['Must be a file of type: image/png.']],
            $this->upload($app, '/', [], ['image' => self::file('just text')]),
        );
        $this->assertResponse(200, [], $this->upload($app, '/', [], ['either' => self::file('just text')]));
        $this->assertResponse(200, [], $this->upload($app, '/', [], ['either' => self::file()]));
        $this->assertErrors(
            ['either' => ['Must be a file of type: image/png, text/plain.']],
            $this->upload($app, '/', [], ['either' => self::file('%PDF-1.4')]),
        );
    }

    #[Test]
    public function the_route_gets_the_whole_file_after_its_type_is_checked(): void
    {
        $content = self::PNG . str_repeat('a', 2 * 1024 * 1024 - strlen(self::PNG));
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] NewAvatar $data): array => [
            $data->photo->getStream()->tell(),
            strlen($data->photo->getStream()->getContents()),
        ]);

        $response = $this->upload($app, '/', ['name' => 'ana'], ['photo' => self::file($content)]);

        $this->assertResponse(200, [0, 2 * 1024 * 1024], $response);
    }

    #[Test]
    public function a_stream_that_cannot_go_back_is_not_read_to_tell_the_type(): void
    {
        $file = new UploadedFile(new PumpStream(fn(): bool => false), 1, UPLOAD_ERR_OK);

        $response = $this->upload($this->route(TypedFiles::class), '/', [], ['image' => $file]);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('#[MediaType] needs to go back', implode("\n", $this->logger->messages));
    }

    #[Test]
    public function the_files_of_a_list_stay_in_their_place(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Albums $data): array => array_map(
            fn(Item $item): array => [$item->title, $item->file?->getClientFilename()],
            $data->items,
        ));

        // The first item only has a file and the second one only text.
        $response = $this->upload($app, '/', ['items' => [1 => ['title' => 'two']]], [
            'items' => [0 => ['file' => self::file(name: 'one.png')]],
        ]);

        $this->assertResponse(200, [[null, 'one.png'], ['two', null]], $response);
    }

    public static function brokenRules(): array
    {
        return [
            'size' => [BrokenMaxSize::class, '#[MaxSize] is not valid'],
            'size too large' => [HugeMaxSize::class, '#[MaxSize] is too large: 99999999999999999999G'],
            'bytes too large' => [HugeByteSize::class, '#[MaxSize] is too large: 99999999999999999999'],
            'no types' => [BrokenMediaType::class, '#[MediaType] needs at least one type'],
        ];
    }

    #[Test]
    #[Cases('brokenRules')]
    public function a_rule_written_wrong_is_a_logged_500(string $class, string $reason): void
    {
        $app = $this->app();
        $handler = match ($class) {
            BrokenMaxSize::class => fn(#[Body] BrokenMaxSize $data): array => [],
            HugeMaxSize::class => fn(#[Body] HugeMaxSize $data): array => [],
            HugeByteSize::class => fn(#[Body] HugeByteSize $data): array => [],
            BrokenMediaType::class => fn(#[Body] BrokenMediaType $data): array => [],
        };
        $app->route()->post('/', $handler);

        $response = $this->upload($app, '/', [], ['file' => self::file()]);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString($reason, implode("\n", $this->logger->messages));
    }

    #[Test]
    public function the_query_does_not_take_the_files(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Query] Pagination $pagination): array => [$pagination->page]);

        $response = $this->upload($app, '/?page=2', [], ['page' => self::file()]);

        $this->assertResponse(200, [2], $response);
    }
}
