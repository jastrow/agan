<?php

declare(strict_types=1);

namespace App\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/** The customer logic must not depend on the API layer so that web and API can share it. */
final class CustomerWithoutApiTest extends TestCase
{
    public function testNoFileInSrcCustomerReferencesAppApi(): void
    {
        $hits = [];
        foreach ($this->files() as $file) {
            $source = (string) file_get_contents($file);
            if (preg_match('/App\\\\Api\\\\|Symfony\\\\Component\\\\HttpKernel\\\\Exception\\\\/', $source) === 1) {
                $hits[] = $file;
            }
        }

        self::assertSame([], $hits);
    }

    public function testNoClassImplementsApiInterface(): void
    {
        $violations = [];
        foreach ($this->files() as $file) {
            $relative = substr($file, \strlen(__DIR__ . '/../../../src/'));
            $class = 'App\\' . str_replace(['/', '.php'], ['\\', ''], $relative);
            if (!class_exists($class) && !interface_exists($class) && !enum_exists($class)) {
                continue;
            }
            $types = [...class_implements($class), ...class_parents($class)];
            foreach ($types as $type) {
                if (str_starts_with($type, 'App\\Api\\')) {
                    $violations[] = $class . ' → ' . $type;
                }
            }
        }

        self::assertSame([], $violations);
    }

    /**
     * @return list<string>
     */
    private function files(): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator(__DIR__ . '/../../../src/Customer', \FilesystemIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file instanceof \SplFileInfo && $file->getExtension() === 'php') {
                $files[] = $file->getPathname();
            }
        }
        sort($files);

        return $files;
    }
}
