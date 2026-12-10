<?php

namespace App\Services\Siap;

use App\Models\SiapParticipant;
use Illuminate\Validation\ValidationException;

class SiapParticipantAuthService
{
    public const SESSION_KEY = 'siap_b2b_participant_id';

    public function generateActivationCode(): string
    {
        $year = now()->format('Y');
        do {
            $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
            $code = "SIAP-{$year}-{$suffix}";
        } while (SiapParticipant::where('activation_code', $code)->exists());

        return $code;
    }

    public function loginByCode(string $rawCode, ?string $ip = null): SiapParticipant
    {
        $normalized = strtoupper(trim($rawCode));
        if ($normalized === '') {
            throw ValidationException::withMessages([
                'activation_code' => 'Masukkan kode aktivasi untuk melanjutkan.',
            ]);
        }

        $participant = SiapParticipant::whereRaw('UPPER(activation_code) = ?', [$normalized])->first();

        if (! $participant) {
            throw ValidationException::withMessages([
                'activation_code' => 'Kode aktivasi tidak ditemukan. Periksa kembali kode dari mitra Anda.',
            ]);
        }

        if ($participant->isExpired()) {
            throw ValidationException::withMessages([
                'activation_code' => 'Kode aktivasi telah kedaluwarsa. Hubungi mitra penyelenggara untuk perpanjangan.',
            ]);
        }

        if ($participant->status === SiapParticipant::STATUS_INVITED) {
            $participant->update(['status' => SiapParticipant::STATUS_ACTIVE]);
        }

        session([self::SESSION_KEY => $participant->id]);

        if ($ip !== null) {
            $participant->sessionParticipants()
                ->whereNull('access_ip')
                ->update(['access_ip' => $ip]);
        }

        return $participant;
    }

    public function currentParticipant(): ?SiapParticipant
    {
        $id = session(self::SESSION_KEY);
        if (! $id) {
            return null;
        }

        return SiapParticipant::with('partner')->find((int) $id);
    }

    public function logout(): void
    {
        session()->forget(self::SESSION_KEY);
    }
}
