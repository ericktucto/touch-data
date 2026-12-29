<?php

namespace Touch\Data\Tests;

use DI\ContainerBuilder;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;
use Touch\Application;
use Touch\Core\Kernel;
use Touch\Data\DataProvider;
use Touch\Data\Tests\Fixtures\ArrayLogger;
use Touch\Http\Request;

/** An application of Touch with the provider, and helpers to send it requests. */
abstract class TestCase extends BaseTestCase
{
    protected ArrayLogger $logger;

    /** @param (callable(ContainerBuilder): void)|null $configure */
    protected function app(?DataProvider $provider = null, ?callable $configure = null): Application
    {
        $this->logger = new ArrayLogger();
        $kernel = new Kernel(__DIR__ . '/Fixtures/config.prod.yml');
        $kernel->getBuilder()->addDefinitions([LoggerInterface::class => $this->logger]);
        $kernel->addProvider($provider ?? new DataProvider());
        if ($configure !== null) {
            $configure($kernel->getBuilder());
        }

        return Application::create($kernel);
    }

    /** @param array<array-key, mixed>|string $body an array is sent as JSON */
    protected function json(
        Application $app,
        string $path,
        array|string $body,
        string $method = 'POST',
    ): ResponseInterface {
        $raw = is_string($body) ? $body : (string) json_encode($body);

        return $app->handle(new Request($method, $path, ['Content-Type' => 'application/json'], $raw));
    }

    /** @param array<string, mixed> $fields */
    protected function form(Application $app, string $path, array $fields): ResponseInterface
    {
        $headers = ['Content-Type' => 'application/x-www-form-urlencoded'];

        return $app->handle((new Request('POST', $path, $headers))->withParsedBody($fields));
    }

    /**
     * A `multipart/form-data` form, as PHP gives it: the text in the parsed body and the files apart.
     *
     * @param array<string, mixed> $fields
     * @param array<string, mixed> $files
     */
    protected function upload(Application $app, string $path, array $fields, array $files): ResponseInterface
    {
        $request = new Request('POST', $path, ['Content-Type' => 'multipart/form-data; boundary=x']);
        parse_str($request->getUri()->getQuery(), $query);

        return $app->handle($request->withQueryParams($query)->withParsedBody($fields)->withUploadedFiles($files));
    }

    protected function get(Application $app, string $path): ResponseInterface
    {
        $request = new Request('GET', $path);
        parse_str($request->getUri()->getQuery(), $query);

        return $app->handle($request->withQueryParams($query));
    }

    protected function assertResponse(int $status, mixed $body, ResponseInterface $response): void
    {
        $this->assertSame($status, $response->getStatusCode(), (string) $response->getBody());
        $this->assertSame($body, json_decode((string) $response->getBody(), true));
    }

    /** @param array<string, list<string>> $errors */
    protected function assertErrors(array $errors, ResponseInterface $response): void
    {
        $this->assertSame(422, $response->getStatusCode(), (string) $response->getBody());
        $problem = json_decode((string) $response->getBody(), true);
        $this->assertEquals($errors, $problem['errors']);
    }
}
