<?php

namespace Touch\Data\Tests;

use DI\CompiledContainer;
use DI\ContainerBuilder;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Touch\Application;
use Touch\Core\Contracts\CachingProvider;
use Touch\Data\Body;
use Touch\Data\DataProvider;
use Touch\Data\Tests\Fixtures\EmailShapes;

/** The compiled container of PHP-DI and the cache of Valinor, both for production. */
class ContainerTest extends TestCase
{
    private string $folder;

    protected function setUp(): void
    {
        $this->folder = sys_get_temp_dir() . '/touch-data-' . bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        $this->remove($this->folder);
    }

    private function remove(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            is_dir("{$dir}/{$entry}") ? $this->remove("{$dir}/{$entry}") : unlink("{$dir}/{$entry}");
        }
        rmdir($dir);
    }

    private function register(Application $app): Application
    {
        $app->route()->post('/', fn(#[Body] EmailShapes $data): array => [$data->plain]);

        return $app;
    }

    private function assertItMaps(Application $app): void
    {
        $email = 'ana@example.com';
        $valid = ['plain' => $email, 'nullable' => null, 'nonEmpty' => $email];

        $this->assertResponse(200, [$email], $this->json($app, '/', $valid));
        $this->assertErrors(
            ['plain' => ['Must be a valid email address.']],
            $this->json($app, '/', ['plain' => 'ana'] + $valid),
        );
    }

    #[Test]
    public function it_works_with_a_compiled_container(): void
    {
        // Each compiled container needs its own class name: PHP-DI reuses a class that already exists.
        $compile = fn(ContainerBuilder $builder) => $builder->enableCompilation(
            $this->folder,
            'CompiledContainer' . bin2hex(random_bytes(6)),
        );
        $app = $this->register($this->app(new DataProvider("{$this->folder}/valinor"), $compile));

        $this->assertInstanceOf(CompiledContainer::class, $app->getContainer());
        $this->assertItMaps($app);
    }

    #[Test]
    public function the_cache_directory_keeps_what_valinor_reads_from_the_classes(): void
    {
        $this->assertItMaps($this->register($this->app(new DataProvider($this->folder))));
        $files = glob("{$this->folder}/*.php") ?: [];
        $this->assertNotEmpty($files);
        // A file written again would lose this date.
        array_map(fn(string $file): bool => touch($file, 1_000_000), $files);

        $this->assertItMaps($this->register($this->app(new DataProvider($this->folder))));

        clearstatcache();
        $this->assertSame($files, glob("{$this->folder}/*.php"));
        $this->assertSame([1_000_000], array_values(array_unique(array_map(filemtime(...), $files))));
    }

    #[Test]
    public function the_provider_says_which_cache_directory_can_be_emptied(): void
    {
        $provider = new DataProvider($this->folder);

        $this->assertInstanceOf(CachingProvider::class, $provider);
        $this->assertSame([$this->folder], $provider->cacheDirectories());
    }

    #[Test]
    public function without_a_cache_directory_there_is_nothing_to_empty(): void
    {
        $this->assertSame([], (new DataProvider())->cacheDirectories());
    }

    #[Test]
    public function a_cache_directory_that_cannot_be_created_fails_at_once(): void
    {
        mkdir($this->folder);
        touch("{$this->folder}/file");

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cannot be created or written');

        $this->app(new DataProvider("{$this->folder}/file/cache"));
    }

    #[Test]
    public function a_cache_directory_that_cannot_be_written_fails_at_once(): void
    {
        mkdir($this->folder, 0500);
        if (is_writable($this->folder)) {
            $this->markTestSkipped('This user can write anywhere.');
        }

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('cannot be created or written');

        $this->app(new DataProvider($this->folder));
    }
}
