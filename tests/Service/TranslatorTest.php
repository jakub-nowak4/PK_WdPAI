<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Service\Translator;
use PHPUnit\Framework\TestCase;

final class TranslatorTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/translator-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        $this->catalog('pl', ['hello' => 'Cześć', 'only.pl' => 'Tylko PL', 'min' => 'Min: {min}, max: {max}.']);
        $this->catalog('en', ['hello' => 'Hello', 'min' => 'Min: {min}, max: {max}.']);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*.php') ?: []);
        rmdir($this->dir);
    }

    /** @param array<string, string> $messages */
    private function catalog(string $language, array $messages): void
    {
        file_put_contents($this->dir . '/' . $language . '.php', '<?php return ' . var_export($messages, true) . ';');
    }

    public function testTranslatesInSelectedLanguage(): void
    {
        self::assertSame('Cześć', (new Translator($this->dir, 'pl'))->translate('hello'));
        self::assertSame('Hello', (new Translator($this->dir, 'en'))->translate('hello'));
    }

    public function testUnsupportedLanguageFallsBackToPolish(): void
    {
        $translator = new Translator($this->dir, '../etc/passwd');

        self::assertSame('pl', $translator->language());
        self::assertSame('Cześć', $translator->translate('hello'));
        self::assertTrue(Translator::isSupported('en'));
        self::assertFalse(Translator::isSupported('de'));
    }

    public function testMissingKeyFallsBackToPolishThenDefaultThenKey(): void
    {
        $translator = new Translator($this->dir, 'en');

        self::assertSame('Tylko PL', $translator->translate('only.pl'));
        self::assertSame('Domyślny', $translator->translate('nope', [], 'Domyślny'));
        self::assertSame('nope', $translator->translate('nope'));
        self::assertTrue($translator->has('only.pl'));
        self::assertFalse($translator->has('nope'));
    }

    public function testReplacesNamedParameters(): void
    {
        $translator = new Translator($this->dir, 'en');

        self::assertSame('Min: 5, max: 120.', $translator->translate('min', ['min' => 5, 'max' => 120]));
        self::assertSame('Min: 5, max: {max}.', $translator->translate('min', ['min' => 5]));
    }

    public function testClosureUsesViewSignature(): void
    {
        $t = (new Translator($this->dir, 'en'))->asClosure();

        self::assertSame('Min: 1, max: 2.', $t('min', '', ['min' => 1, 'max' => 2]));
        self::assertSame('Fallback', $t('nope', 'Fallback'));
    }

    public function testMissingCatalogThrows(): void
    {
        unlink($this->dir . '/en.php');

        $this->expectException(\RuntimeException::class);
        new Translator($this->dir, 'en');
    }

    public function testCatalogMustReturnArray(): void
    {
        file_put_contents($this->dir . '/pl.php', '<?php return "text";');

        $this->expectException(\RuntimeException::class);
        new Translator($this->dir);
    }

    public function testRealCatalogsHaveSameKeys(): void
    {
        $lang = dirname(__DIR__, 2) . '/lang';

        self::assertSame(
            array_keys(require $lang . '/pl.php'),
            array_keys(require $lang . '/en.php'),
        );
    }
}
