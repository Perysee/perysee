<?php

declare(strict_types=1);

namespace App\Updates;

use Closure;

/** One operation that rewrites or reads the whole instance at a time: update, backup or restore. */
final class InstanceLock
{
    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    public function run(Closure $callback): mixed
    {
        $directory = storage_path('app/private/updates');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new UpdateException('The update folder cannot be created.');
        }
        $handle = fopen($directory.'/update.lock', 'c');
        if ($handle === false || ! flock($handle, LOCK_EX | LOCK_NB)) {
            if (is_resource($handle)) {
                fclose($handle);
            }

            throw new UpdateException('Another update, backup or restore is running.');
        }
        try {
            return $callback();
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
