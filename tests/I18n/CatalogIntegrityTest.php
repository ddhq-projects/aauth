<?php

declare(strict_types=1);

namespace AAuth\Tests\I18n;

use PHPUnit\Framework\TestCase;

final class CatalogIntegrityTest extends TestCase
{
    public function testEveryPotEntryHasCompleteNonFuzzyTranslationsWithMatchingPlaceholders(): void
    {
        $languages = dirname(__DIR__, 2) . '/languages';
        $pot = $this->parsePo($languages . '/aauth.pot');

        self::assertNotEmpty($pot);

        foreach (['ru_RU', 'zh_CN'] as $locale) {
            $po = $this->parsePo($languages . '/aauth-' . $locale . '.po');
            $header = $po['']['msgstr'] ?? '';

            self::assertStringContainsString('Language: ' . $locale, $header);
            self::assertStringContainsString('charset=UTF-8', $header);
            self::assertStringContainsString('Plural-Forms:', $header);
            self::assertFileExists($languages . '/aauth-' . $locale . '.mo');

            foreach ($pot as $msgid => $entry) {
                if ($msgid === '') {
                    continue;
                }

                self::assertArrayHasKey($msgid, $po, $locale . ' is missing: ' . $msgid);
                self::assertFalse($po[$msgid]['fuzzy'], $locale . ' is fuzzy: ' . $msgid);
                self::assertNotSame('', $po[$msgid]['msgstr'], $locale . ' has an empty translation: ' . $msgid);
                self::assertSame(
                    $this->placeholders($msgid),
                    $this->placeholders($po[$msgid]['msgstr']),
                    $locale . ' placeholder mismatch: ' . $msgid
                );
            }
        }
    }

    /**
     * @return array<string, array{msgstr: string, fuzzy: bool}>
     */
    private function parsePo(string $path): array
    {
        $entries = [];
        $blocks = preg_split('/\n\s*\n/', (string) file_get_contents($path));

        foreach ($blocks ?: [] as $block) {
            if (! preg_match('/^msgid ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)$/ms', $block, $idMatch)) {
                continue;
            }

            $msgid = $this->decode($idMatch[1]);
            $msgstr = '';

            if (preg_match('/^msgstr ((?:"(?:[^"\\\\]|\\\\.)*"\s*)+)$/ms', $block, $strMatch)) {
                $msgstr = $this->decode($strMatch[1]);
            }

            $entries[$msgid] = [
                'msgstr' => $msgstr,
                'fuzzy' => (bool) preg_match('/^#,.*fuzzy/m', $block),
            ];
        }

        return $entries;
    }

    /**
     * @return list<string>
     */
    private function placeholders(string $text): array
    {
        preg_match_all('/%(?:\d+\$)?[sd]/', $text, $matches);
        $placeholders = $matches[0] ?? [];
        sort($placeholders);

        return array_values($placeholders);
    }

    private function decode(string $quoted): string
    {
        $value = '';

        preg_match_all('/"((?:[^"\\\\]|\\\\.)*)"/', $quoted, $matches);

        foreach ($matches[1] ?? [] as $chunk) {
            $value .= stripcslashes($chunk);
        }

        return $value;
    }
}
