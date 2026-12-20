<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures\Shared;

use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Shared\Files\StoredFile;
use PHPUnit\Framework\TestCase;

/**
 * What every keeper of the shop's private files does, the server's folder and the tests' alike (PLAN 1160): an
 * upload moved in under a random key, its type told by its name's extension, found by its key until it is deleted,
 * and nothing found for what is not a key the store gives, such as a path that climbs out of its folder.
 */
abstract class PrivateFilesContract extends TestCase
{
    private ?PrivateFiles $files = null;
    /** @var list<string> what the test stored, deleted after it however it ends */
    private array $stored = [];

    abstract protected function privateFiles(): PrivateFiles;

    protected function tearDown(): void
    {
        foreach ($this->stored as $key) {
            $this->files?->delete($key);
        }
    }

    public function testAnUploadIsKeptUnderARandomKeyUntilItIsDeleted(): void
    {
        $files = $this->files();
        $upload = self::upload('%PDF-1.4 manual');

        $stored = $this->store($files, $upload, 'manual.pdf');
        self::assertFileDoesNotExist($upload, 'moved, not copied');
        self::assertMatchesRegularExpression('/^[a-f0-9]{32}$/', $stored->key);
        self::assertSame(['manual.pdf', 'application/pdf', 15], [$stored->filename, $stored->mimeType, $stored->size]);
        $path = $files->path($stored->key);
        self::assertNotNull($path);
        self::assertSame('%PDF-1.4 manual', file_get_contents($path));
        self::assertNotSame($stored->key, $this->store($files, self::upload('%PDF-1.4 manual'), 'manual.pdf')->key, 'a key of its own each time');

        $files->delete($stored->key);
        self::assertNull($files->path($stored->key), 'gone once deleted');
        self::assertFileDoesNotExist($path);
        $files->delete($stored->key);
    }

    public function testTheTypeIsToldByTheExtension(): void
    {
        $files = $this->files();
        foreach (['notes.txt' => 'text/plain', 'photo.JPG' => 'image/jpeg', 'archive.zip' => 'application/zip', 'data.unknownext' => 'application/octet-stream', 'README' => 'application/octet-stream'] as $name => $type) {
            $stored = $this->store($files, self::upload('content'), $name);
            self::assertSame($type, $stored->mimeType, $name);
            $files->delete($stored->key);
        }
    }

    public function testNothingIsFoundForWhatIsNotAKeyOfTheStore(): void
    {
        $files = $this->files();
        $stored = $this->store($files, self::upload('secret'), 'secret.txt');

        foreach (['', 'abc', strtoupper($stored->key), $stored->key . '/', '../' . $stored->key, str_repeat('../', 12) . 'etc/passwd', str_repeat('0', 32)] as $key) {
            self::assertNull($files->path($key), "path of '{$key}'");
        }
        $files->delete(str_repeat('../', 12) . 'etc/hostname');
        self::assertNotNull($files->path($stored->key), 'what is kept stays');
        $files->delete($stored->key);
    }

    private function files(): PrivateFiles
    {
        return $this->files ??= $this->privateFiles();
    }

    private function store(PrivateFiles $files, string $upload, string $filename): StoredFile
    {
        $stored = $files->store($upload, $filename);
        $this->stored[] = $stored->key;

        return $stored;
    }

    /** A file at a temporary path, as an upload arrives. */
    private static function upload(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        return $path;
    }
}
