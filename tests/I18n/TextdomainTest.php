<?php

declare(strict_types=1);

namespace AAuth\Tests\I18n;

use AAuth\I18n\Textdomain;
use PHPUnit\Framework\TestCase;

final class TextdomainTest extends TestCase
{
    /** @var list<string> */
    private array $paths = [];

    protected function tearDown(): void
    {
        foreach (array_reverse($this->paths) as $path) {
            $this->remove($path);
        }
        $this->paths = [];
    }

    private function remove(string $path): void
    {
        if (is_file($path)) {
            unlink($path);

            return;
        }

        if (! is_dir($path)) {
            return;
        }

        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $this->remove($path . '/' . $entry);
        }

        rmdir($path);
    }

    public function testBundledDirectoryIsUsedWhenNoExternalCatalogExists(): void
    {
        $external = $this->tempDir('external');
        $bundled = $this->tempDir('bundled');

        $directory = Textdomain::languageDirectory('/ignored', 'aauth', 'ru_RU', $external, $bundled);

        self::assertSame(rtrim($bundled, '/') . '/', $directory);
    }

    public function testExternalWordPressLanguageDirectoryWinsOverBundledCatalog(): void
    {
        $external = $this->tempDir('external');
        $bundled = $this->tempDir('bundled');
        mkdir($external . '/plugins', 0777, true);
        file_put_contents($external . '/plugins/aauth-ru_RU.mo', 'external');

        $directory = Textdomain::languageDirectory('/ignored', 'aauth', 'ru_RU', $external, $bundled);

        self::assertSame($external . '/plugins/', $directory);
    }

    public function testOtherDomainsAreNotAffected(): void
    {
        $directory = Textdomain::languageDirectory('original', 'other-domain', 'ru_RU', '/external', '/bundled');

        self::assertSame('original', $directory);
    }

    private function tempDir(string $name): string
    {
        $root = dirname(__DIR__, 2) . '/tmp';
        if (! is_dir($root)) {
            mkdir($root, 0777, true);
        }
        $dir = $root . '/aauth-textdomain-' . $name . '-' . bin2hex(random_bytes(4));
        mkdir($dir, 0777, true);
        $this->paths[] = $dir;

        return $dir;
    }
}
