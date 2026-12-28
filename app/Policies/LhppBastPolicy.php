<?php

namespace App\Policies;

use App\Models\LhppBast;
use App\Models\LhppBastSignature;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class LhppBastPolicy
{
    public function update(User $user, LhppBast $lhpp): Response
    {
        if ($lhpp->isApprovalLocked()) {
            return Response::deny('BAST/LHPP tidak dapat diubah setelah proses tanda tangan dimulai.');
        }

        return Response::allow();
    }

    public function changeItemSource(User $user, LhppBast $lhpp): Response
    {
        if (! $lhpp->canChangeItemSource()) {
            return Response::deny('Sumber item BAST tidak dapat diubah setelah Quality Control atau proses approval dimulai.');
        }

        return Response::allow();
    }

    public function delete(User $user, LhppBast $lhpp): Response
    {
        $hasLockedChild = $lhpp->termin_type === 'termin_1'
            && $lhpp->childLhppBasts()
                ->where(function ($query): void {
                    $query
                        ->where('approval_status', LhppBast::APPROVAL_REJECTED)
                        ->orWhereHas('signatures', function ($signatureQuery): void {
                            $signatureQuery->where('status', LhppBastSignature::STATUS_SIGNED);
                        });
                })
                ->exists();

        $isRejected = $lhpp->approval_status === LhppBast::APPROVAL_REJECTED;

        if (! $isRejected && ($lhpp->isApprovalLocked() || $hasLockedChild)) {
            return Response::deny('BAST/LHPP tidak dapat dihapus setelah proses approval menghasilkan keputusan.');
        }

        return Response::allow();
    }
}
