<?php

namespace App\Jobs\Approvals;

use App\Models\Hpp;
use App\Models\HppSignature;
use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Services\Approvals\ApprovalNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendBulkApprovalReminderJob implements ShouldQueue
{
    use Queueable;

    public const TYPE_HPP = 'hpp';

    public const TYPE_BAST = 'bast';

    public int $tries = 3;

    /**
     * @var list<int>
     */
    public array $backoff = [30, 120, 300];

    public int $timeout = 60;

    public function __construct(
        public readonly string $documentType,
        public readonly int $signatureId,
    ) {}

    public function handle(ApprovalNotificationService $notificationService): void
    {
        if ($this->documentType === self::TYPE_HPP) {
            $this->handleHpp($notificationService);

            return;
        }

        if ($this->documentType === self::TYPE_BAST) {
            $this->handleBast($notificationService);
        }
    }

    private function handleHpp(ApprovalNotificationService $notificationService): void
    {
        $signature = HppSignature::query()
            ->with(['signer', 'hpp'])
            ->find($this->signatureId);

        if (! $signature
            || ! $signature->isPending()
            || $signature->hpp?->status !== Hpp::STATUS_IN_REVIEW
            || $signature->role_key === 'dirops'
            || $signature->tokenExpired()
            || ! $signature->approvalUrl()) {
            return;
        }

        $notificationService->sendHpp($signature, true);
    }

    private function handleBast(ApprovalNotificationService $notificationService): void
    {
        $signature = LhppBastSignature::query()
            ->with(['signer', 'lhppBast.garansi'])
            ->find($this->signatureId);

        if (! $signature
            || ! $signature->isPending()
            || $signature->lhppBast?->approval_status !== LhppBast::APPROVAL_IN_REVIEW
            || $signature->role_key === 'dirops'
            || $signature->tokenExpired()
            || ! $signature->approvalUrl()) {
            return;
        }

        $notificationService->sendBast($signature, true);
    }
}
