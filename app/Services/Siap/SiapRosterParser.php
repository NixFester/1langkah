<?php

namespace App\Services\Siap;

/**
 * Parser input roster peserta batch bulk sekolah SIAP.
 *
 * Roster sering dikirim admin lewat WhatsApp dalam bentuk bebas, misalnya:
 *
 * ```
 * 1. Budi Santoso
 * 2. Sari Dewi
 * ```
 * atau `Budi Santoso, Sari Dewi` dalam satu baris. Parser ini membersihkan
 * penomoran otomatis tersebut, memisahkan nama berdasarkan koma/baris baru,
 * dan tetap mendukung format lama `Nama | id_asesmen` untuk batch yang
 * menggabungkan beberapa asesmen.
 */
class SiapRosterParser
{
    /**
     * Pemisah antar nama di dalam satu baris (koma, titik koma, tab).
     */
    private const NAME_DELIMITERS = '/[;,\t]+/u';

    /**
     * Awalan penomoran/baris daftar yang harus dibuang dari nama.
     *
     * Menutup gaya WhatsApp ("1. Budi", "2) Budi", "(3) Budi", "4 - Budi")
     * dan bullet daftar ("- Budi", "* Budi", "• Budi").
     */
    private const LIST_PREFIX_PATTERN = '/^(?:\(\d{1,3}\)|\d{1,3}\s*[.)\-–—:]|[-*•·–—])\s*/u';

    /**
     * Penanda singkatan gelar (S.Pd., S.Kom., M.Pd.) di dalam segmen nama.
     */
    private const ABBREVIATION_PATTERN = '/[A-Za-z]\.[A-Za-z]/u';

    /**
     * Parse roster mentah menjadi daftar peserta.
     *
     * @param  string  $roster  Isi textarea roster.
     * @param  int|null  $defaultAssessmentId  Asesmen yang dipakai bila nama tidak menyertakan ID.
     * @param  array<int, int>  $validAssessmentIds  Daftar ID asesmen yang valid (id => id).
     * @return array{
     *     items: array<int, array{sequence: int, participant_name: string, assessment_id: int|null}>,
     *     errors: array<int, string>,
     *     duplicates: int
     * }
     */
    public function parse(string $roster, ?int $defaultAssessmentId, array $validAssessmentIds): array
    {
        $items = [];
        $errors = [];
        $duplicates = 0;
        $seenNames = [];

        $lines = preg_split('/\r\n|\r|\n/', $roster) ?: [];

        foreach ($lines as $index => $line) {
            $line = trim($line);

            if ($line === '') {
                continue;
            }

            $lineNumber = $index + 1;
            $explicitAssessmentId = null;

            if (str_contains($line, '|')) {
                [$namePart, $idPart] = array_map('trim', explode('|', $line, 2));

                if ($idPart === '' || ! ctype_digit($idPart)) {
                    $errors[] = "Baris {$lineNumber}: ID asesmen setelah tanda `|` harus berupa angka.";

                    continue;
                }

                $explicitAssessmentId = (int) $idPart;

                if (! array_key_exists($explicitAssessmentId, $validAssessmentIds)) {
                    $errors[] = "Baris {$lineNumber}: asesmen #{$explicitAssessmentId} tidak ditemukan.";

                    continue;
                }

                $line = $namePart;
            }

            foreach ($this->splitNames($line) as $rawName) {
                $name = $this->cleanName($rawName);

                if ($name === '') {
                    continue;
                }

                $key = mb_strtolower($name, 'UTF-8');

                if (isset($seenNames[$key])) {
                    $duplicates++;

                    continue;
                }

                $seenNames[$key] = true;

                $items[] = [
                    'sequence' => count($items) + 1,
                    'participant_name' => $name,
                    'assessment_id' => $explicitAssessmentId ?? $defaultAssessmentId,
                ];
            }
        }

        if ($items === [] && $errors === []) {
            $errors[] = 'Roster peserta kosong. Tambahkan minimal satu nama peserta.';
        }

        return [
            'items' => $items,
            'errors' => $errors,
            'duplicates' => $duplicates,
        ];
    }

    /**
     * Pisahkan satu baris roster menjadi kandidat nama peserta.
     *
     * Baris dipisah lagi bila memuat penomoran berurutan ("1. Budi 2. Dewi"),
     * kemudian setiap potongan dipisah berdasarkan koma/titik koma/tab —
     * kecuali baris tersebut memuat singkatan gelar seperti "S.Pd.".
     *
     * @return array<int, string>
     */
    private function splitNames(string $line): array
    {
        $chunks = preg_split('/\s+(?=\d{1,3}\s*[.)]\s*\S)/u', $line) ?: [$line];
        $names = [];

        foreach ($chunks as $chunk) {
            $chunk = trim($chunk);

            if ($chunk === '') {
                continue;
            }

            $segments = preg_split(self::NAME_DELIMITERS, $chunk) ?: [$chunk];
            $segments = array_values(array_filter(
                array_map('trim', $segments),
                static fn (string $segment): bool => $segment !== ''
            ));

            if ($segments === []) {
                continue;
            }

            if ($this->containsAbbreviation($segments)) {
                $names[] = $chunk;

                continue;
            }

            foreach ($segments as $segment) {
                $names[] = $segment;
            }
        }

        return $names;
    }

    /**
     * Apakah salah satu segmen memuat singkatan gelar (mis. "S.Pd.").
     *
     * @param  array<int, string>  $segments
     */
    private function containsAbbreviation(array $segments): bool
    {
        foreach ($segments as $segment) {
            if (preg_match(self::ABBREVIATION_PATTERN, $segment) === 1) {
                return true;
            }
        }

        return false;
    }

    /**
     * Bersihkan satu nama: buang penomoran daftar, rapikan spasi, buang tanda koma di akhir.
     */
    private function cleanName(string $name): string
    {
        $name = trim($name);
        $name = (string) preg_replace(self::LIST_PREFIX_PATTERN, '', $name);
        $name = (string) preg_replace('/\s+/u', ' ', $name);
        $name = rtrim($name, " \t\n\r\0\x0B,;");

        return trim($name);
    }
}
