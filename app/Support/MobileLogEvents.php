<?php

namespace App\Support;

use Illuminate\Database\Query\Builder;

final class MobileLogEvents
{
    public static function filter(Builder $rows, string $module, string $role): void
    {
        $table = $module.'_logs';
        // Keep the audit trail intact. Match the complete change, not just the
        // displayed text, before the controller counts and paginates the feed.
        $rows->whereNotExists(function ($prior) use ($table, $module) {
            $prior->selectRaw('1')->from($table.' as duplicate_event')
                ->whereColumn('duplicate_event.id', '<', $table.'.id');
            foreach ([$module.'_id', 'created_at', 'source', 'performed_by_type', 'action'] as $field) {
                $prior->whereColumn('duplicate_event.'.$field, $table.'.'.$field);
            }
            foreach (['performed_by', 'message', 'old_values', 'new_values'] as $field) {
                $prior->whereRaw("COALESCE(duplicate_event.$field, '') = COALESCE($table.$field, '')");
            }
        });

        if ($module === 'emergency_incident' && $role === 'driver') {
            // Node reports first, then synchronizes the same SOS to the panel.
            // Keep standalone reports from the Laravel fallback.
            self::skipMirror($rows, $table, 'driver_emergency_logs', ['reported'], ['reported'], 15);
        }
        if ($module === 'parent_profile' && $role === 'parent') {
            self::skipMirror($rows, $table, 'parent_logs', ['created', 'updated'], ['updated'], 1);
        }
        if ($module === 'user') {
            self::skipMirror($rows, $table, $role.'_logs', ['updated', 'document_uploaded', 'document_replaced'],
                ['updated', 'document_uploaded', 'document_replaced'], 1);
            if ($role === 'parent') {
                self::skipMirror($rows, $table, 'parent_profile_logs', ['updated', 'document_uploaded', 'document_replaced'],
                    ['created', 'updated', 'document_uploaded', 'document_replaced'], 1);
            }
        }
    }

    private static function skipMirror(Builder $rows, string $table, string $original,
        array $actions, array $originalActions, int $seconds): void
    {
        $start = $rows->getConnection()->getDriverName() === 'sqlite'
            ? "datetime($table.created_at, '-$seconds seconds')"
            : "DATE_SUB($table.created_at, INTERVAL $seconds SECOND)";
        $rows->where(function ($q) use ($table, $original, $actions, $originalActions, $start) {
            $q->whereNotIn('action', $actions)->orWhereNotIn('source', ['Mobile App', 'mobile_app'])
                ->orWhereNotExists(function ($prior) use ($table, $original, $originalActions, $start) {
                    $prior->selectRaw('1')->from($original.' as original_event')
                        ->whereIn('original_event.action', $originalActions)
                        ->whereColumn('original_event.performed_by', $table.'.performed_by')
                        ->whereColumn('original_event.performed_by_type', $table.'.performed_by_type')
                        ->whereColumn('original_event.source', $table.'.source')
                        ->whereRaw("original_event.created_at BETWEEN $start AND $table.created_at");
                    if ($table === 'parent_profile_logs') {
                        $prior->where(fn ($parent) => $parent->whereNull('parent_profile_logs.new_values->parent_id')
                            ->orWhereColumn('original_event.parent_id', 'parent_profile_logs.new_values->parent_id'));
                    }
                });
        });
    }
}
