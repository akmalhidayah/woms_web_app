<?php

namespace App\Policies;

use App\Models\User;
use App\Models\WorkshopHandover;
use App\Support\AdminMenuRegistry;
use Illuminate\Auth\Access\Response;

class WorkshopHandoverPolicy
{
    public function viewPdf(User $user, WorkshopHandover $handover): Response
    {
        if ((int) $user->id === (int) $handover->recipient_user_id) {
            return Response::allow();
        }

        if ($user->isAdmin() && AdminMenuRegistry::canAccess($user, AdminMenuRegistry::MENU_SERAH_TERIMA_BENGKEL)) {
            return Response::allow();
        }

        return Response::deny('Dokumen Serah Terima hanya dapat dibuka oleh PIC User penerima.');
    }
}
