<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\LogReaderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogController extends Controller
{
    /**
     * @var array<int, string> Level log yang valid untuk filter.
     */
    protected const LEVELS = ['DEBUG', 'INFO', 'NOTICE', 'WARNING', 'ERROR', 'CRITICAL', 'ALERT', 'EMERGENCY'];

    public function __construct(protected LogReaderService $logReader) {}

    /**
     * Daftar file log yang tersedia.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'files' => $this->logReader->files(),
        ]);
    }

    /**
     * Isi (tail) dari sebuah file log.
     */
    public function show(Request $request, string $file): JsonResponse
    {
        $validated = $request->validate([
            'lines' => ['nullable', 'integer', 'min:1', 'max:'.LogReaderService::MAX_LINES],
            'level' => ['nullable', 'string'],
            'search' => ['nullable', 'string', 'max:200'],
        ]);

        $level = $validated['level'] ?? null;

        if ($level !== null) {
            $level = strtoupper($level);

            if (! in_array($level, self::LEVELS, true)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Level log tidak valid. Pilihan: '.implode(', ', self::LEVELS),
                ], 422);
            }
        }

        $result = $this->logReader->read(
            $file,
            (int) ($validated['lines'] ?? 200),
            $level,
            $validated['search'] ?? null,
        );

        if ($result === null) {
            return response()->json([
                'success' => false,
                'message' => 'File log tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'log' => $result,
        ]);
    }
}
