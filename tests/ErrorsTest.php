<?php

namespace Touch\Data\Tests;

use PHPUnit\Framework\Attributes\DataProvider as Cases;
use PHPUnit\Framework\Attributes\Test;
use Touch\Application;
use Touch\Data\Body;
use Touch\Data\Query;
use Touch\Data\Tests\Fixtures\Booking;
use Touch\Data\Tests\Fixtures\BrokenDto;
use Touch\Data\Tests\Fixtures\Choices;
use Touch\Data\Tests\Fixtures\CreateUser;
use Touch\Data\Tests\Fixtures\DateRange;
use Touch\Data\Tests\Fixtures\Numbers;
use Touch\Data\Tests\Fixtures\OptionalTagList;
use Touch\Data\Tests\Fixtures\Pagination;
use Touch\Data\Tests\Fixtures\Tag;
use Touch\Data\Tests\Fixtures\TagList;
use Touch\Http\Request;

/** The answers to data that is not valid. */
class ErrorsTest extends TestCase
{
    private function users(): Application
    {
        $app = $this->app();
        $app->route()->post('/users', fn(#[Body] CreateUser $user, #[Query] Pagination $p): array => []);

        return $app;
    }

    /** @param class-string $class */
    private function accepting(string $class): Application
    {
        $app = $this->app();
        $route = match ($class) {
            Tag::class => fn(#[Body] Tag $data): array => [$data->name],
            TagList::class => fn(#[Body] TagList $data): array => $data->tags,
            OptionalTagList::class => fn(#[Body] OptionalTagList $data): array => $data->tags,
            DateRange::class => fn(#[Body] DateRange $data): array => [],
            Booking::class => fn(#[Body] Booking $data): array => [],
            BrokenDto::class => fn(#[Body] BrokenDto $data): array => [],
        };
        $app->route()->post('/', $route);

        return $app;
    }

    #[Test]
    public function the_errors_of_the_body_and_the_query_are_answered_together(): void
    {
        $app = $this->users();
        $body = [
            'email' => 'nope',
            'password' => 'short',
            'address' => [],
            'age' => 15,
            'role' => 'root',
            'tags' => ['ok', ''],
            'previous' => [['city' => 'Lima'], ['city' => '']],
            'active' => 1,
            'score' => 'x',
        ];
        $request = new Request(
            'POST',
            '/users',
            ['Content-Type' => 'application/json'],
            (string) json_encode($body),
        );

        $response = $app->handle($request->withQueryParams(['page' => 'x', 'size' => '0']));

        $this->assertSame('application/problem+json', $response->getHeaderLine('Content-Type'));
        $this->assertErrors([
            'email' => ['Must be a valid email address.'],
            'password' => ['Must have at least 8 characters.'],
            'address.city' => ['This field is required.'],
            'age' => ['Must be an integer of at least 18.'],
            'role' => ['Must be one of: user, admin.'],
            'tags.1' => ['Must be a non-empty string.'],
            'previous.1.city' => ['Must be a non-empty string.'],
            'active' => ['Must be true or false.'],
            'score' => ['Must be a number.'],
            'page' => ['Must be an integer.'],
            'size' => ['Must be an integer between 1 and 100.'],
        ], $response);
    }

    #[Test]
    public function an_empty_body_reports_every_required_field(): void
    {
        $this->assertErrors([
            'email' => ['This field is required.'],
            'password' => ['This field is required.'],
            'address' => ['This field is required.'],
        ], $this->json($this->users(), '/users', ''));
    }

    #[Test]
    public function wrong_structures_are_told_apart(): void
    {
        $response = $this->json($this->users(), '/users', [
            'email' => null,
            'password' => 12345678,
            'address' => 'Lima',
            'tags' => 'one',
            'previous' => ['a' => ['city' => 'Lima']],
        ]);

        $this->assertErrors([
            'email' => ['This field is required.'],
            'password' => ['Must be a string.'],
            'address' => ['Must be an object.'],
            'tags' => ['Must be a list.'],
            'previous' => ['Must be a list.'],
        ], $response);
    }

    #[Test]
    public function no_message_contains_the_value_sent(): void
    {
        $secret = 'hunter2-secret';

        $response = $this->json($this->users(), '/users', [
            'email' => $secret,
            'password' => ['x' => $secret],
            'address' => $secret,
            'age' => $secret,
            'role' => $secret,
            'tags' => $secret,
            'previous' => [$secret],
            'active' => $secret,
            'score' => $secret,
        ]);

        $this->assertSame(422, $response->getStatusCode());
        $this->assertStringNotContainsString($secret, (string) $response->getBody());
    }

    public static function strictJson(): array
    {
        return [
            'text for a number' => ['age', '30', 'Must be an integer of at least 18.'],
            'number for text' => ['password', 123456789, 'Must be a string.'],
            'text for a boolean' => ['active', 'true', 'Must be true or false.'],
        ];
    }

    #[Test]
    #[Cases('strictJson')]
    public function json_is_not_converted(string $field, mixed $value, string $message): void
    {
        $body = [$field => $value] + ['email' => 'ana@example.com', 'password' => 'correct-horse'];
        $body += ['address' => ['city' => 'Lima']];

        $this->assertErrors([$field => [$message]], $this->json($this->users(), '/users', $body));
    }

    #[Test]
    public function a_malformed_json_body_answers_400(): void
    {
        $this->assertSame(400, $this->json($this->users(), '/users', '{"email":')->getStatusCode());
    }

    #[Test]
    public function a_class_with_one_field_reports_it_by_its_name(): void
    {
        $required = ['name' => ['This field is required.']];

        $this->assertErrors($required, $this->json($this->accepting(Tag::class), '/', ['nme' => 'php']));
        $this->assertErrors($required, $this->json($this->accepting(Tag::class), '/', []));
    }

    #[Test]
    public function a_class_with_one_list_requires_it_unless_it_has_a_default(): void
    {
        $this->assertErrors(
            ['tags' => ['This field is required.']],
            $this->json($this->accepting(TagList::class), '/', []),
        );
        $this->assertErrors(
            ['tags' => ['This field is required.']],
            $this->json($this->accepting(TagList::class), '/', ['other' => 'x']),
        );
        $this->assertResponse(200, ['general'], $this->json($this->accepting(OptionalTagList::class), '/', []));
        $sent = $this->json($this->accepting(OptionalTagList::class), '/', ['tags' => ['a']]);
        $this->assertResponse(200, ['a'], $sent);
    }

    #[Test]
    public function invalid_data_of_the_whole_body_is_an_error_of_body(): void
    {
        $response = $this->json($this->accepting(DateRange::class), '/', ['from' => 2, 'to' => 1]);

        $this->assertErrors(['body' => ['The range ends before it starts {0}.']], $response);
    }

    #[Test]
    public function invalid_data_of_the_whole_query_is_an_error_of_query(): void
    {
        $app = $this->app();
        $app->route()->get('/', fn(#[Query] DateRange $range): array => []);

        $this->assertErrors(['query' => ['The range ends before it starts {0}.']], $this->get($app, '/?from=2'));
    }

    #[Test]
    public function invalid_data_of_a_nested_object_is_an_error_of_its_path(): void
    {
        $response = $this->json($this->accepting(Booking::class), '/', [
            'main' => ['from' => 2],
            'extras' => [['to' => 1], ['from' => 5]],
        ]);

        $this->assertErrors([
            'main' => ['The range ends before it starts {0}.'],
            'extras.1' => ['The range ends before it starts {0}.'],
        ], $response);
    }

    #[Test]
    public function any_other_exception_of_a_constructor_is_a_500(): void
    {
        $response = $this->json($this->accepting(BrokenDto::class), '/', ['name' => 'ana']);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertContains('A bug in the constructor', $this->logger->messages);
    }

    #[Test]
    public function a_key_chosen_by_the_client_is_not_a_field(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Choices $data): array => []);

        $response = $this->json($app, '/', [
            'roles' => ['hunter2-secret' => 'user', 'other.secret' => 'admin'],
            'byNumber' => ['hunter2-secret' => 'x'],
        ]);

        $this->assertErrors(
            ['roles' => ['Must be a list.'], 'byNumber' => ['Has a key that is not valid.']],
            $response,
        );
        $this->assertStringNotContainsString('secret', (string) $response->getBody());
    }

    #[Test]
    public function an_empty_structure_for_an_enum_is_an_error_of_the_field(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Choices $data): array => []);

        $response = $this->json($app, '/', '{"kind":{},"priority":[],"roles":[[]]}');

        $required = ['This field is required.'];
        $this->assertErrors(['kind' => $required, 'priority' => $required, 'roles.0' => $required], $response);
    }

    public static function infiniteNumbers(): array
    {
        return [
            'JSON' => ['POST', '/', '{"price":1e400,"tax":-1e400,"amount":1e400}'],
            'form' => ['FORM', '/', ['price' => '1e400', 'tax' => '-1e400', 'amount' => '1e400']],
            'query' => ['GET', '/?price=1e400&tax=-1e400&amount=1e400', null],
        ];
    }

    /** @param array<string, string>|string|null $body */
    #[Test]
    #[Cases('infiniteNumbers')]
    public function a_number_must_be_finite(string $kind, string $path, array|string|null $body): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Numbers $data): array => []);
        $app->route()->get('/', fn(#[Query] Numbers $data): array => []);

        $response = match ($kind) {
            'POST' => $this->json($app, $path, (string) $body),
            'FORM' => $this->form($app, $path, (array) $body),
            'GET' => $this->get($app, $path),
        };

        $finite = ['Must be a finite number.'];
        $this->assertErrors(['price' => $finite, 'tax' => $finite, 'amount' => $finite], $response);
    }

    #[Test]
    public function an_infinite_number_in_the_path_is_a_404(): void
    {
        $app = $this->app();
        $app->route()->get('/{price}', fn(float $price): array => [$price]);

        $this->assertSame(404, $this->get($app, '/1e400')->getStatusCode());
        $this->assertResponse(200, [1.0e+30], $this->get($app, '/1e30'));
    }
}
