<?php

namespace App\Services;

use DateTimeImmutable;
use FilesystemIterator;
use SplFileInfo;

/**
 * Membaca file log aplikasi di storage/logs untuk keperluan debugging lokal.
 */
class LogReaderService
{
    /**
     * @var int Jumlah maksimum baris yang boleh dikembalikan dalam satu response.
     */
    public const MAX_LINES = 5000;

    /**
     * @var int Ukuran chunk (byte) terakhir dari file log yang dibaca.
     */
    protected int $chunkSize = 1048576;

    /**
     * Daftar file log yang tersedia beserta metadata-nya.
     *
     * @return array<int, array{name: string, path: string, size: int, size_human: string, modified_at: string}>
     */
    public function files(): array
    {
        $directory = $this->logDirectory();

        if (! is_dir($directory)) {
            return [];
        }

        $files = [];

        foreach (new FilesystemIterator($directory) as $item) {
            /** @var SplFileInfo $item */
            if (! $item->isFile()) {
                continue;
            }

            $name = $item->getFilename();

            if (! str_ends_with($name, '.log')) {
                continue;
            }

            $size = $item->getSize();
            $modified = $item->getMTime();

            $files[] = [
                'name' => $name,
                'path' => 'storage/logs/'.$name,
                'size' => $size,
                'size_human' => $this->humanSize($size),
                'modified_at' => date('Y-m-d H:i:s', $modified),
                'modified_at_iso' => date(DATE_ATOM, $modified),
            ];
        }

        usort($files, fn (array $a, array $b) => $b['modified_at_iso'] <=> $a['modified_at_iso']);

        return $files;
    }

    /**
     * Resolve nama file log menjadi path absolut yang aman (mencegah path traversal).
     */
    public function resolve(string $file): ?string
    {
        $file = basename(trim($file));

        if ($file === '' || $file === '.' || $file === '..') {
            return null;
        }

        $realPath = realpath($this->logDirectory().DIRECTORY_SEPARATOR.$file);
        $realDirectory = realpath($this->logDirectory());

        if ($realPath === false || $realDirectory === false) {
            return null;
        }

        if (! str_starts_with($realPath, $realDirectory.DIRECTORY_SEPARATOR)) {
            return null;
        }

        if (! is_file($realPath)) {
            return null;
        }

        return $realPath;
    }

    /**
     * Membaca (tail) isi file log dan mengubahnya menjadi entri terstruktur.
     *
     * @return array{
     *     file: string,
     *     path: string,
     *     size: int,
     *     size_human: string,
     *     modified_at: string,
     *     total_entries: int,
     *     entries: array<int, array{timestamp: ?string, level: ?string, message: string, raw: string}>
     * }
     */
    public function read(string $file, int $lines = 200, ?string $level = null, ?string $search = null): ?array
    {
        $path = $this->resolve($file);

        if ($path === null) {
            return null;
        }

        $lines = max(1, min($lines, self::MAX_LINES));
        $rawLines = $this->tail($path, $lines);
        $entries = [];

        foreach ($rawLines as $rawLine) {
            $entry = $this->parseLine($rawLine);

            if ($level !== null && strcasecmp((string) $entry['level'], $level) !== 0) {
                continue;
            }

            if ($search !== null && $search !== '' && ! str_contains($rawLine, $search)) {
                continue;
            }

            $entries[] = $entry;
        }

        $size = filesize($path) ?: 0;
        $modified = filemtime($path) ?: time();

        return [
            'file' => basename($path),
            'path' => 'storage/logs/'.basename($path),
            'size' => $size,
            'size_human' => $this->humanSize($size),
            'modified_at' => date('Y-m-d H:i:s', $modified),
            'modified_at_iso' => date(DATE_ATOM, $modified),
            'total_entries' => count($entries),
            'entries' => $entries,
        ];
    }

    /**
     * Mengambil N baris terakhir dari sebuah file log.
     *
     * @return array<int, string>
     */
    protected function tail(string $path, int $lines): array
    {
        $size = filesize($path) ?: 0;

        if ($size === 0) {
            return [];
        }

        $readBytes = min($size, $this->chunkSize);
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            return [];
        }

        fseek($handle, -$readBytes, SEEK_END);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $content = str_replace("\r\n", "\n", $content);
        $rawLines = explode("\n", $content);

        // Chunk terakhir bisa memotong baris pertama, buang jika tidak lengkap.
        if ($readBytes < $size) {
            array_shift($rawLines);
        }

        $rawLines = array_values(array_filter($rawLines, fn (string $line) => trim($line) !== ''));

        return array_slice($rawLines, -$lines);
    }

    /**
     * Memecah satu baris log Laravel menjadi bagian-bagian yang terstruktur.
     *
     * @return array{timestamp: ?string, level: ?string, message: string, raw: string}
     */
    public function parseLine(string $rawLine): array
    {
        $pattern = '/^\[(?<timestamp>[^\]]+)\]\s+(?<channel>[^\.]+)\.(?<level>[A-Z]+):\s*(?<message>.*)$/';

        if (preg_match($pattern, $rawLine, $matches) !== 1) {
            return [
                'timestamp' => null,
                'level' => null,
                'message' => $rawLine,
                'raw' => $rawLine,
            ];
        }

        $timestamp = trim($matches['timestamp']);
        $normalized = null;

        try {
            $normalized = (new DateTimeImmutable($timestamp))->format(DATE_ATOM);
        } catch (\Throwable) {
            $normalized = $timestamp;
        }

        return [
            'timestamp' => $normalized,
            'level' => strtoupper($matches['level']),
            'message' => $matches['message'],
            'raw' => $rawLine,
        ];
    }

    protected function logDirectory(): string
    {
        return storage_path('logs');
    }

    protected function humanSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $index = 0;
        $value = (float) $bytes;

        while ($value >= 1024 && $index < count($units) - 1) {
            $value /= 1024;
            $index++;
        }

        return round($value, 2).' '.$units[$index];
    }
}
