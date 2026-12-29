<?php

namespace Touch\Data;

use CuyZ\Valinor\Cache\FileSystemCache;
use CuyZ\Valinor\Mapper\MappingError;
use CuyZ\Valinor\Mapper\TreeMapper;
use CuyZ\Valinor\MapperBuilder;
use Psr\Http\Message\UploadedFileInterface;
use ReflectionClass;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;

/**
 * Valinor, set up twice: strict for JSON, and converting text for forms, the query and the path.
 *
 * @internal
 */
final class DataMapper
{
    private readonly TreeMapper $strict;
    private readonly TreeMapper $casting;

    public function __construct(?string $cacheDir)
    {
        // Keys that the DTO does not declare are ignored: a form sends fields such as `_token`.
        // It is pure, but Psalm cannot tell through the $next that Valinor gives it.
        /** @psalm-suppress InvalidArgument */
        $builder = (new MapperBuilder())
            ->allowSuperfluousKeys()
            ->registerConverter(FiniteFloat::check(...))
            ->registerConverter(FileUpload::check(...))
            // Before check(), which does not take null: see orNull().
            ->registerConverter(FileUpload::orNull(...), 1);
        if ($cacheDir !== null) {
            $builder = $builder->withCache(new FileSystemCache($cacheDir));
        }

        $this->strict = $builder->mapper();
        // Not to string: a number cast to string would skip the rules of a string property.
        $this->casting = $builder
            ->allowCastingToBoolean()
            ->allowCastingToInteger()
            ->allowCastingToFloat()
            ->mapper();
    }

    /**
     * @param class-string $class
     * @throws MappingError
     */
    public function fromJson(string $class, array $data): object
    {
        return $this->object($this->strict, $class, $data);
    }

    /**
     * For data that only has text: a form or the query.
     *
     * @param class-string $class
     * @throws MappingError
     */
    public function fromText(string $class, array $data): object
    {
        return $this->object($this->casting, $class, $this->withoutEmptyFields($data));
    }

    /** @throws MappingError */
    public function pathValue(string $type, string $value): mixed
    {
        return $this->casting->map($type, $value);
    }

    /**
     * @param class-string $class
     * @throws MappingError
     */
    private function object(TreeMapper $mapper, string $class, array $data): object
    {
        $object = $mapper->map($class, $this->asFields($class, $data));
        assert($object instanceof $class);

        return $object;
    }

    /**
     * An empty HTML input is sent as `""`, and an empty file input as a file with `UPLOAD_ERR_NO_FILE`: they count as
     * not sent, so that a default applies, a nullable field is null and a required one says it is required. The same
     * goes for a group, such as `address[city]`, left all empty.
     */
    private function withoutEmptyFields(array $data): array
    {
        $kept = [];
        foreach ($data as $name => $value) {
            if (is_array($value)) {
                $value = $this->withoutEmptyFields($value);
            }
            $noFile = $value instanceof UploadedFileInterface && $value->getError() === UPLOAD_ERR_NO_FILE;
            if ($value !== '' && $value !== [] && !$noFile) {
                $kept[$name] = $value;
            }
        }

        // A list must not have gaps.
        return array_is_list($data) ? array_values($kept) : $kept;
    }

    /**
     * When a class has a single field, Valinor takes data without that key as the value of the field. That suits a
     * value object inside a DTO, but the body and the query are always the fields of the DTO: `?page=2` for a class
     * with only `?string $search` must not end up in `$search`.
     *
     * @param class-string $class
     */
    private function asFields(string $class, array $data): array
    {
        $reflection = new ReflectionClass($class);
        $fields = $reflection->getConstructor()?->getParameters() ?? $reflection->getProperties();
        if (count($fields) !== 1 || array_key_exists($fields[0]->getName(), $data)) {
            return $data;
        }

        $field = $fields[0];
        $type = $field->getType();
        $isList = $type instanceof ReflectionNamedType && in_array($type->getName(), ['array', 'iterable'], true);

        // An empty array is "no fields" to Valinor, except for a list field, which it would take as an empty list.
        return $isList ? [$field->getName() => $this->defaultOf($field)] : [];
    }

    private function defaultOf(ReflectionParameter|ReflectionProperty $field): mixed
    {
        if ($field instanceof ReflectionProperty) {
            return $field->getDefaultValue();
        }

        return $field->isDefaultValueAvailable() ? $field->getDefaultValue() : null;
    }
}
