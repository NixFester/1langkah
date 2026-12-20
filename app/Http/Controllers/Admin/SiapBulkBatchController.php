<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\SiapAssessment;
use App\Models\SiapBulkBatch;
use App\Models\SiapBulkBatchItem;
use App\Services\Siap\SiapBulkBatchService;
use App\Services\Siap\SiapRosterParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Manajemen batch bulk (per sekolah) SIAP.
 *
 * Alur: admin SIAP membuat batch berisi roster peserta → dikonfirmasi lunas
 * → sistem membuat satu kode sekali-pakai per peserta → CSV "Nama,Kode"
 * diserahkan ke sekolah → peserta menukar kode di akunnya.
 */
class SiapBulkBatchController extends Controller
{
    public function __construct(
        private readonly SiapBulkBatchService $bulkBatchService,
        private readonly SiapRosterParser $rosterParser,
    ) {}

    /**
     * Daftar batch + statistik.
     */
    public function index(Request $request): View
    {
        $batches = SiapBulkBatch::with('creator')
            ->withCount('items')
            ->when($request->filled('status'), function ($query) use ($request) {
                $query->where('status', $request->input('status'));
            })
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim((string) $request->input('search'));
                $query->where('school_name', 'like', "%{$search}%");
            })
            ->latest('id')
            ->paginate(15)
            ->withQueryString();

        $stats = [
            'total_batches' => SiapBulkBatch::count(),
            'pending_payment' => SiapBulkBatch::pendingPayment()->count(),
            'paid' => SiapBulkBatch::where('status', SiapBulkBatch::STATUS_PAID)->count(),
            'delivered' => SiapBulkBatch::where('status', SiapBulkBatch::STATUS_DELIVERED)->count(),
            'total_seats' => (int) SiapBulkBatch::sum('quantity'),
            'total_revenue' => (int) SiapBulkBatch::paid()->sum('total_amount'),
        ];

        $assessments = SiapAssessment::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'title', 'slug', 'normal_price']);

        return view('siap-v2.admin.bulk-batches', compact('batches', 'stats', 'assessments'));
    }

    /**
     * Detail batch beserta roster peserta.
     */
    public function show(SiapBulkBatch $batch): View
    {
        $batch->load(['items.assessment', 'creator', 'paidBy']);

        $assessments = SiapAssessment::where('is_active', true)
            ->orderBy('sort_order')
            ->get(['id', 'title', 'slug', 'normal_price']);

        return view('siap-v2.admin.bulk-batch-detail', compact('batch', 'assessments'));
    }

    /**
     * Buat batch baru beserta roster peserta.
     */
    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'school_name' => 'required|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:32',
            'price_per_seat_idr' => 'required|integer|min:0',
            'assessment_id' => 'nullable|integer|exists:siap_assessments,id',
            'roster' => 'required|string',
            'notes' => 'nullable|string|max:2000',
        ], [
            'roster.required' => 'Roster peserta wajib diisi.',
            'price_per_seat_idr.required' => 'Harga per kursi wajib diisi.',
        ]);

        $parsed = $this->resolveRoster(
            $data['roster'],
            isset($data['assessment_id']) ? (int) $data['assessment_id'] : null
        );

        if ($parsed['errors'] !== []) {
            return back()->withInput()->withErrors([
                'roster' => 'Roster tidak valid: '.implode(' ', $parsed['errors']),
            ]);
        }

        $batch = DB::transaction(function () use ($data, $parsed): SiapBulkBatch {
            $batch = SiapBulkBatch::create([
                'school_name' => $data['school_name'],
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'price_per_seat_idr' => (int) $data['price_per_seat_idr'],
                'notes' => $data['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            foreach ($parsed['items'] as $index => $item) {
                SiapBulkBatchItem::create([
                    'siap_bulk_batch_id' => $batch->id,
                    'participant_name' => $item['participant_name'],
                    'siap_assessment_id' => $item['siap_assessment_id'],
                    'sort_order' => $index + 1,
                ]);
            }

            $batch->recalculateTotals();

            return $batch;
        });

        AuditLog::log(
            AuditLog::ACTION_CREATE,
            SiapBulkBatch::class,
            $batch->id,
            null,
            [
                'school_name' => $batch->school_name,
                'quantity' => $batch->quantity,
                'total_amount' => $batch->total_amount,
            ],
            "Membuat batch bulk sekolah: {$batch->school_name} ({$batch->quantity} peserta)"
        );

        $duplicateNote = $parsed['duplicates'] > 0
            ? ' ('.$parsed['duplicates'].' nama duplikat diabaikan)'
            : '';

        return redirect()->route('admin.siap.bulk.show', $batch)
            ->with('success', "Batch untuk {$batch->school_name} berhasil dibuat dengan {$batch->quantity} peserta{$duplicateNote}. Konfirmasi pembayaran untuk membuat kode peserta.");
    }

    /**
     * Ubah harga / roster peserta (hanya selama batch belum dibayar).
     */
    public function update(Request $request, SiapBulkBatch $batch): RedirectResponse
    {
        if (! $batch->isEditable()) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'Batch yang sudah dibayar tidak dapat diubah. Hapus atau buat batch baru.');
        }

        $data = $request->validate([
            'school_name' => 'required|string|max:255',
            'contact_name' => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:32',
            'price_per_seat_idr' => 'required|integer|min:0',
            'assessment_id' => 'nullable|integer|exists:siap_assessments,id',
            'roster' => 'required|string',
            'notes' => 'nullable|string|max:2000',
        ], [
            'roster.required' => 'Roster peserta wajib diisi.',
        ]);

        $parsed = $this->resolveRoster(
            $data['roster'],
            isset($data['assessment_id']) ? (int) $data['assessment_id'] : null,
            $this->existingAssessmentMap($batch)
        );

        if ($parsed['errors'] !== []) {
            return back()->withInput()->withErrors([
                'roster' => 'Roster tidak valid: '.implode(' ', $parsed['errors']),
            ]);
        }

        $oldValues = [
            'school_name' => $batch->school_name,
            'price_per_seat_idr' => $batch->price_per_seat_idr,
            'quantity' => $batch->quantity,
        ];

        DB::transaction(function () use ($batch, $data, $parsed): void {
            $batch->update([
                'school_name' => $data['school_name'],
                'contact_name' => $data['contact_name'] ?? null,
                'contact_phone' => $data['contact_phone'] ?? null,
                'price_per_seat_idr' => (int) $data['price_per_seat_idr'],
                'notes' => $data['notes'] ?? null,
            ]);

            $batch->items()->delete();

            foreach ($parsed['items'] as $index => $item) {
                $batch->items()->create([
                    'participant_name' => $item['participant_name'],
                    'siap_assessment_id' => $item['siap_assessment_id'],
                    'sort_order' => $index + 1,
                ]);
            }

            $batch->recalculateTotals();
        });

        AuditLog::log(
            AuditLog::ACTION_UPDATE,
            SiapBulkBatch::class,
            $batch->id,
            $oldValues,
            [
                'school_name' => $batch->school_name,
                'price_per_seat_idr' => $batch->price_per_seat_idr,
                'quantity' => $batch->quantity,
            ],
            "Mengubah batch bulk sekolah: {$batch->school_name}"
        );

        $duplicateNote = $parsed['duplicates'] > 0
            ? ' ('.$parsed['duplicates'].' nama duplikat diabaikan)'
            : '';

        return redirect()->route('admin.siap.bulk.show', $batch)
            ->with('success', "Batch berhasil diperbarui dengan {$batch->quantity} peserta{$duplicateNote}.");
    }

    /**
     * Konfirmasi pembayaran batch: set lunas, buat kode unik & SiapOrder per peserta.
     */
    public function confirmPaid(SiapBulkBatch $batch): RedirectResponse
    {
        if ($batch->isPaid()) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'Batch ini sudah berstatus lunas.');
        }

        if ($batch->items()->count() === 0) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'Batch tidak memiliki peserta. Tambahkan roster terlebih dahulu.');
        }

        $confirmed = $this->bulkBatchService->issueCodes($batch, auth()->id());

        if ($confirmed === []) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'Batch ini sudah berstatus lunas.');
        }

        $batch->refresh();

        AuditLog::log(
            AuditLog::ACTION_VERIFY,
            SiapBulkBatch::class,
            $batch->id,
            ['status' => SiapBulkBatch::STATUS_PENDING_PAYMENT],
            [
                'status' => SiapBulkBatch::STATUS_PAID,
                'quantity' => $batch->quantity,
                'total_amount' => $batch->total_amount,
            ],
            "Mengonfirmasi pembayaran batch bulk sekolah: {$batch->school_name} ({$batch->quantity} kode dibuat)"
        );

        return redirect()->route('admin.siap.bulk.show', $batch)
            ->with('success', "Pembayaran dikonfirmasi. {$batch->quantity} kode peserta berhasil dibuat.");
    }

    /**
     * Unduh CSV daftar peserta beserta kode sekali pakai (Nama,Kode).
     */
    public function downloadCsv(SiapBulkBatch $batch): StreamedResponse|RedirectResponse
    {
        if (! $batch->isPaid()) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'CSV kode hanya dapat diunduh setelah pembayaran batch dikonfirmasi lunas.');
        }

        $batch->load('items');

        $previousStatus = $batch->status;
        $previousDownloadedAt = $batch->csv_downloaded_at?->toIso8601String();

        $batch->update([
            'csv_downloaded_at' => now(),
            'status' => SiapBulkBatch::STATUS_DELIVERED,
        ]);

        AuditLog::log(
            AuditLog::ACTION_UPDATE,
            SiapBulkBatch::class,
            $batch->id,
            [
                'status' => $previousStatus,
                'csv_downloaded_at' => $previousDownloadedAt,
            ],
            [
                'status' => SiapBulkBatch::STATUS_DELIVERED,
                'csv_downloaded_at' => $batch->csv_downloaded_at?->toIso8601String(),
            ],
            "Mengunduh CSV kode batch bulk sekolah: {$batch->school_name}"
        );

        $filename = 'kode-siap-'.Str::slug($batch->school_name).'-batch-'.$batch->id.'.csv';

        return response()->streamDownload(function () use ($batch): void {
            $output = fopen('php://output', 'w');
            fwrite($output, "\xEF\xBB\xBF");

            fputcsv($output, ['Nama', 'Kode']);

            foreach ($batch->items as $item) {
                fputcsv($output, [
                    $item->participant_name,
                    $item->code ?? '',
                ]);
            }

            fclose($output);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Hapus batch (hanya selama batch belum dibayar).
     */
    public function destroy(SiapBulkBatch $batch): RedirectResponse
    {
        if (! $batch->isEditable()) {
            return redirect()->route('admin.siap.bulk.show', $batch)
                ->with('error', 'Batch yang sudah dibayar tidak dapat dihapus.');
        }

        $batchId = $batch->id;
        $schoolName = $batch->school_name;
        $quantity = $batch->quantity;

        $batch->delete();

        AuditLog::log(
            AuditLog::ACTION_DELETE,
            SiapBulkBatch::class,
            $batchId,
            [
                'school_name' => $schoolName,
                'quantity' => $quantity,
            ],
            null,
            "Menghapus batch bulk sekolah: {$schoolName}"
        );

        return redirect()->route('admin.siap.bulk.index')
            ->with('success', "Batch {$schoolName} berhasil dihapus.");
    }

    /**
     * Parse roster peserta menjadi daftar item siap simpan.
     *
     * Nama peserta boleh ditulis bebas: satu per baris, dipisah koma, atau
     * ditempel apa adanya dari WhatsApp ("1. Budi 2. Dewi"). Penomoran otomatis
     * dibuang, dan ID asesmen diambil dari select "Asesmen" (atau ditulis per
     * nama dengan format `Nama | id_asesmen` untuk batch gabungan).
     *
     * @param  array<string, int>  $existingAssessments  Peta nama peserta lama => id asesmen.
     * @return array{items: array<int, array{participant_name: string, siap_assessment_id: int}>, errors: array<int, string>, duplicates: int}
     */
    private function resolveRoster(string $roster, ?int $defaultAssessmentId, array $existingAssessments = []): array
    {
        $validAssessmentIds = SiapAssessment::pluck('id')->flip()->all();

        $parsed = $this->rosterParser->parse($roster, $defaultAssessmentId, $validAssessmentIds);

        $errors = $parsed['errors'];
        $items = [];
        $unresolved = 0;

        foreach ($parsed['items'] as $item) {
            $assessmentId = $item['assessment_id'];

            if ($assessmentId === null) {
                $key = mb_strtolower($item['participant_name'], 'UTF-8');
                $assessmentId = $existingAssessments[$key] ?? null;
            }

            if ($assessmentId === null) {
                $unresolved++;

                continue;
            }

            $items[] = [
                'participant_name' => $item['participant_name'],
                'siap_assessment_id' => $assessmentId,
            ];
        }

        if ($unresolved > 0 && $unresolved === count($parsed['items'])) {
            $errors[] = 'Pilih asesmen pada field "Asesmen" di atas, atau tulis `Nama | id_asesmen` untuk tiap peserta.';
        } elseif ($unresolved > 0) {
            $errors[] = "{$unresolved} peserta belum memiliki asesmen. Pilih asesmen di atas atau tulis `Nama | id_asesmen` untuk peserta tersebut.";
        }

        if ($items === [] && $errors === []) {
            $errors[] = 'Roster peserta kosong.';
        }

        return [
            'items' => $items,
            'errors' => $errors,
            'duplicates' => $parsed['duplicates'],
        ];
    }

    /**
     * Peta nama peserta lama => id asesmen (untuk mempertahankan asesmen peserta
     * saat roster diperbarui tanpa memilih asesmen baru).
     *
     * @return array<string, int>
     */
    private function existingAssessmentMap(SiapBulkBatch $batch): array
    {
        return $batch->items()
            ->get(['participant_name', 'siap_assessment_id'])
            ->filter(fn (SiapBulkBatchItem $item): bool => $item->siap_assessment_id !== null)
            ->mapWithKeys(fn (SiapBulkBatchItem $item): array => [
                mb_strtolower($item->participant_name, 'UTF-8') => (int) $item->siap_assessment_id,
            ])
            ->all();
    }
}
