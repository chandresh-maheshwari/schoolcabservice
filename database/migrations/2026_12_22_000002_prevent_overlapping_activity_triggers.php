<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->setExclusive(true);
    }

    public function down(): void
    {
        $this->setExclusive(false);
    }

    private function setExclusive(bool $enable): void
    {
        if (DB::getDriverName() !== 'mysql') return;

        // Older mobile connections use @scb_event. The shared history trigger
        // owns the write whenever both session variables have been populated.
        $pairs = DB::select("SELECT m.TRIGGER_NAME AS name, m.EVENT_OBJECT_TABLE AS tbl,
                m.EVENT_MANIPULATION AS op, m.ACTION_STATEMENT AS body
            FROM information_schema.TRIGGERS m
            JOIN information_schema.TRIGGERS h ON h.TRIGGER_SCHEMA=m.TRIGGER_SCHEMA
                AND h.EVENT_OBJECT_TABLE=m.EVENT_OBJECT_TABLE
                AND h.EVENT_MANIPULATION=m.EVENT_MANIPULATION
                AND h.TRIGGER_NAME=REPLACE(m.TRIGGER_NAME, 'scb_mobile_', 'scb_history_')
            WHERE m.TRIGGER_SCHEMA=DATABASE() AND m.ACTION_TIMING='AFTER'
                AND m.TRIGGER_NAME REGEXP '^scb_mobile_[a-z0-9_]+_(insert|update|delete)$'");
        $maria = stripos(DB::selectOne('SELECT VERSION() AS version')->version, 'MariaDB') !== false;
        $legacy = 'IF @scb_event IS NOT NULL';
        $exclusive = 'IF @scb_source IS NULL AND @scb_event IS NOT NULL';
        foreach ($pairs as $pair) {
            if (!preg_match('/^[a-z0-9_]+$/D', $pair->tbl)) continue;
            $body = $enable ? str_replace($legacy, $exclusive, $pair->body)
                : str_replace($exclusive, $legacy, $pair->body);
            if ($body === $pair->body) continue;
            $definition = "TRIGGER `{$pair->name}` AFTER {$pair->op} ON `{$pair->tbl}` FOR EACH ROW ";
            if ($maria) {
                DB::unprepared('CREATE OR REPLACE '.$definition.$body);
            } else {
                DB::unprepared("DROP TRIGGER `{$pair->name}`");
                try {
                    DB::unprepared('CREATE '.$definition.$body);
                } catch (Throwable $error) {
                    DB::unprepared('CREATE '.$definition.$pair->body);
                    throw $error;
                }
            }
        }
    }
};
