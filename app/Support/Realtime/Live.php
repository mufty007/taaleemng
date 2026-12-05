<?php

namespace App\Support\Realtime;

use App\Events\LivePing;
use Throwable;

/**
 * Pushes live updates when Reverb is running. If it isn't (not set up yet, or down for a
 * moment) nothing breaks: the error is logged and pages pick the change up on their next
 * check, as they did before Reverb.
 */
final class Live
{
    /**
     * @param  iterable<int>  $userIds
     * @param  array<string, int|string|null>  $data
     */
    public static function ping(string $kind, iterable $userIds, array $data): void
    {
        $ids = array_values(array_unique(array_map('intval', is_array($userIds) ? $userIds : iterator_to_array($userIds, false))));

        if ($ids === [] || in_array(config('broadcasting.default'), [null, 'null', 'log'], true)) {
            return;
        }

        try {
            event(new LivePing($kind, $ids, $data));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Whether the browser side was built with Reverb switched on.
     */
    public static function enabled(): bool
    {
        return config('broadcasting.default') === 'reverb' && filled(config('broadcasting.connections.reverb.key'));
    }
}
