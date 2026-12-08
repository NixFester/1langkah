<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class ShowLatestErrorLog extends Command
{
    private const ENTRY_PATTERN = '/^(?=\[\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}:\d{2}[^\]]*\]\s+[^:\s]+\.[A-Z]+:)/m';

    private const MAX_BYTES_PER_FILE = 2097152; // 2 MB

    protected $signature = 'log:latest
        {--count=1 : Number of recent error entries to display}
        {--lines=40 : Maximum lines to show per entry (0 for unlimited)}
        {--level= : Filter by specific level (e.g. ERROR, WARNING, CRITICAL); defaults to error-or-higher}
        {--all : Include all log levels, not only errors}
        {--full : Show full stack trace without truncation}';

    protected $description = 'Display the most recent error log entry from storage/logs in the terminal';

    public function handle(): int
    {
        $logDir = storage_path('logs');
        $files = glob($logDir.DIRECTORY_SEPARATOR.'*.log') ?: [];

        if ($files === []) {
            $this->warn('No log files found in '.$logDir);

            return self::SUCCESS;
        }

        usort($files, static fn (string $a, string $b): int => filemtime($b) <=> filemtime($a));

        $count = max(1, (int) $this->option('count'));
        $maxLines = (int) $this->option('lines');
        $showAll = (bool) $this->option('all');
        $showFull = (bool) $this->option('full');
        $levelOption = strtoupper(trim((string) $this->option('level')));

        $collected = [];

        foreach ($files as $file) {
            $tail = $this->readTail($file, self::MAX_BYTES_PER_FILE);
            if ($tail === '') {
                continue;
            }

            $entries = preg_split(self::ENTRY_PATTERN, $tail, -1, PREG_SPLIT_NO_EMPTY) ?: [];

            // Discard leading partial line if we seeked mid-entry
            if ($entries !== [] && ! preg_match('/^\[\d{4}-\d{2}-\d{2}/', $entries[0])) {
                array_shift($entries);
            }

            for ($i = count($entries) - 1; $i >= 0; $i--) {
                $entry = trim($entries[$i]);
                if ($entry === '' || ! $this->matchesFilter($entry, $showAll, $levelOption)) {
                    continue;
                }

                $collected[] = [
                    'file' => basename($file),
                    'modified' => date('Y-m-d H:i:s', (int) filemtime($file)),
                    'entry' => $entry,
                ];

                if (count($collected) >= $count) {
                    break 2;
                }
            }
        }

        if ($collected === []) {
            $label = $showAll ? 'log' : ($levelOption !== '' ? $levelOption : 'error');
            $this->info("No {$label} entries found in recent log files (".basename($files[0]).').');

            return self::SUCCESS;
        }

        foreach ($collected as $index => $item) {
            $number = $index + 1;
            $this->line('');
            $this->info("=== [{$number}/".count($collected)."] {$item['file']} (modified {$item['modified']}) ===");

            $lines = preg_split('/\R/', $item['entry']) ?: [$item['entry']];
            $truncated = ! $showFull && $maxLines > 0 && count($lines) > $maxLines;
            $linesToPrint = $truncated ? array_slice($lines, 0, $maxLines) : $lines;

            foreach ($linesToPrint as $line) {
                $this->line($line);
            }

            if ($truncated) {
                $remaining = count($lines) - $maxLines;
                $this->comment("... ({$remaining} more lines truncated; pass --full to see complete stack trace)");
            }
        }

        return self::SUCCESS;
    }

    private function matchesFilter(string $entry, bool $showAll, string $levelOption): bool
    {
        if ($showAll) {
            return true;
        }

        if ($levelOption !== '') {
            return (bool) preg_match('/^\[\d{4}-\d{2}-\d{2}[^\]]*\]\s+[^:\s]+\.'.preg_quote($levelOption, '/').':/i', $entry);
        }

        return (bool) preg_match('/^\[\d{4}-\d{2}-\d{2}[^\]]*\]\s+[^:\s]+\.(ERROR|CRITICAL|ALERT|EMERGENCY):/i', $entry);
    }

    private function readTail(string $path, int $maxBytes): string
    {
        $size = @filesize($path);
        if ($size === false || $size <= 0) {
            return '';
        }

        $handle = @fopen($path, 'rb');
        if (! $handle) {
            return '';
        }

        try {
            if ($size > $maxBytes) {
                fseek($handle, -$maxBytes, SEEK_END);
            }

            return (string) stream_get_contents($handle);
        } finally {
            fclose($handle);
        }
    }
}
