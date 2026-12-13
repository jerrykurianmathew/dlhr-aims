<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Throwable;

class EventLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = [
        'context' => 'array',
        'created_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Record a persistent audit/diagnostic event without disrupting caller workflows.
     */
    public static function record(
        string $source,
        string $level,
        string $event,
        string $message,
        ?string $entityType = null,
        ?int $entityId = null,
        ?string $entityLabel = null,
        ?array $context = null,
        ?int $userId = null,
    ): void {
        try {
            $resolvedUserId = $userId ?? auth('web')->id() ?? auth('api')->id();

            static::create([
                'source' => Str::limit($source, 32, ''),
                'level' => Str::limit($level, 16, ''),
                'event' => Str::limit($event, 100, ''),
                'entity_type' => $entityType !== null ? Str::limit($entityType, 50, '') : null,
                'entity_id' => $entityId,
                'entity_label' => $entityLabel !== null ? Str::limit($entityLabel, 120, '') : null,
                'message' => $message,
                'context' => $context,
                'user_id' => $resolvedUserId ? (int) $resolvedUserId : null,
            ]);
        } catch (Throwable) {
            // Never let event logging disrupt core business logic or pre-migration requests.
        }
    }
}
