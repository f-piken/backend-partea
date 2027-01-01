<?php

namespace App\Support;

use App\Models\Outlet;
use App\Models\User;
use Illuminate\Http\Request;

class ActiveOutlet
{
    /**
     * Return the selected outlet name, or null when an all-outlet user selected
     * "Semua Outlet". Users without outlets.all are always restricted to their
     * assigned outlet, regardless of any client-supplied header.
     */
    public static function resolve(Request $request): ?string
    {
        /** @var User|null $user */
        $user = $request->user();
        if (! $user) {
            abort(401);
        }

        if (! $user->can('outlets.all')) {
            return $user->outlet;
        }

        $selected = $request->header('X-Active-Outlet');

        if (blank($selected) || $selected === 'Semua Outlet') {
            return null;
        }

        abort_unless(
            Outlet::where('name', $selected)->where('is_active', true)->exists(),
            403,
            'Outlet aktif tidak valid atau tidak dapat diakses.'
        );

        return $selected;
    }
}
