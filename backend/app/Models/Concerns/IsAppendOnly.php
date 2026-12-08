<?php

namespace App\Models\Concerns;

use LogicException;

/**
 * Enforces append-only persistence at the Eloquent layer alongside DB triggers.
 */
trait IsAppendOnly
{
    protected static function bootIsAppendOnly(): void
    {
        static::updating(function ($model) {
            throw new LogicException(class_basename($model) . ' records are append-only and cannot be updated.');
        });

        static::deleting(function ($model) {
            throw new LogicException(class_basename($model) . ' records are append-only and cannot be deleted.');
        });
    }
}
