<?php

namespace App\Services\Siap;

use App\Models\SiapAttempt;
use App\Models\SiapParticipant;
use App\Models\SiapPartner;
use App\Models\SiapSession;
use App\Models\SiapTokenTransaction;
use App\Models\SiapWallet;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;

class SiapPartnerTreeService
{
    public function createPartner(array $data, ?SiapPartner $parent = null, ?User $actor = null): SiapPartner
    {
        $type = $data['type'] ?? SiapPartner::TYPE_TEACHER;
        if (! in_array($type, [SiapPartner::TYPE_DISTRIBUTOR, SiapPartner::TYPE_TEACHER], true)) {
            throw new InvalidArgumentException('Tipe mitra tidak valid.');
        }

        if ($parent && ! $parent->isDistributor()) {
            throw new InvalidArgumentException('Hanya Distributor yang dapat memiliki sub-mitra atau teacher.');
        }

        return DB::transaction(function () use ($data, $parent, $type, $actor): SiapPartner {
            $role = $type === SiapPartner::TYPE_DISTRIBUTOR ? 'siap_distributor' : 'siap_teacher';

            $user = User::create([
                'name' => $data['pic_name'],
                'email' => strtolower(trim((string) $data['email'])),
                'password' => Hash::make((string) ($data['password'] ?? Str::random(16))),
                'role' => $role,
                'phone' => $data['phone'] ?? null,
                'email_verified_at' => now(),
            ]);

            $prefix = $type === SiapPartner::TYPE_DISTRIBUTOR ? 'DIST' : 'TCH';
            $code = $data['code'] ?? $this->generateUniqueCode($prefix);

            $partner = SiapPartner::create([
                'user_id' => $user->id,
                'parent_id' => $parent?->id,
                'path' => '/0/',
                'depth' => $parent ? $parent->depth + 1 : 0,
                'type' => $type,
                'code' => $code,
                'organization_name' => $data['organization_name'],
                'organization_type' => $data['organization_type'] ?? ($type === SiapPartner::TYPE_DISTRIBUTOR ? 'distributor' : 'school'),
                'pic_name' => $data['pic_name'],
                'phone' => $data['phone'] ?? null,
                'city' => $data['city'] ?? null,
                'address' => $data['address'] ?? null,
                'verification_status' => $data['verification_status'] ?? SiapPartner::STATUS_VERIFIED,
                'can_view_child_results' => (bool) ($data['can_view_child_results'] ?? false),
                'mou_expires_at' => $data['mou_expires_at'] ?? null,
                'metadata' => $data['metadata'] ?? null,
            ]);

            $path = $parent ? $parent->path.$partner->id.'/' : '/'.$partner->id.'/';
            $partner->update(['path' => $path]);

            SiapWallet::create([
                'siap_partner_id' => $partner->id,
                'available_tokens' => 0,
                'reserved_tokens' => 0,
                'lifetime_purchased_tokens' => 0,
                'lifetime_consumed_tokens' => 0,
            ]);

            $initialTokens = (int) ($data['initial_tokens'] ?? 0);
            if ($initialTokens > 0) {
                app(SiapWalletService::class)->creditTokens(
                    $partner,
                    $initialTokens,
                    SiapTokenTransaction::TYPE_ADMIN_GRANT,
                    [
                        'created_by' => $actor?->id,
                        'notes' => 'Alokasi token awal pembuatan akun mitra',
                    ]
                );
            }

            return $partner->fresh(['user', 'wallet', 'parent']);
        });
    }

