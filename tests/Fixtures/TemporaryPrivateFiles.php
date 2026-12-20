<?php

declare(strict_types=1);

namespace OrillaCart\Tests\Fixtures;

use OrillaCart\Shared\Files\PrivateFiles;
use OrillaCart\Shared\Files\StorageCheck;
use OrillaCart\Shared\Files\StoredFile;

/**
 * Keeps private files in a temporary folder, as the server's folder does (PLAN 1160): the type by the extension,
 * and nothing found or deleted for what is not a key the store gives.
 */
final class TemporaryPrivateFiles implements PrivateFiles
{
    /** The types of the files the tests upload by their extension, as WordPress tells them; others are octets. */
    private const array TYPES = ['pdf' => 'application/pdf', 'txt' => 'text/plain', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'zip' => 'application/zip', 'csv' => 'text/csv', 'mp3' => 'audio/mpeg'];

    public readonly string $directory;
    /** @var list<string> */
    public array $deleted = [];

    public function __construct()
    {
        $this->directory = sys_get_temp_dir() . '/orillacart-files-' . bin2hex(random_bytes(4));
        mkdir($this->directory);
    }

    public function __destruct()
    {
        $files = glob($this->directory . '/*');
        foreach ($files === false ? [] : $files as $file) {
            unlink($file);
        }
        rmdir($this->directory);
    }

    public function store(string $uploadedPath, string $filename): StoredFile
    {
        $key = bin2hex(random_bytes(16));
        rename($uploadedPath, $this->directory . '/' . $key);

        return new StoredFile($key, $filename, self::TYPES[strtolower(pathinfo($filename, PATHINFO_EXTENSION))] ?? 'application/octet-stream', (int) filesize($this->directory . '/' . $key));
    }

    public function path(string $key): ?string
    {
        if (!StoredFile::isKey($key)) {
            return null;
        }

        return is_file($this->directory . '/' . $key) ? $this->directory . '/' . $key : null;
    }

    public function delete(string $key): void
    {
        $this->deleted[] = $key;
        if (!StoredFile::isKey($key)) {
            return;
        }
        @unlink($this->directory . '/' . $key);
    }

    public function check(bool $fresh = false): StorageCheck
    {
        return new StorageCheck(StorageCheck::OUTSIDE_WEB_ROOT, $this->directory, null, '');
    }

    public function answer(string $answer): StorageCheck
    {
        return $this->check();
    }

    /** A file at a temporary path, as an upload arrives. */
    public static function upload(string $content): string
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($path, $content);

        return $path;
    }
}
