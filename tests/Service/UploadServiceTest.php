<?php

declare(strict_types=1);

namespace App\Tests\Service;

use App\Exception\ValidationException;
use App\Service\Translator;
use App\Service\UploadService;
use PHPUnit\Framework\TestCase;

final class UploadServiceTest extends TestCase
{
    private string $dir;
    private Translator $translator;
    private UploadService $service;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/upload-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/src', 0777, true);
        $this->translator = new Translator(__DIR__ . '/../../lang', 'pl');
        // false: pliki testowe nie pochodzą z żądania HTTP, więc zamiast move_uploaded_file() jest copy().
        $this->service = new UploadService($this->dir . '/uploads', $this->translator, '/uploads', false);
    }

    protected function tearDown(): void
    {
        $this->removeTree($this->dir);
    }

    private function removeTree(string $path): void
    {
        foreach (glob($path . '/*') ?: [] as $item) {
            is_dir($item) ? $this->removeTree($item) : unlink($item);
        }
        rmdir($path);
    }

    /** @return list<string> */
    private function stored(): array
    {
        return glob($this->dir . '/uploads/auctions/*') ?: [];
    }

    /** Plik tymczasowy z obrazem wygenerowanym przez GD; zwraca wpis w kształcie $_FILES. */
    private function image(string $type, string $clientName): array
    {
        $im = imagecreatetruecolor(4, 4);
        $path = $this->dir . '/src/' . bin2hex(random_bytes(4));
        match ($type) {
            'jpeg' => imagejpeg($im, $path),
            'png' => imagepng($im, $path),
            'webp' => imagewebp($im, $path),
            'gif' => imagegif($im, $path),
        };

        return $this->entry($path, $clientName);
    }

    private function entry(string $path, string $clientName): array
    {
        return ['name' => $clientName, 'type' => 'image/jpeg', 'tmp_name' => $path,
            'error' => UPLOAD_ERR_OK, 'size' => (int) filesize($path)];
    }

    private function raw(string $contents, string $clientName): array
    {
        $path = $this->dir . '/src/' . bin2hex(random_bytes(4));
        file_put_contents($path, $contents);

        return $this->entry($path, $clientName);
    }

    private function assertRejected(array $file, string $key, array $params = []): void
    {
        try {
            $this->service->store($file);
            self::fail('Oczekiwano ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame(422, $e->statusCode());
            self::assertSame([UploadService::FIELD => $this->translator->translate($key, $params)], $e->errors());
        }
        self::assertSame([], $this->stored());
    }

    public function testStoresValidImagesWithRandomNameAndExtensionFromMime(): void
    {
        foreach ([['jpeg', 'jpg'], ['png', 'png'], ['webp', 'webp']] as [$type, $ext]) {
            $path = $this->service->store($this->image($type, 'zdjecie.' . strtoupper($ext)));
            self::assertMatchesRegularExpression('#^/uploads/auctions/[0-9a-f]{32}\.' . $ext . '$#D', $path);
            self::assertFileExists($this->dir . '/uploads/auctions/' . basename($path));
        }
    }

    public function testJpegExtensionIsSavedAsJpg(): void
    {
        self::assertStringEndsWith('.jpg', $this->service->store($this->image('jpeg', 'foto.jpeg')));
    }

    public function testClientNameDoesNotLeakIntoStoredName(): void
    {
        $path = $this->service->store($this->image('png', '../../evil name.png'));
        self::assertStringNotContainsString('evil', $path);
        self::assertStringNotContainsString('..', $path);
    }

    public function testRejectsMissingFileAndPhpUploadErrors(): void
    {
        $this->assertRejected(['error' => UPLOAD_ERR_NO_FILE], 'upload.required');
        $this->assertRejected(['name' => 'a.jpg', 'tmp_name' => '', 'error' => UPLOAD_ERR_INI_SIZE], 'upload.too_large', ['max' => 5]);
        $this->assertRejected(['name' => 'a.jpg', 'tmp_name' => '', 'error' => UPLOAD_ERR_FORM_SIZE], 'upload.too_large', ['max' => 5]);
        $this->assertRejected(['name' => 'a.jpg', 'tmp_name' => '', 'error' => UPLOAD_ERR_PARTIAL], 'upload.failed');
        $this->assertRejected(['name' => 'a.jpg', 'tmp_name' => $this->dir . '/nie-ma', 'error' => UPLOAD_ERR_OK], 'upload.failed');
    }

    public function testRejectsFileOverSizeLimitByRealSizeNotClientField(): void
    {
        $file = $this->raw("\xFF\xD8\xFF" . str_repeat('A', UploadService::MAX_BYTES), 'duze.jpg');
        $file['size'] = 100; // przeglądarka kłamie
        $this->assertRejected($file, 'upload.too_large', ['max' => 5]);
    }

    public function testRejectsEmptyFile(): void
    {
        $this->assertRejected($this->raw('', 'pusty.jpg'), 'upload.failed');
    }

    public function testRejectsWrongRealMimeDespiteImageNameAndClientType(): void
    {
        $this->assertRejected($this->raw('<?php echo 1;', 'shell.jpg'), 'upload.invalid_type');
        $this->assertRejected($this->image('gif', 'animacja.gif'), 'upload.invalid_type');
    }

    public function testRejectsExtensionNotMatchingContent(): void
    {
        $this->assertRejected($this->image('png', 'foto.jpg'), 'upload.invalid_extension');
        $this->assertRejected($this->image('jpeg', 'foto.php'), 'upload.invalid_extension');
        $this->assertRejected($this->image('jpeg', 'foto'), 'upload.invalid_extension');
    }

    public function testRejectsTruncatedImageWithValidHeader(): void
    {
        // Nagłówek PNG rozpoznany przez finfo, ale to nie jest obraz możliwy do odczytu.
        $this->assertRejected($this->raw("\x89PNG\r\n\x1a\n" . 'xx', 'zepsute.png'), 'upload.invalid_type');
    }

    public function testErrorMessageFollowsLanguage(): void
    {
        $english = new Translator(__DIR__ . '/../../lang', 'en');
        $service = new UploadService($this->dir . '/uploads', $english, '/uploads', false);
        try {
            $service->store($this->raw('text', 'a.jpg'));
            self::fail('Oczekiwano ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame($english->translate('upload.invalid_type'), $e->errors()['photos']);
            self::assertNotSame($this->translator->translate('upload.invalid_type'), $e->errors()['photos']);
        }
    }

    public function testStrictModeRejectsFileNotFromHttpRequest(): void
    {
        $strict = new UploadService($this->dir . '/uploads', $this->translator);
        $this->expectException(ValidationException::class);
        $strict->store($this->image('jpeg', 'a.jpg'));
    }

    public function testStoreAllRequiresAtLeastOneFile(): void
    {
        try {
            $this->service->storeAll([]);
            self::fail('Oczekiwano ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame($this->translator->translate('upload.required'), $e->errors()['photos']);
        }
    }

    public function testStoreAllRejectsMoreThanEightWithoutSavingAnything(): void
    {
        $files = [];
        for ($i = 0; $i < 9; $i++) {
            $files[] = $this->image('jpeg', "f$i.jpg");
        }
        try {
            $this->service->storeAll($files);
            self::fail('Oczekiwano ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame($this->translator->translate('upload.too_many', ['max' => 8]), $e->errors()['photos']);
        }
        self::assertSame([], $this->stored());
    }

    public function testStoreAllSavesEightFiles(): void
    {
        $files = [];
        for ($i = 0; $i < 8; $i++) {
            $files[] = $this->image('jpeg', "f$i.jpg");
        }
        self::assertCount(8, $this->service->storeAll($files));
        self::assertCount(8, $this->stored());
    }

    public function testStoreAllRemovesAlreadySavedFilesWhenLaterOneIsInvalid(): void
    {
        try {
            $this->service->storeAll([$this->image('jpeg', 'ok.jpg'), $this->image('png', 'zle.jpg')]);
            self::fail('Oczekiwano ValidationException.');
        } catch (ValidationException $e) {
            self::assertSame($this->translator->translate('upload.invalid_extension'), $e->errors()['photos']);
        }
        self::assertSame([], $this->stored());
    }

    public function testDeleteRemovesOwnFileAndRefusesOtherPaths(): void
    {
        $path = $this->service->store($this->image('webp', 'a.webp'));
        $outside = $this->dir . '/src/outside.jpg';
        file_put_contents($outside, 'x');

        self::assertFalse($this->service->delete('/uploads/auctions/../../src/outside.jpg'));
        self::assertFalse($this->service->delete('/uploads/auctions/' . str_repeat('a', 32) . '.jpg'));
        self::assertFalse($this->service->delete('/etc/passwd'));
        self::assertFileExists($outside);

        self::assertTrue($this->service->delete($path));
        self::assertFileDoesNotExist($this->dir . '/uploads/auctions/' . basename($path));
        self::assertFalse($this->service->delete($path));
    }

    public function testNormalizeFilesFlattensMultiFileStructureAndSkipsEmptySlots(): void
    {
        $entry = [
            'name' => ['a.jpg', ''], 'type' => ['image/jpeg', ''], 'tmp_name' => ['/tmp/a', ''],
            'error' => [UPLOAD_ERR_OK, UPLOAD_ERR_NO_FILE], 'size' => [10, 0],
        ];
        $files = UploadService::normalizeFiles($entry);
        self::assertCount(1, $files);
        self::assertSame('a.jpg', $files[0]['name']);
        self::assertSame('/tmp/a', $files[0]['tmp_name']);
    }

    public function testNormalizeFilesHandlesSingleFileAndMissingEntry(): void
    {
        $single = ['name' => 'a.jpg', 'tmp_name' => '/tmp/a', 'error' => UPLOAD_ERR_OK, 'size' => 1, 'type' => ''];
        self::assertSame([$single], UploadService::normalizeFiles($single));
        self::assertSame([], UploadService::normalizeFiles(['name' => '', 'error' => UPLOAD_ERR_NO_FILE]));
        self::assertSame([], UploadService::normalizeFiles([]));
    }
}
