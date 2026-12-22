<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->updateGuards(true);
    }

    public function down(): void
    {
        $this->updateGuards(false);
    }

    private function updateGuards(bool $enable): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        // Keep the installed module-specific snapshots, actions and source checks.
        $triggers = DB::select("SELECT t.TRIGGER_NAME AS name, t.EVENT_OBJECT_TABLE AS tbl,
            t.ACTION_STATEMENT AS body, GROUP_CONCAT(c.COLUMN_NAME) AS flags
            FROM information_schema.TRIGGERS t JOIN information_schema.COLUMNS c
            ON c.TABLE_SCHEMA = t.TRIGGER_SCHEMA AND c.TABLE_NAME = t.EVENT_OBJECT_TABLE
            WHERE t.TRIGGER_SCHEMA = DATABASE() AND t.EVENT_MANIPULATION = 'DELETE'
            AND t.ACTION_TIMING = 'AFTER' AND c.COLUMN_NAME IN ('deleted','deleted_at')
            AND t.TRIGGER_NAME REGEXP '^scb_(history|mobile)_[a-z0-9_]+_delete$'
            GROUP BY t.TRIGGER_NAME, t.EVENT_OBJECT_TABLE, t.ACTION_STATEMENT");
        $maria = stripos(DB::selectOne('SELECT VERSION() AS version')->version, 'MariaDB') !== false;
        foreach ($triggers as $trigger) {
            if (!preg_match('/^[a-z0-9_]+$/D', $trigger->tbl)) continue;
            $mobile = str_starts_with($trigger->name, 'scb_mobile_');
            $guard = $mobile ? 'IF @scb_event IS NOT NULL' : 'IF @scb_source IS NOT NULL';
            if ($mobile && str_contains($trigger->body, 'IF @scb_source IS NULL AND @scb_event IS NOT NULL')) {
                $guard = 'IF @scb_source IS NULL AND @scb_event IS NOT NULL';
            }
            $flags = explode(',', $trigger->flags);
            $active = $guard;
            if (in_array('deleted', $flags, true)) $active .= ' AND COALESCE(OLD.deleted, 0) = 0';
            if (!$mobile && in_array('deleted_at', $flags, true)) $active .= ' AND OLD.deleted_at IS NULL';
            $from = $enable ? $guard : $active;
            $to = $enable ? $active : $guard;
            $body = str_replace($from.' THEN', $to.' THEN', $trigger->body);
            if ($body === $trigger->body) continue;

            $definition = "TRIGGER `{$trigger->name}` AFTER DELETE ON `{$trigger->tbl}` FOR EACH ROW ";
            if ($maria) {
                DB::unprepared('CREATE OR REPLACE '.$definition.$body);
            } else {
                DB::unprepared("DROP TRIGGER `{$trigger->name}`");
                try {
                    DB::unprepared('CREATE '.$definition.$body);
                } catch (Throwable $error) {
                    DB::unprepared('CREATE '.$definition.$trigger->body);
                    throw $error;
                }
            }
        }
    }
};
