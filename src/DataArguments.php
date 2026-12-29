<?php

namespace Touch\Data;

use BackedEnum;
use Closure;
use CuyZ\Valinor\Mapper\MappingError;
use League\Route\Http\Exception\NotFoundException;
use LogicException;
use Psr\Http\Message\ServerRequestInterface;
use ReflectionFunction;
use ReflectionNamedType;
use ReflectionParameter;
use Touch\Http\ArgumentResolver;
use Touch\Http\Request;
use Touch\Http\ValidationException;

/**
 * Fills the parameters of the routes that ask for data: with #[Body], #[Query] or the name of a path parameter. The
 * others are left to Touch.
 *
 * @internal
 */
final class DataArguments implements ArgumentResolver
{
    private readonly DataMapper $mapper;

    public function __construct(?string $cacheDir = null)
    {
        $this->mapper = new DataMapper($cacheDir);
    }

    #[\Override]
    public function resolve(callable $handler, ServerRequestInterface $request, array $args): ?array
    {
        $parameters = (new ReflectionFunction(Closure::fromCallable($handler)))->getParameters();
        if (!$this->asksForData($parameters, $args)) {
            return null;
        }

        $arguments = [];
        $errors = [];
        foreach ($parameters as $parameter) {
            $source = $this->sourceOf($parameter, $args);
            // Left out of the named arguments, a parameter gets its default value.
            if ($source === null && $this->keepsDefault($parameter, $request)) {
                continue;
            }

            // The errors of the body and of the query are answered together.
            try {
                $arguments[$parameter->getName()] = $this->fill($parameter, $source, $request, $args);
            } catch (MappingError $error) {
                foreach (FieldErrors::of($error, (string) $source) as $field => $messages) {
                    $errors[$field] = [...$errors[$field] ?? [], ...$messages];
                }
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $arguments;
    }

    /**
     * @param list<ReflectionParameter> $parameters
     * @param array<string, string> $args
     */
    private function asksForData(array $parameters, array $args): bool
    {
        foreach ($parameters as $parameter) {
            if ($this->sourceOf($parameter, $args) !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * The data a parameter asks for, or null when it asks for none.
     *
     * @param array<string, string> $args
     * @return 'body'|'query'|'path'|null
     */
    private function sourceOf(ReflectionParameter $parameter, array $args): ?string
    {
        return match (true) {
            $parameter->getAttributes(Body::class) !== [] => 'body',
            $parameter->getAttributes(Query::class) !== [] => 'query',
            array_key_exists($parameter->getName(), $args) => 'path',
            default => null,
        };
    }

    private function keepsDefault(ReflectionParameter $parameter, ServerRequestInterface $request): bool
    {
        return ($parameter->isDefaultValueAvailable() || $parameter->isVariadic())
            && !$this->takesRequest($parameter, $request);
    }

    /**
     * @param 'body'|'query'|'path'|null $source
     * @param array<string, string> $args
     * @throws MappingError when the body or the query is not valid
     */
    private function fill(
        ReflectionParameter $parameter,
        ?string $source,
        ServerRequestInterface $request,
        array $args,
    ): mixed {
        return match ($source) {
            'body' => $this->fromBody($parameter, $request),
            'query' => $this->mapper->fromText($this->classOf($parameter), $request->getQueryParams()),
            'path' => $this->fromPath($parameter, $args[$parameter->getName()]),
            null => $this->takesRequest($parameter, $request) ? $request : throw $this->cannotFill($parameter),
        };
    }

    /** A form only has text and files, so its text is converted; JSON has types, so they must be right. */
    private function fromBody(ReflectionParameter $parameter, ServerRequestInterface $request): object
    {
        if (!$request instanceof Request) {
            throw new LogicException('#[Body] needs the request to be a ' . Request::class);
        }
        $class = $this->classOf($parameter);
        $text = $request->getParsedBody();
        // PHP gives the files of a form apart from its text.
        $form = $this->withFiles(is_array($text) ? $text : [], $request->getUploadedFiles());

        return $form !== []
            ? $this->mapper->fromText($class, $form)
            : $this->mapper->fromJson($class, $request->body());
    }

    /** Puts each file in its place among the text of the form. A file wins over a text with the same name. */
    private function withFiles(array $text, array $files): array
    {
        foreach ($files as $name => $file) {
            $text[$name] = is_array($file)
                ? $this->withFiles(is_array($text[$name] ?? null) ? $text[$name] : [], $file)
                : $file;
        }

        // A list must stay a list: `items[0]` may only have a file, and would be added after an `items[1]` with text.
        if (array_filter(array_keys($text), is_string(...)) === []) {
            ksort($text);
        }

        return $text;
    }

    /** @return class-string */
    private function classOf(ReflectionParameter $parameter): string
    {
        $type = $parameter->getType();
        if ($type instanceof ReflectionNamedType && class_exists($type->getName())) {
            return $type->getName();
        }

        throw new LogicException(
            "The parameter \${$parameter->getName()} of the route has #[Body] or #[Query], so its type must be a class",
        );
    }

    /** A value that is not of the type of the parameter is a URL that does not exist. */
    private function fromPath(ReflectionParameter $parameter, string $value): mixed
    {
        $type = $parameter->getType();
        if ($type === null) {
            return $value;
        }

        $name = $type instanceof ReflectionNamedType ? $type->getName() : '';
        if ($name === 'mixed') {
            return $value;
        }
        if (!in_array($name, ['int', 'float', 'string', 'bool'], true) && !is_subclass_of($name, BackedEnum::class)) {
            throw new LogicException(
                "The parameter \${$parameter->getName()} of the route is a path parameter, so its type must be"
                . ' int, float, string, bool or a backed enum',
            );
        }

        try {
            return $this->mapper->pathValue($name, $value);
        } catch (MappingError) {
            throw new NotFoundException();
        }
    }

    private function takesRequest(ReflectionParameter $parameter, ServerRequestInterface $request): bool
    {
        $type = $parameter->getType();

        if (!$type instanceof ReflectionNamedType) {
            return false;
        }
        $class = $type->getName();

        return $request instanceof $class;
    }

    private function cannotFill(ReflectionParameter $parameter): LogicException
    {
        return new LogicException(
            "Cannot fill the parameter \${$parameter->getName()} of the route. Ask for it with #[Body] or #[Query], "
            . 'name it as a parameter of the path, type it as the request or give it a default value',
        );
    }
}