    public function movePartner(SiapPartner $partner, ?SiapPartner $newParent): SiapPartner
    {
        if ($newParent) {
            if ($newParent->id === $partner->id) {
                throw new InvalidArgumentException('Mitra tidak dapat menjadi induk dari dirinya sendiri.');
            }
            if (! $newParent->isDistributor()) {
                throw new InvalidArgumentException('Induk harus berupa akun Distributor.');
            }
            if (str_starts_with($newParent->path, $partner->path)) {
                throw new InvalidArgumentException('Pemindahan ini akan membuat siklus hierarki.');
            }
        }

        return DB::transaction(function () use ($partner, $newParent): SiapPartner {
            $oldPath = $partner->path;
            $oldDepth = $partner->depth;
            $newDepth = $newParent ? $newParent->depth + 1 : 0;
            $newPath = $newParent ? $newParent->path.$partner->id.'/' : '/'.$partner->id.'/';

            $descendants = SiapPartner::where('path', 'like', $oldPath.'%')
                ->where('id', '!=', $partner->id)
                ->orderBy('depth')
                ->get();

            $partner->update([
                'parent_id' => $newParent?->id,
                'path' => $newPath,
                'depth' => $newDepth,
            ]);

            $depthDiff = $newDepth - $oldDepth;
            foreach ($descendants as $child) {
                $updatedPath = $newPath.substr($child->path, strlen($oldPath));
                $child->update([
                    'path' => $updatedPath,
                    'depth' => max(0, $child->depth + $depthDiff),
                ]);
            }

            return $partner->fresh();
        });
    }

    public function descendantQuery(?SiapPartner $root, bool $includeSelf = true): Builder
    {
        $query = SiapPartner::query();
        if ($root !== null) {
            $query->descendantsOf($root, $includeSelf);
        }

        return $query;
    }

    public function isWithinSubtree(SiapPartner $ancestor, SiapPartner $candidate, bool $includeSelf = true): bool
    {
        if (! $includeSelf && $ancestor->id === $candidate->id) {
            return false;
        }

        return str_starts_with($candidate->path, $ancestor->path);
    }

    /**
     * @return array{
     *   total_partners: int,
     *   total_distributors: int,
     *   total_teachers: int,
     *   total_participants: int,
     *   active_sessions: int,
     *   completed_attempts: int,
     *   total_available_tokens: int,
     *   total_consumed_tokens: int
     * }
     */
    public function getOverviewStats(?SiapPartner $root = null): array
    {
        $partnerIds = $this->descendantQuery($root, $root === null || true)->pluck('id');

        $distributorsCount = $this->descendantQuery($root, false)
            ->where('type', SiapPartner::TYPE_DISTRIBUTOR)
            ->count();

        $teachersCount = $this->descendantQuery($root, $root?->isTeacher() ?? false)
            ->where('type', SiapPartner::TYPE_TEACHER)
            ->count();

        $totalParticipants = SiapParticipant::whereIn('siap_partner_id', $partnerIds)->count();
        $activeSessions = SiapSession::whereIn('siap_partner_id', $partnerIds)
            ->where('status', SiapSession::STATUS_ACTIVE)
            ->count();
        $completedAttempts = SiapAttempt::whereIn('siap_partner_id', $partnerIds)
            ->where('status', SiapAttempt::STATUS_COMPLETED)
            ->count();

        $walletAgg = SiapWallet::whereIn('siap_partner_id', $partnerIds)
            ->selectRaw('COALESCE(SUM(available_tokens), 0) as avail, COALESCE(SUM(lifetime_consumed_tokens), 0) as consumed')
            ->first();

        return [
            'total_partners' => $partnerIds->count(),
            'total_distributors' => $distributorsCount,
            'total_teachers' => $teachersCount,
            'total_participants' => $totalParticipants,
            'active_sessions' => $activeSessions,
            'completed_attempts' => $completedAttempts,
            'total_available_tokens' => (int) ($walletAgg->avail ?? 0),
            'total_consumed_tokens' => (int) ($walletAgg->consumed ?? 0),
        ];
    }

    private function generateUniqueCode(string $prefix): string
    {
        do {
            $code = sprintf('%s-%04d', $prefix, random_int(100, 9999));
        } while (SiapPartner::where('code', $code)->exists());

        return $code;
    }
}
