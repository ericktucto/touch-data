<?php

namespace Touch\Data\Tests;

use PHPUnit\Framework\Attributes\DataProvider as Cases;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Touch\Data\Body;
use Touch\Data\Query;
use Touch\Data\Tests\Fixtures\Delivery;
use Touch\Data\Tests\Fixtures\Profile;

/** An empty HTML input is sent as `""`: in a form and in the query it counts as not sent. */
class EmptyFieldsTest extends TestCase
{
    public static function sources(): array
    {
        return ['form' => ['form'], 'query' => ['query']];
    }

    /** @param array<string, mixed> $fields */
    private function send(string $source, array $fields): ResponseInterface
    {
        $app = $this->app();
        $show = fn(Profile $p): array => [$p->name, $p->age, $p->country, $p->address?->city, $p->tags];
        $app->route()->post('/', fn(#[Body] Profile $profile): array => $show($profile));
        $app->route()->get('/', fn(#[Query] Profile $profile): array => $show($profile));

        return $source === 'form'
            ? $this->form($app, '/', $fields)
            : $this->get($app, '/?' . http_build_query($fields));
    }

    #[Test]
    #[Cases('sources')]
    public function an_empty_field_is_null_or_the_default(string $source): void
    {
        $response = $this->send($source, ['name' => 'ana', 'age' => '', 'country' => '', 'tags' => ['', 'php', '']]);

        $this->assertResponse(200, ['ana', null, 'PE', null, ['php']], $response);
    }

    #[Test]
    #[Cases('sources')]
    public function an_empty_required_field_is_required(string $source): void
    {
        $response = $this->send($source, ['name' => '', 'address' => ['city' => '', 'zip' => '15001']]);

        $required = ['This field is required.'];
        $this->assertErrors(['name' => $required, 'address.city' => $required], $response);
    }

    #[Test]
    #[Cases('sources')]
    public function a_group_left_empty_is_not_sent(string $source): void
    {
        $response = $this->send($source, [
            'name' => 'ana',
            'address' => ['city' => '', 'zip' => ''],
            'tags' => ['', ''],
        ]);

        $this->assertResponse(200, ['ana', null, 'PE', null, []], $response);
    }

    #[Test]
    #[Cases('sources')]
    public function a_required_group_left_empty_is_required(string $source): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Delivery $delivery): array => []);
        $app->route()->get('/', fn(#[Query] Delivery $delivery): array => []);
        $fields = ['name' => 'ana', 'address' => ['city' => '', 'zip' => '']];

        $response = $source === 'form'
            ? $this->form($app, '/', $fields)
            : $this->get($app, '/?' . http_build_query($fields));

        $this->assertErrors(['address' => ['This field is required.']], $response);
    }

    #[Test]
    public function an_empty_string_of_json_stays_a_string(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] Profile $p): array => [$p->name, $p->country]);

        $this->assertResponse(200, ['', ''], $this->json($app, '/', ['name' => '', 'country' => '']));
        $this->assertErrors(['age' => ['Must be an integer.']], $this->json($app, '/', ['name' => 'ana', 'age' => '']));
    }
}
