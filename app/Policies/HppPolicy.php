<?php

namespace App\Policies;

use App\Models\Hpp;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class HppPolicy
{
    public function update(User $user, Hpp $hpp): Response
    {
        if (! $hpp->isEditable()) {
            if ($hpp->hasDownstreamProcess()) {
                return Response::deny('HPP tidak dapat diubah karena sudah masuk tahap Verifikasi Anggaran, Purchase Order, atau BAST/LHPP.');
            }

            return Response::deny('HPP dengan status ini tidak dapat diubah.');
        }

        return Response::allow();
    }

    public function editDraft(User $user, Hpp $hpp): Response
    {
        if ($hpp->status !== Hpp::STATUS_DRAFT) {
            return Response::deny('HPP sudah diajukan ke proses approval dan tidak dapat diperbarui dari panel PKM.');
        }

        return Response::allow();
    }

    public function delete(User $user, Hpp $hpp): Response
    {
        if (! $hpp->isDeletable()) {
            return Response::deny('HPP tidak dapat dihapus karena proses approval sudah dimulai.');
        }

        return Response::allow();
    }

    public function replaceDiropsSignedDocument(User $user, Hpp $hpp): Response
    {
        if (! $user->isSuperAdmin()) {
            return Response::deny('Hanya Super Admin yang dapat mengganti dokumen final DIROPS.');
        }

        return Response::allow();
    }
}
