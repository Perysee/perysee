<?php

namespace App\Http\Concerns;

use Illuminate\Http\Request;

trait AppliesHomeDefaults
{
    /** A home screen opens on thirty days compared with the previous ones; `compare=off` turns the comparison off. */
    private function applyHomeDefaults(Request $request): void
    {
        if (! $request->hasAny(['period', 'from', 'to'])) {
            $request->query->set('period', '30d');
        }
        if (! $request->has('compare')) {
            $request->query->set('compare', 'previous');
        } elseif ($request->query('compare') === 'off') {
            $request->query->remove('compare');
        }
    }
}
