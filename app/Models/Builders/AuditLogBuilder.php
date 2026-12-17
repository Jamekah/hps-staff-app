<?php

namespace App\Models\Builders;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Builder;
use LogicException;

/**
 * Query builder for the append-only audit log (Phase 2, E10): bulk changes through Eloquent
 * — update(), delete(), increment(), upsert(), truncate() — are refused, closing the route
 * around the model's updating/deleting guards. Nobody, the super admin included, can change or
 * remove an entry through the app.
 *
 * @extends Builder<AuditLog>
 */
class AuditLogBuilder extends Builder
{
    public function update(array $values): int
    {
        throw new LogicException('Audit log entries cannot be changed.');
    }

    public function delete(): mixed
    {
        throw new LogicException('Audit log entries cannot be deleted.');
    }

    public function forceDelete(): mixed
    {
        throw new LogicException('Audit log entries cannot be deleted.');
    }

    public function increment($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Audit log entries cannot be changed.');
    }

    public function decrement($column, $amount = 1, array $extra = []): int
    {
        throw new LogicException('Audit log entries cannot be changed.');
    }

    /**
     * @param  array<int|string, mixed>  $values
     * @param  array<int, string>|string  $uniqueBy
     * @param  array<int|string, mixed>|null  $update
     */
    public function upsert(array $values, $uniqueBy, $update = null): int
    {
        throw new LogicException('Audit log entries cannot be changed.');
    }

    public function truncate(): void
    {
        throw new LogicException('Audit log entries cannot be deleted.');
    }
}
