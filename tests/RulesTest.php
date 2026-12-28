<?php

namespace Touch\Data\Tests;

use PHPUnit\Framework\Attributes\DataProvider as Cases;
use PHPUnit\Framework\Attributes\Test;
use Touch\Application;
use Touch\Data\Body;
use Touch\Data\Tests\Fixtures\BrokenPattern;
use Touch\Data\Tests\Fixtures\EmailShapes;
use Touch\Data\Tests\Fixtures\LengthShapes;
use Touch\Data\Tests\Fixtures\ListWithRule;
use Touch\Data\Tests\Fixtures\PatternShapes;
use Touch\Data\Tests\Fixtures\PublicProperties;

/**
 * Valinor skips, without a word, a rule whose types do not match the ones of the property, so each rule is tested with
 * each kind of string property.
 */
class RulesTest extends TestCase
{
    private function shapes(): Application
    {
        $app = $this->app();
        $app->route()->post('/email', fn(#[Body] EmailShapes $data): array => (array) $data);
        $app->route()->post('/length', fn(#[Body] LengthShapes $data): array => (array) $data);
        $app->route()->post('/pattern', fn(#[Body] PatternShapes $data): array => (array) $data);

        return $app;
    }

    public static function rules(): array
    {
        return [
            'email' => ['/email', 'ana@example.com', 'ana', 'Must be a valid email address.'],
            'length, too short' => ['/length', 'ñañá', 'ñ', 'Must have at least 2 characters.'],
            'length, too long' => ['/length', 'ñañá', 'ñañáñ', 'Must have at most 4 characters.'],
            'pattern' => ['/pattern', 'ana', 'Ana1', 'Does not have the expected format.'],
        ];
    }

    #[Test]
    #[Cases('rules')]
    public function a_rule_checks_every_kind_of_string_property(
        string $path,
        string $valid,
        string $invalid,
        string $message,
    ): void {
        $fields = ['plain', 'nullable', 'nonEmpty', 'withDefault'];

        $ok = $this->json($this->shapes(), $path, array_fill_keys($fields, $valid));
        $this->assertResponse(200, array_fill_keys($fields, $valid), $ok);

        $wrong = $this->json($this->shapes(), $path, array_fill_keys($fields, $invalid));
        $this->assertErrors(array_fill_keys($fields, [$message]), $wrong);
    }

    public static function defaults(): array
    {
        return [
            'email' => ['/email', 'ana@example.com', 'ana@example.com'],
            'length' => ['/length', 'ñañá', 'ana'],
            'pattern' => ['/pattern', 'abc', 'ana'],
        ];
    }

    #[Test]
    #[Cases('defaults')]
    public function a_null_passes_and_a_default_is_used(string $path, string $valid, string $default): void
    {
        $response = $this->json($this->shapes(), $path, ['plain' => $valid, 'nullable' => null, 'nonEmpty' => $valid]);

        $this->assertResponse(
            200,
            ['plain' => $valid, 'nullable' => null, 'nonEmpty' => $valid, 'withDefault' => $default],
            $response,
        );
    }

    #[Test]
    public function a_pattern_that_is_not_a_regular_expression_is_a_logged_500(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] BrokenPattern $data): array => []);

        $response = $this->json($app, '/', ['code' => 'ana']);

        $this->assertSame(500, $response->getStatusCode());
        $this->assertStringContainsString('#[Pattern] is not valid', implode("\n", $this->logger->messages));
    }

    #[Test]
    public function the_rules_of_properties_without_constructor_are_applied(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] PublicProperties $data): array => [$data->email, $data->code]);

        $this->assertErrors(
            ['email' => ['Must be a valid email address.'], 'code' => ['Must have at most 3 characters.']],
            $this->json($app, '/', ['email' => 'ana', 'code' => 'abcd']),
        );
        $this->assertResponse(200, ['ana@example.com', null], $this->json($app, '/', ['email' => 'ana@example.com']));
    }

    #[Test]
    public function a_rule_on_a_list_is_skipped_by_valinor(): void
    {
        $app = $this->app();
        $app->route()->post('/', fn(#[Body] ListWithRule $data): array => $data->emails);

        $this->assertResponse(200, ['not an email'], $this->json($app, '/', ['emails' => ['not an email']]));
    }
}
