<?php

declare(strict_types=1);

namespace CodeIgniterBoost\Boost\Tests\Support;

/**
 * Scratch directory helpers, so tests that touch the filesystem clean up after
 * themselves and never collide with one another.
 */
trait TempFiles
{
    /**
     * @var list<string>
     */
    private array $tempPaths = [];

    protected function tempDir(string $prefix = 'boost'): string
    {
        $path = sys_get_temp_dir().'/'.$prefix.'-'.bin2hex(random_bytes(6));
        mkdir($path, 0777, true);
        $this->tempPaths[] = $path;

        return $path;
    }

    protected function tempFile(string $contents = '', string $extension = 'txt'): string
    {
        $path = sys_get_temp_dir().'/boost-'.bin2hex(random_bytes(6)).'.'.$extension;
        file_put_contents($path, $contents);
        $this->tempPaths[] = $path;

        return $path;
    }

    protected function writeFile(string $path, string $contents): void
    {
        $dir = dirname($path);

        if (! is_dir($dir)) {
            mkdir($dir, 0777, true);
        }

        file_put_contents($path, $contents);
    }

    protected function cleanUpTempPaths(): void
    {
        foreach ($this->tempPaths as $path) {
            $this->removePath($path);
        }

        $this->tempPaths = [];
    }

    private function removePath(string $path): void
    {
        if (is_file($path) || is_link($path)) {
            @unlink($path);

            return;
        }

        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $this->removePath($path.'/'.$item);
        }

        @rmdir($path);
    }

    /**
     * PHPUnit calls this automatically; the standalone runner calls it too.
     *
     * Deliberately does not chain to a parent implementation: PHPUnit's
     * TestCase::tearDown() is empty, and in standalone mode there is no parent
     * class at all.
     */
    protected function tearDown(): void
    {
        $this->cleanUpTempPaths();
    }
}
