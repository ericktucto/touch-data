<?php

namespace Touch\Data\Tests;

use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\Attributes\DataProvider as Cases;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ServerRequestInterface;
use Touch\Application;
use Touch\Data\Body;
use Touch\Data\Query;
use Touch\Data\Tests\Fixtures\CreateUser;
use Touch\Data\Tests\Fixtures\GreetingHandler;
use Touch\Data\Tests\Fixtures\InvokableGreeting;
use Touch\Data\Tests\Fixtures\Pagination;
use Touch\Data\Tests\Fixtures\Priority;
use Touch\Data\Tests\Fixtures\Role;
use Touch\Data\Tests\Fixtures\UserController;
use Touch\Data\Tests\Fixtures\UserFilters;
use Touch\Http\ArgumentResolver;
use Touch\Http\Request;

/** What each parameter of a route receives. */
class RoutesTest extends TestCase
{
    private const array USER = [
        'email' => 'ana@example.com',
        'password' => 'correct-horse',
        'address' => ['city' => 'Lima'],
    ];

    private function users(): Application
    {
        $app = $this->app();
        $app->route()->post('/users', fn(#[Body] CreateUser $user): array => [
            'email' => $user->email,
            'city' => $user->address->city,
            'previous' => array_column($user->previous, 'city'),
            'age' => $user->age,
            'role' => $user->role,
            'tags' => $user->tags,
            'active' => $user->active,
            'score' => $user->score,
        ]);

        return $app;
    }

    #[Test]
    public function a_body_parameter_receives_the_json_body_with_nested_objects_and_lists(): void
    {
        $response = $this->json($this->users(), '/users', self::USER + [
            'age' => 30,
            'role' => 'admin',
            'tags' => ['a', 'b'],
            'previous' => [['city' => 'Cusco'], ['city' => 'Piura']],
            'active' => false,
            'score' => 2,
        ]);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertEquals([
            'email' => 'ana@example.com',
            'city' => 'Lima',
            'previous' => ['Cusco', 'Piura'],
            'age' => 30,
            'role' => 'admin',
            'tags' => ['a', 'b'],
            'active' => false,
            'score' => 2.0,
        ], json_decode((string) $response->getBody(), true));
    }

    #[Test]
    public function the_text_of_a_form_is_converted(): void
    {
        $response = $this->form($this->users(), '/users', self::USER + [
            '_token' => 'abc',
            'age' => '30',
            'role' => 'admin',
            'active' => '0',
            'score' => '2.5',
        ]);

        $this->assertResponse(200, [
            'email' => 'ana@example.com',
            'city' => 'Lima',
            'previous' => [],
            'age' => 30,
            'role' => 'admin',
            'tags' => [],
            'active' => false,
            'score' => 2.5,
        ], $response);
    }

