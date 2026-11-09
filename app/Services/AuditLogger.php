<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Single entry point for writing the immutable audit trail. The acting user
 * is always taken from the authenticated session unless the caller passes
 * one explicitly (e.g. a scheduled job acting as the system).
 */
class AuditLogger
{
    /**
     * @param  array<string, mixed>|null  $old
     * @param  array<string, mixed>|null  $new
     * @param  array<string, mixed>  $context
     */
    public function log(
        string $action,
        string $module,
        ?Model $record = null,
        ?string $description = null,
        ?array $old = null,
        ?array $new = null,
        array $context = [],
        ?User $user = null,
        ?int $campusId = null,
    ): AuditLog {
        $user ??= Auth::user();
        $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

        $entry = new AuditLog;
        $entry->forceFill([
            'user_id' => $user?->id,
            'staff_name' => $user?->name ?? 'System',
            'staff_reference' => $user?->staffReference(),
            'action' => $action,
            'module' => $module,
            'auditable_type' => $record?->getMorphClass(),
            'auditable_id' => $record?->getKey(),
            'record_reference' => $record?->getAttribute('reference') ?? $record?->getAttribute('code') ?? $record?->getAttribute('email'),
            'campus_id' => $campusId ?? ($record?->getAttribute('campus_id')) ?? ($record instanceof Campus ? $record->id : null),
            'description' => $description ? mb_substr($description, 0, 255) : null,
            'old_values' => $old ?: null,
            'new_values' => $new ?: null,
            'context' => $context ?: null,
            'ip_address' => $request?->ip(),
            'user_agent' => $request?->userAgent() ? mb_substr($request->userAgent(), 0, 512) : null,
            'created_at' => now(),
        ])->save();

        return $entry;
    }

    /**
     * Old/new values of the attributes that are about to change on a model.
     *
     * @param  array<int, string>  $ignore
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function diff(Model $model, array $ignore = ['updated_at', 'updated_by']): array
    {
        $old = [];
        $new = [];
        foreach ($model->getDirty() as $key => $value) {
            if (in_array($key, $ignore, true)) {
                continue;
            }
            $old[$key] = $model->getOriginal($key) instanceof \BackedEnum ? $model->getOriginal($key)->value : $model->getRawOriginal($key);
            $new[$key] = $value;
        }

        return [$old, $new];
    }
}
