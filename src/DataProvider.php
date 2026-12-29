<?php

namespace Touch\Data;

use DI\ContainerBuilder;
use RuntimeException;
use Touch\Core\Contracts\AbstractServiceProvider;
use Touch\Core\Contracts\CachingProvider;
use Touch\Http\ArgumentResolver;

use function DI\autowire;

/**
 * Lets the routes of Touch ask for typed objects: `$kernel->addProvider(new DataProvider())`.
 *
 * @api
 */
final class DataProvider extends AbstractServiceProvider implements CachingProvider
{
    /**
     * @param string|null $cacheDir folder where Valinor keeps what it reads from the classes, for production. Give an
     * absolute one: a relative one depends on the current directory. It is not refreshed when a class changes: empty it
     * on each deploy (tools that empty the caches of the providers, see CachingProvider, empty it too). Valinor runs
     * the PHP files in it, so only the application must be able to write there, and it must not be public.
     */
    public function __construct(private readonly ?string $cacheDir = null) {}

    #[\Override]
    public function register(ContainerBuilder $builder): void
    {
        if ($this->cacheDir !== null) {
            $this->ensureWritable($this->cacheDir);
        }
        $resolver = autowire(DataArguments::class)->constructorParameter('cacheDir', $this->cacheDir);
        $builder->addDefinitions([ArgumentResolver::class => $resolver]);
    }

    #[\Override]
    public function cacheDirectories(): array
    {
        return $this->cacheDir === null ? [] : [$this->cacheDir];
    }

    /** Fails when the application is created, not later in every route that asks for data. */
    private function ensureWritable(string $folder): void
    {
        // The last is_dir() is for a process that creates it at the same time.
        $exists = is_dir($folder) || @mkdir($folder, 0777, true) || is_dir($folder);
        if (!$exists || !is_writable($folder)) {
            throw new RuntimeException("The cache folder of DataProvider cannot be created or written: {$folder}");
        }
    }
}