    #[Test]
    public function a_query_parameter_receives_the_converted_query(): void
    {
        $app = $this->app();
        $app->route()->get('/users', fn(#[Query] Pagination $p): array => [$p->page, $p->size, $p->reverse]);

        $this->assertResponse(200, [2, 5, true], $this->get($app, '/users?page=2&size=5&reverse=true'));
        $this->assertResponse(200, [1, 10, false], $this->get($app, '/users'));
        $this->assertResponse(200, [1, 10, false], $this->get($app, '/users?utm_source=mail'));
    }

    #[Test]
    public function a_class_with_one_field_does_not_take_the_whole_query_as_that_field(): void
    {
        $app = $this->app();
        $app->route()->get('/users', fn(#[Query] UserFilters $filters): array => [$filters->search]);

        $this->assertResponse(200, ['ana'], $this->get($app, '/users?search=ana&page=2'));
        $this->assertResponse(200, [null], $this->get($app, '/users?page=2'));
        $this->assertResponse(200, [null], $this->get($app, '/users'));
    }

    #[Test]
    public function path_parameters_get_the_type_of_the_parameter(): void
    {
        $app = $this->app();
        $app->route()->get(
            '/{id}/{price}/{name}/{active}/{role}/{priority}/{raw}',
            fn(int $id, float $price, string $name, bool $active, Role $role, Priority $priority, $raw): array
                => [$id, $price, $name, $active, $role, $priority, $raw],
        );

        $response = $this->get($app, '/42/1.5/007/1/admin/2/x');

        $this->assertResponse(200, [42, 1.5, '007', true, 'admin', 2, 'x'], $response);
    }

    public static function wrongPaths(): array
    {
        return [
            'int' => ['/int/abc'],
            'float' => ['/float/abc'],
            'bool' => ['/bool/yes'],
            'string enum' => ['/role/guest'],
            'int enum' => ['/priority/9'],
        ];
    }

    #[Test]
    #[Cases('wrongPaths')]
    public function a_path_value_of_the_wrong_type_is_a_url_that_does_not_exist(string $path): void
    {
        $app = $this->app();
        $app->route()->get('/int/{v}', fn(int $v): array => []);
        $app->route()->get('/float/{v}', fn(float $v): array => []);
        $app->route()->get('/bool/{v}', fn(bool $v): array => []);
        $app->route()->get('/role/{v}', fn(Role $v): array => []);
        $app->route()->get('/priority/{v}', fn(Priority $v): array => []);

        $this->assertSame(404, $this->get($app, $path)->getStatusCode());
    }

    #[Test]
    public function path_body_request_and_defaults_can_be_mixed_in_a_route(): void
    {
        $app = $this->app();
        $app->route()->put(
            '/users/{id}',
            fn(
                string $prefix = 'user',
                ?int $id = null,
                #[Body]
                ?UserFilters $data = null,
                ?ServerRequestInterface $psr = null,
                ?Request $request = null,
            ): array => [$prefix, $id, $data?->search, $psr === $request, $request?->getMethod()],
        );

        $response = $this->json($app, '/users/7', ['search' => 'ana'], 'PUT');

        $this->assertResponse(200, ['user', 7, 'ana', true, 'PUT'], $response);
    }

    #[Test]
    public function a_controller_gets_its_path_parameter_and_the_request(): void
    {
        $app = $this->app();
        $app->route()->get('/users/{id}', [UserController::class, 'show']);

        $this->assertResponse(200, ['id' => 42, 'page' => '2'], $this->get($app, '/users/42?page=2'));
    }

    #[Test]
    public function a_route_of_the_usual_signature_works_as_always(): void
    {
        $app = $this->app();
        $app->route()->get('/users/{id}', fn(Request $request, array $args): array => $args);
        $resolver = $app->getContainer()->get(ArgumentResolver::class);

        $this->assertResponse(200, ['id' => '7'], $this->get($app, '/users/7'));
        $this->assertNull($resolver->resolve(
            fn(Request $request, array $args): array => $args,
            new Request('GET', '/users/7'),
            ['id' => '7'],
        ));
    }

    public static function unfillable(): array
    {
        return [
            'unknown parameter' => [
                fn(#[Query] UserFilters $filters, string $other): array => [],
                'Cannot fill the parameter $other',
            ],
            'body that is not a class' => [fn(#[Body] array $data): array => [], 'its type must be a class'],
            'path parameter of another type' => [fn(array $id): array => [], 'or a backed enum'],
        ];
    }

    #[Test]
    #[Cases('unfillable')]
    public function a_parameter_that_cannot_be_filled_is_a_logged_500(callable $route, string $message): void
    {
        $app = $this->app();
        $app->route()->post('/users/{id}', $route);

        $response = $this->json($app, '/users/1', []);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString($message, implode("\n", $this->logger->messages));
    }

    #[Test]
    public function body_needs_a_request_of_touch(): void
    {
        $app = $this->users();

        $response = $app->handle(new ServerRequest('POST', '/users', [], '{}'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertContains('#[Body] needs the request to be a Touch\\Http\\Request', $this->logger->messages);
    }

    #[Test]
    public function extra_keys_are_ignored_in_nested_objects_too(): void
    {
        $response = $this->json($this->users(), '/users', [
            'address' => ['city' => 'Lima', 'country' => 'PE'],
            'previous' => [['city' => 'Cusco', 'floor' => 2]],
        ] + self::USER);

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
    }

    #[Test]
    public function the_automatic_options_answer_does_not_read_the_body(): void
    {
        $response = $this->json($this->users(), '/users', '{"email":', 'OPTIONS');

        $this->assertSame(200, $response->getStatusCode(), (string) $response->getBody());
        $this->assertStringContainsString('POST', $response->getHeaderLine('Allow'));
    }

    #[Test]
    public function head_runs_a_route_with_a_body(): void
    {
        $app = $this->app();
        $app->route()->get('/search', fn(#[Body] UserFilters $filters): array => []);

        $this->assertSame(200, $app->handle(new Request('HEAD', '/search'))->getStatusCode());
    }

    #[Test]
    public function handlers_and_invokable_classes_work_with_the_provider(): void
    {
        $app = $this->app();
        $app->route()->get('/handler', new GreetingHandler());
        $app->route()->get('/invokable/{id}', InvokableGreeting::class);

        $this->assertResponse(200, ['hello' => 'GET'], $this->get($app, '/handler'));
        $this->assertResponse(200, ['hello' => 7], $this->get($app, '/invokable/7'));
    }

    #[Test]
    public function a_method_of_a_controller_can_ask_for_the_body(): void
    {
        $app = $this->app();
        $app->route()->post('/tags', [UserController::class, 'store']);

        $this->assertResponse(200, ['name' => 'php'], $this->json($app, '/tags', ['name' => 'php']));
    }
}
