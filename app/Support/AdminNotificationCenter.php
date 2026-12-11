<?php

namespace App\Support;

use App\Models\AdminNotificationRead;
use App\Models\HppSignature;
use App\Models\InitialWork;
use App\Models\InitialWorkSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\PurchaseOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class AdminNotificationCenter
{
    private const RECENT_DAYS = 7;

    /** @var array<int, Collection<int, string>> */
    private array $readKeysCache = [];

    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function informationNotifications(?User $user, int $limit = 5): Collection
    {
        if (! $user?->isAdmin()) {
            return collect();
        }

        $sourceLimit = max($limit * 4, 20);

        return self::allNotifications($user, $sourceLimit)
            ->reject(fn (array $notification): bool => $this->isRead($notification, $user))
            ->sortByDesc('signed_at')
            ->values()
            ->take($limit);
    }

    public function unreadInformationCount(?User $user): int
    {
        if (! $user?->isAdmin()) {
            return 0;
        }

        return $this->unreadInformationKeys($user)->count();
    }

    /**
     * @return Collection<int, string>
     */
    public function unreadInformationKeys(?User $user): Collection
    {
        if (! $user?->isAdmin()) {
            return collect();
        }

        // Only identities are needed for the count/read-all, not signatures,
        // document relations, formatted messages, or URLs.
        $keys = collect();

        foreach ([
            [AdminMenuRegistry::MENU_CREATE_HPP, HppSignature::class, 'hpp-signature:'],
            [AdminMenuRegistry::MENU_ORDER_JASA, InitialWorkSignature::class, 'initial-work-signature:'],
            [AdminMenuRegistry::MENU_LHPP_BAST, LhppBastSignature::class, 'bast-signature:'],
        ] as [$menu, $model, $prefix]) {
            if (AdminMenuRegistry::canAccess($user, $menu)) {
                $keys = $keys->merge(self::signedQuery($model)->pluck('id')
                    ->map(fn ($id): string => $prefix.$id));
            }
        }

        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_LHPP_BAST)) {
            $keys = $keys->merge(
                self::pkmManualBastQuery()
                    ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
                    ->get(['id', 'updated_at'])
                    ->map(fn (LhppBast $bast): string => 'bast-manual-actual:'.$bast->id.':'.($bast->updated_at?->timestamp ?? 0))
            );
        }

        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_ORDER_JASA)) {
            foreach ([
                [self::pkmPurchaseOrderProgressQuery(), 'pkm-po-progress:'],
                [self::pkmInitialWorkProgressQuery(), 'pkm-initial-work-progress:'],
            ] as [$query, $prefix]) {
                $keys = $keys->merge($query
                    ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
                    ->get(['id', 'updated_at'])
                    ->map(fn ($record): string => $prefix.$record->id.':'.($record->updated_at?->timestamp ?? 0)));
            }
        }

        return $keys->diff($this->readKeysForUser($user))->unique()->values();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function allNotifications(User $user, ?int $limit = null): Collection
    {
        $notifications = collect();

        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_CREATE_HPP)) {
            $notifications = $notifications->merge(self::hppSignedNotifications($limit));
        }
        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_LHPP_BAST)) {
            $keys = $keys->merge(
                self::pkmManualBastQuery()
                    ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
                    ->get(['id', 'updated_at'])
                    ->map(fn (LhppBast $bast): string => 'bast-manual-actual:'.$bast->id.':'.($bast->updated_at?->timestamp ?? 0))
            );
        }

        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_ORDER_JASA)) {
            $notifications = $notifications->merge(self::initialWorkSignedNotifications($limit));
        }
        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_LHPP_BAST)) {
            $notifications = $notifications
                ->merge(self::bastSignedNotifications($limit))
                ->merge(self::pkmManualBastNotifications($limit));
        }
        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_LHPP_BAST)) {
            $keys = $keys->merge(
                self::pkmManualBastQuery()
                    ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
                    ->get(['id', 'updated_at'])
                    ->map(fn (LhppBast $bast): string => 'bast-manual-actual:'.$bast->id.':'.($bast->updated_at?->timestamp ?? 0))
            );
        }

        if (AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_ORDER_JASA)) {
            $notifications = $notifications
                ->merge(self::pkmPurchaseOrderProgressNotifications($limit))
                ->merge(self::pkmInitialWorkProgressNotifications($limit));
        }

        return $notifications;
    }

    private function isRead(array $notification, User $user): bool
    {
        if (! isset($notification['key'])) {
            return false;
        }

        return $this->readKeysForUser($user)->contains($notification['key']);
    }

    /**
     * @return Collection<int, string>
     */
    private function readKeysForUser(User $user): Collection
    {
        if (isset($this->readKeysCache[$user->id])) {
            return $this->readKeysCache[$user->id];
        }

        if (! Schema::hasTable('admin_notification_reads')) {
            return $this->readKeysCache[$user->id] = collect();
        }

        return $this->readKeysCache[$user->id] ??= AdminNotificationRead::query()
            ->where('user_id', $user->id)
            ->pluck('notification_key');
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function hppSignedNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::signedQuery(HppSignature::class)
            ->with('hpp:id,nomor_order,nama_pekerjaan')
            ->latest('signed_at'), $limit)
            ->get()
            ->map(fn (HppSignature $signature): array => [
                'key' => 'hpp-signature:'.$signature->id,
                'menu_key' => AdminMenuRegistry::MENU_CREATE_HPP,
                'type' => 'HPP',
                'icon' => 'file-signature',
                'tone' => 'blue',
                'title' => 'HPP ditandatangani',
                'message' => sprintf(
                    'Order %s HPP telah ditandatangani oleh %s.',
                    $signature->hpp?->nomor_order ?: '-',
                    $signature->signer_name_snapshot ?: 'Approver',
                ),
                'meta' => $signature->role_label,
                'signed_at' => $signature->signed_at,
                'url' => route('admin.hpp.index', [
                    'tab' => HppIndexTabs::IN_APPROVAL,
                    'search' => $signature->hpp?->nomor_order,
                ]),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function initialWorkSignedNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::signedQuery(InitialWorkSignature::class)
            ->with('initialWork:id,order_id,nomor_order,nomor_initial_work,nama_pekerjaan')
            ->latest('signed_at'), $limit)
            ->get()
            ->map(fn (InitialWorkSignature $signature): array => [
                'key' => 'initial-work-signature:'.$signature->id,
                'menu_key' => AdminMenuRegistry::MENU_ORDER_JASA,
                'type' => 'Initial Work',
                'icon' => 'clipboard-pen-line',
                'tone' => 'amber',
                'title' => 'Initial Work ditandatangani',
                'message' => sprintf(
                    'Order %s Initial Work telah ditandatangani oleh %s.',
                    $signature->initialWork?->nomor_order ?: '-',
                    $signature->signer_name ?: 'Approver',
                ),
                'meta' => $signature->role_label,
                'signed_at' => $signature->signed_at,
                'url' => route('admin.orders.index', ['search' => $signature->initialWork?->nomor_order]),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function bastSignedNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::signedQuery(LhppBastSignature::class)
            ->with([
                'lhppBast:id,nomor_order,termin_type,deskripsi_pekerjaan',
                'lhppBast.garansi:id,lhpp_bast_id,garansi_months',
            ])
            ->latest('signed_at'), $limit)
            ->get()
            ->map(fn (LhppBastSignature $signature): array => [
                'key' => 'bast-signature:'.$signature->id,
                'menu_key' => AdminMenuRegistry::MENU_LHPP_BAST,
                'type' => 'BAST',
                'icon' => 'file-badge',
                'tone' => 'emerald',
                'title' => 'BAST ditandatangani',
                'message' => sprintf(
                    'Order %s %s telah ditandatangani oleh %s.',
                    $signature->lhppBast?->nomor_order ?: '-',
                    BastDisplayLabel::bastLabel(
                        $signature->lhppBast?->termin_type ?: 'termin_1',
                        $signature->lhppBast?->garansi?->garansi_months,
                        false,
                    ),
                    $signature->signer_name_snapshot ?: 'Approver',
                ),
                'meta' => $signature->role_label,
                'signed_at' => $signature->signed_at,
                'url' => route('admin.lhpp.index', [
                    'tab' => BastIndexTabs::TAB_IN_PROGRESS,
                    'search' => $signature->lhppBast?->nomor_order,
                ]),
            ]);
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function pkmManualBastNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::pkmManualBastQuery()
            ->with('hpp:id,total_keseluruhan')
            ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('updated_at'), $limit)
            ->get(['id', 'hpp_id', 'nomor_order', 'deskripsi_pekerjaan', 'nilai_hpp', 'total_aktual_biaya', 'updated_at'])
            ->map(function (LhppBast $bast): array {
                $actual = (float) ($bast->total_aktual_biaya ?? 0);
                $rawHpp = $bast->nilai_hpp ?? $bast->hpp?->total_keseluruhan;
                $hppAmount = $rawHpp !== null ? (float) $rawHpp : null;
                $actualCents = (int) round($actual * 100);
                $hppCents = $hppAmount !== null ? (int) round($hppAmount * 100) : null;
                $diffCents = $hppCents !== null ? ($actualCents - $hppCents) : null;
                $isOverHpp = $diffCents !== null && $diffCents > 0;
                $actualFormatted = 'Rp'.number_format(round($actual), 0, ',', '.');

                if ($hppAmount !== null) {
                    $hppFormatted = 'Rp'.number_format(round($hppAmount), 0, ',', '.');
                    $diffRounded = (int) round(abs($actual - $hppAmount));
                    $diffFormatted = 'Rp'.number_format($diffRounded, 0, ',', '.');

                    $comparisonText = match (true) {
                        $diffCents > 0 => sprintf('Aktual %s melebihi HPP %s (+%s)', $actualFormatted, $hppFormatted, $diffFormatted),
                        $diffCents < 0 => sprintf('Aktual %s di bawah HPP %s (-%s)', $actualFormatted, $hppFormatted, $diffFormatted),
                        default => sprintf('Aktual %s (sama dengan nilai HPP)', $actualFormatted),
                    };
                } else {
                    $comparisonText = sprintf('Aktual %s', $actualFormatted);
                }

                return [
                    'key' => 'bast-manual-actual:'.$bast->id.':'.($bast->updated_at?->timestamp ?? 0),
                    'menu_key' => AdminMenuRegistry::MENU_LHPP_BAST,
                    'type' => 'BAST · Input Manual',
                    'icon' => 'clipboard-check',
                    'tone' => $isOverHpp ? 'rose' : 'amber',
                    'title' => $isOverHpp ? 'BAST input manual melebihi HPP' : 'BAST input aktual manual',
                    'message' => sprintf(
                        'PKM mengirim BAST input manual order %s (%s). Periksa sebelum approve QC.',
                        $bast->nomor_order ?: '-',
                        $comparisonText,
                    ),
                    'meta' => $bast->deskripsi_pekerjaan ?: 'Menunggu QC Admin',
                    'signed_at' => $bast->updated_at,
                    'url' => route('admin.lhpp.index', [
                        'tab' => BastIndexTabs::TAB_ACTION,
                        'search' => $bast->nomor_order,
                    ]),
                ];
            });
    }

    private static function pkmManualBastQuery(): Builder
    {
        return LhppBast::query()
            ->where('termin_type', 'termin_1')
            ->where('item_source', LhppBast::ITEM_SOURCE_MANUAL)
            ->where(function (Builder $query): void {
                $query
                    ->whereNull('quality_control_status')
                    ->orWhere('quality_control_status', 'pending');
            })
            ->whereDoesntHave('signatures', function (Builder $signatureQuery): void {
                $signatureQuery->whereIn('status', LhppBast::approvalStartedSignatureStatuses());
            });
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function pkmPurchaseOrderProgressNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::pkmPurchaseOrderProgressQuery()
            ->with('order:id,nomor_order,nama_pekerjaan')
            ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('updated_at'), $limit)
            ->get()
            ->map(fn (PurchaseOrder $purchaseOrder): array => self::mapPkmProgressNotification(
                key: 'pkm-po-progress:'.$purchaseOrder->id.':'.($purchaseOrder->updated_at?->timestamp ?? 0),
                menuKey: AdminMenuRegistry::MENU_ORDER_JASA,
                nomorOrder: $purchaseOrder->order?->nomor_order ?: '-',
                sourceLabel: 'PO',
                progress: (int) ($purchaseOrder->progress_pekerjaan ?? 0),
                targetDate: $purchaseOrder->target_penyelesaian,
                updatedAt: $purchaseOrder->updated_at,
                url: route('admin.orders.index', ['search' => $purchaseOrder->order?->nomor_order]),
            ));
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private static function pkmInitialWorkProgressNotifications(?int $limit): Collection
    {
        return self::limitQuery(self::pkmInitialWorkProgressQuery()
            ->where('updated_at', '>=', now()->subDays(self::RECENT_DAYS))
            ->latest('updated_at'), $limit)
            ->get()
            ->map(fn (InitialWork $initialWork): array => self::mapPkmProgressNotification(
                key: 'pkm-initial-work-progress:'.$initialWork->id.':'.($initialWork->updated_at?->timestamp ?? 0),
                menuKey: AdminMenuRegistry::MENU_ORDER_JASA,
                nomorOrder: $initialWork->nomor_order ?: '-',
                sourceLabel: 'Initial Work',
                progress: (int) ($initialWork->progress_pekerjaan ?? 0),
                targetDate: $initialWork->target_penyelesaian,
                updatedAt: $initialWork->updated_at,
                url: route('admin.orders.index', ['search' => $initialWork->nomor_order]),
            ));
    }

    private static function pkmPurchaseOrderProgressQuery()
    {
        return PurchaseOrder::query()
            ->where(function ($query): void {
                $query
                    ->whereNull('progress_pekerjaan')
                    ->orWhere('progress_pekerjaan', '<', 100);
            })
            ->where(function ($query): void {
                $query
                    ->where('progress_pekerjaan', '>=', 11)
                    ->orWhereNotNull('tanggal_selesai_pekerjaan')
                    ->orWhere(function ($targetQuery): void {
                        $targetQuery
                            ->whereNotNull('target_penyelesaian')
                            ->whereHas('updater', fn ($userQuery) => $userQuery->where('role', User::ROLE_PKM));
                    });
            });
    }

    private static function pkmInitialWorkProgressQuery()
    {
        return InitialWork::query()
            ->where(function ($query): void {
                $query
                    ->whereNull('progress_pekerjaan')
                    ->orWhere('progress_pekerjaan', '<', 100);
            })
            ->where(function ($query): void {
                $query
                    ->where('progress_pekerjaan', '>=', 11)
                    ->orWhereNotNull('target_penyelesaian')
                    ->orWhereNotNull('tanggal_selesai_pekerjaan');
            });
    }

    private static function mapPkmProgressNotification(
        string $key,
        string $menuKey,
        string $nomorOrder,
        string $sourceLabel,
        int $progress,
        mixed $targetDate,
        mixed $updatedAt,
        string $url,
    ): array {
        $targetLabel = $targetDate ? $targetDate->format('d/m/Y') : null;

        $message = match (true) {
            $progress >= 100 => sprintf(
                'PKM menyelesaikan pekerjaan order %s pada progress 100%%. Order sudah bisa diset garansi.',
                $nomorOrder,
            ),
            $progress >= 11 => sprintf(
                'PKM sudah start pekerjaan order %s dengan progress %s%%.',
                $nomorOrder,
                $progress,
            ),
            $targetLabel !== null => sprintf(
                'PKM set tanggal penyelesaian order %s ke %s.',
                $nomorOrder,
                $targetLabel,
            ),
            default => sprintf('PKM memperbarui pekerjaan order %s.', $nomorOrder),
        };

        if ($targetLabel && $progress >= 11 && $progress < 100) {
            $message .= ' Target selesai '.$targetLabel.'.';
        }

        return [
            'key' => $key,
            'menu_key' => $menuKey,
            'type' => 'PKM',
            'icon' => 'activity',
            'tone' => 'amber',
            'title' => 'Progress PKM diperbarui',
            'message' => $message,
            'meta' => $sourceLabel,
            'signed_at' => $updatedAt,
            'url' => $url,
        ];
    }

    private static function signedQuery(string $model): Builder
    {
        return $model::query()
            ->where('status', $model::STATUS_SIGNED)
            ->whereNotNull('signed_at')
            ->where('signed_at', '>=', now()->subDays(self::RECENT_DAYS));
    }

    private static function limitQuery($query, ?int $limit)
    {
        return $limit === null ? $query : $query->limit($limit);
    }
}
