<?php

namespace App\Models;

use App\Models\Builders\AuditLogBuilder;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only record of Testing activity (Phase 7, ported from the Hub's audit_logs): benchmark
 * catalogue changes, the benchmark seed, session finalise/reopen and PDF report downloads.
 * Written only through App\Testing\TestingAudit.
 *
 * Append-only is enforced twice: the model refuses updating/deleting, and AuditLogBuilder
 * refuses bulk update/delete/increment/upsert/truncate.
 *
 * actor_id restricts deletion of the user, so User::deletionBlockers() counts these rows.
 *
 * @property int $id
 * @property int|null $actor_id Null only for entries written by a migration or the console.
 * @property string $action
 * @property string|null $target_type
 * @property int|null $target_id
 * @property array<string, mixed>|null $metadata
 * @property string|null $ip_address
 * @property Carbon $created_at
 * @property-read User|null $actor
 */
#[Table('testing_audit_logs')]
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    /**
     * Nothing is mass assignable: entries are written by TestingAudit.
     *
     * @var list<string>
     */
    protected $guarded = ['*'];

    protected static function booted(): void
    {
        // Append-only: entries can be created but never changed or removed by the app.
        static::updating(fn () => throw new LogicException('Audit log entries cannot be changed.'));
        static::deleting(fn () => throw new LogicException('Audit log entries cannot be deleted.'));
    }

    /**
     * @param  \Illuminate\Database\Query\Builder  $query
     */
    public function newEloquentBuilder($query): AuditLogBuilder
    {
        return new AuditLogBuilder($query);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
