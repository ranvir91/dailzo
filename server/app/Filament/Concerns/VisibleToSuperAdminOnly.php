<?php

namespace App\Filament\Concerns;

/**
 * Applied to any Atlas resource/page a STAFF account must not see at all —
 * neither the nav item nor direct access to its URL. A STAFF account is
 * scoped to Catalog + Orders (see the "admin section" rework); everything
 * else (Store settings, People > Vendors/Delivery partners/Admins, Service
 * pincodes) stays superadmin-only. See App\Models\User::isSuperAdmin().
 */
trait VisibleToSuperAdminOnly
{
    protected static function isSuperAdmin(): bool
    {
        return auth()->user()?->isSuperAdmin() ?? false;
    }
}
