<?php

namespace App\Analytics;

use Illuminate\Http\Request;

/**
 * What an administrator should look at, computed once per request: the sidebar and the home page both ask.
 */
class AdminAttention
{
    private const MEMO = 'perysee.admin_attention';

    public function __construct(private readonly InstanceHealth $health) {}

    /**
     * Nothing for a visitor or a member.
     *
     * @return list<array{code: string, message: string}>
     */
    public function for(Request $request): array
    {
        return $request->user()?->is_admin ? $this->all($request) : [];
    }

    /**
     * Whoever asks: for a screen that already checked the right to see it.
     *
     * @return list<array{code: string, message: string}>
     */
    public function all(Request $request): array
    {
        if (! $request->attributes->has(self::MEMO)) {
            $request->attributes->set(self::MEMO, $this->health->attention());
        }

        return $request->attributes->get(self::MEMO);
    }
}
