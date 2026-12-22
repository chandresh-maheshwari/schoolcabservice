<?php

use App\Observers\ModuleActivity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    // Never include raw addresses, coordinates, manifests, PINs, tokens, credentials or file paths.
    private const SAFE = [
        'id','status','deleted','is_assigned','is_current','is_suspended','manual_suspended',
        'availability_status','school_id','driver_id','route_id','vehicle_id','vehicle_type_id',
        'child_id','trip_id','parent_id','user_id','driver_user_id','role_id','permission_id',
        'driverUserId','routeId','tripType','trip_type','direction','lastCompletedStopIndex',
        'last_completed_stop_index','segment_order','parent_segment_id','handover_type',
        'emergency_incident_id','replacement_vehicle_id','bus_id','login_user_id','child_subscription_id',
        'vehicle_type','vehicle_model','vehicle_capacity','seating_capacity','sequence_order',
        'payment_status','payment_mode','package_type_id','booking_type_id','package_type','booking_type',
        'amount','currency','price','paid_at','channel','service_type','validity_days','package_name',
        'created_by_user_id','collected_by_user_id','reviewed_by','reviewed_at','resolved_at','resolved_by',
        'license_expiry_date','rc_expiry_date','insurance_expiry_date','expires_at','starts_at',
        'started_at','ended_at','completed','completedAt','from_date','to_date','today_pickup_date',
        'rating','enabled','is_sent','is_read','isRead','category','source','event_key','platform',
        'school_name','school_code','title','period','is_most_popular','guard_name','replaced_at',
    ];

    private const IGNORE = [
        'created_at','updated_at','createdAt','updatedAt','last_seen_at','remember_token','last_used_at',
        'current_lat','current_lng','current_latitude','current_longitude','location_source','location_recorded_at',
        'current_speed_kmh','driverLat','driverLng','currentLat','currentLng','currentRoute','current_route_json',
    ];

    private function snapshot(string $table, string $row, array $columns): string
    {
        $pairs = [];
        foreach ($columns as $key) {
            $value = "{$row}.`{$key}`";
            if (in_array($key, self::SAFE, true) && !($key === 'title' && $table === 'mobile_notifications')) {
                $pairs[] = "'{$key}',{$value}";
            } elseif ($key === 'name' && !in_array($table, ['users','personal_access_tokens','custom_route_locations'], true)) {
                $pairs[] = "'name',{$value}";
            } elseif (preg_match('/(_image|_iamge|_image_url|^image|^photo)$/', $key)) {
                $pairs[] = "'{$key}_present',IF({$value} IS NULL OR {$value}='',0,1)";
            } elseif ($table === 'trips' && $key === 'stops') {
                $pairs[] = "'stop_count',IF(JSON_VALID({$value}),JSON_LENGTH({$value}),NULL)";
            }
        }
        if ($table === 'trips') {
            $pairs[] = "'event_child_id',@scb_child";
            if (!in_array('nextStop', $columns, true)) {
                return 'JSON_OBJECT('.implode(',', $pairs).')';
            }
            foreach (['type','childId','status','stopId'] as $key) {
                $pairs[] = "'next_{$key}',IF(JSON_VALID({$row}.nextStop),JSON_UNQUOTE(JSON_EXTRACT({$row}.nextStop,'$.{$key}')),NULL)";
            }
        }
        return 'JSON_OBJECT('.implode(',', $pairs).')';
    }

    private function log(string $module, string $key, string $action, string $old, string $new): string
    {
        $title = Str::headline($module);
        return "INSERT INTO `{$module}_logs` (`{$module}_id`,action,message,performed_by,performed_by_type,
            old_values,new_values,source,created_at,updated_at)
            VALUES ({$key},{$action},CONCAT('{$title} ',REPLACE({$action},'_',' ')),@scb_actor,
                COALESCE(@scb_role,'unknown'),{$old},{$new},@scb_source,UTC_TIMESTAMP(),UTC_TIMESTAMP());";
    }

    private function body(string $table, string $module, string $op, array $columns): string
    {
        $row = $op === 'delete' ? 'OLD' : 'NEW';
        $hasStatus = in_array('status', $columns, true);
        $segmentEvents = $module === 'trip_vehicle_segment' && $hasStatus && in_array('trip_id', $columns, true);
        $key = $table === 'role_permission'
            ? "JSON_OBJECT('role_id',{$row}.role_id,'permission_id',{$row}.permission_id)" : "{$row}.id";
        $old = $op === 'insert' ? 'NULL' : $this->snapshot($table, 'OLD', $columns);
        $new = $op === 'delete' ? 'NULL' : $this->snapshot($table, 'NEW', $columns);
        $emit = fn ($action) => $this->log($module, $key, $action, $old, $new);
        if ($op === 'delete') {
            return $emit(match ($module) {
                'trip' => "CASE @scb_action WHEN 'started' THEN 'superseded' WHEN 'reset' THEN 'reset' ELSE 'deleted' END",
                'child_trip_pin' => "'pin_removed'",
                'device_token' => "'unregistered'",
                'role_permission' => "'unassigned'",
                default => "'deleted'",
            });
        }
        if ($op === 'insert') {
            $result = $emit(match ($module) {
                'trip' => $hasStatus ? "IF(NEW.status='running','started','created')" : "'created'",
                'subscription_payment' => $hasStatus ? "IF(NEW.status IN ('paid','success','captured'),'paid','created')" : "'created'",
                'child_trip_pin' => "'pin_generated'",
                'driver_vehicle_history' => in_array('is_assigned', $columns, true) ? "IF(NEW.is_assigned,'assigned','created')" : "'created'",
                'role_permission' => "'assigned'",
                'otp','login_otp' => "'otp_created'",
                'device_token' => "'registered'",
                'driver_checklist' => "'submitted'",
                'driver_emergency','emergency_incident' => "'reported'",
                default => "'created'",
            });
            if ($segmentEvents) {
                $result .= "IF NEW.status='assigned' THEN ".$this->log('trip','NEW.trip_id',"'replacement_assigned'",$old,$new).' END IF;';
            }
            return $result;
        }

        $changes = [];
        $rules = [];
        $documents = [];
        foreach ($columns as $field) {
            if (in_array($field, self::IGNORE, true)) {
                continue;
            }
            $value = "NEW.`{$field}`";
            $previous = "OLD.`{$field}`";
            $changes[$field] = "NOT ({$previous} <=> {$value})";
            if (preg_match('/(_image|_iamge|_image_url|^image|^photo)$/', $field)) {
                $documents[] = $field;
            }
        }
        $add = function ($field, $expression) use (&$rules, $changes) {
            if (isset($changes[$field])) {
                $rules[] = "WHEN {$changes[$field]} THEN {$expression}";
            }
        };
        $add('deleted', "IF(NEW.deleted,'deleted','restored')");
        $add('deleted_at', "IF(NEW.deleted_at IS NULL,'restored','deleted')");
        if ($module === 'trip') {
            if ($hasStatus) {
                $rules[] = "WHEN NEW.status='completed' AND {$changes['status']} THEN 'completed'";
            }
            $rules[] = "WHEN @scb_action IN ('picked_up','dropped','pickup_cancelled','stop_completed') THEN @scb_action";
            $add('driverUserId', "'driver_changed'");
        }
        $add('password', "'password_changed'");
        $add('secret_pin', "'pin_changed'");
        $add('pin', "'pin_regenerated'");
        $add('consumed_at', "'otp_consumed'");
        $add('today_pickup_name', "IF(NEW.today_pickup_name IS NULL,'pickup_cleared','pickup_changed')");
        $add('is_read', "IF(NEW.is_read,'read','unread')");
        $add('isRead', "IF(NEW.isRead,'read','unread')");
        $add('enabled', "IF(NEW.enabled,'activated','deactivated')");
        $add('completed', "IF(NEW.completed,'completed','updated')");
        $add('status', "CASE LOWER(NEW.status) WHEN '1' THEN 'activated' WHEN '0' THEN 'deactivated'
            WHEN 'inactive' THEN 'deactivated' WHEN 'canceled' THEN 'cancelled'
            ELSE IF(LOWER(NEW.status) IN ('approved','rejected','expired','renewed','paid','completed','resolved',
            'cancelled','failed','refunded','requested','closed','pending','active','verified','started','suspended',
            'paused_emergency','arrived','assigned','success','captured'),LOWER(NEW.status),'status_changed') END");
        $add('availability_status', "'availability_changed'");
        $add('payment_status', "'payment_status_changed'");
        if ($module === 'child_subscription' && isset($changes['status'], $changes['expires_at'])) {
            $rules[] = "WHEN NEW.status='active' AND NEW.expires_at>OLD.expires_at THEN 'renewed'";
        }
        $add('is_assigned', "IF(NEW.is_assigned,'assigned','unassigned')");
        foreach (['driver_id','vehicle_id','role_id','route_id','school_id','bus_id'] as $field) {
            $add($field, "IF(!NEW.{$field} OR NEW.{$field} IS NULL,'unassigned',IF(OLD.{$field},'reassigned','assigned'))");
        }
        $condition = implode(' OR ', $changes) ?: 'FALSE';
        $action = $rules ? 'CASE '.implode(' ', $rules)." ELSE 'updated' END" : "'updated'";
        $fields = [];
        foreach ($changes as $field => $conditionSql) {
            $fields[] = "IF({$conditionSql},'{$field}',NULL)";
        }
        $diff = "CONCAT_WS(',',".implode(',', $fields).')';
        $old = "JSON_SET({$old},'$.changed_fields',v_fields)";
        $new = "JSON_SET({$new},'$.changed_fields',v_fields)";
        $log = fn ($event) => $this->log($module, $key, $event, 'v_old', 'v_new');
        $sql = "IF {$condition} THEN SET v_fields={$diff}; SET v_old={$old}; SET v_new={$new}; SET v_action={$action};";
        if ($module === 'trip' && isset($changes['stops'])) {
            $sql .= "IF {$changes['stops']} THEN
                IF @scb_action IN ('picked_up','dropped','pickup_cancelled') AND @scb_child IS NOT NULL THEN ".
                $this->log('child','@scb_child','@scb_action',"JSON_OBJECT('trip_id',NEW.id,'status','pending')",
                    "JSON_OBJECT('trip_id',NEW.id,'status',@scb_action)")." END IF;
                IF v_action='completed' AND @scb_action IN ('picked_up','dropped','pickup_cancelled','stop_completed','handover') THEN ".
                $log('@scb_action')." END IF; END IF;";
        }
        if ($segmentEvents) {
            $sql .= "IF v_action IN ('paused_emergency','arrived','assigned') THEN ".
                $this->log('trip','NEW.trip_id','v_action','v_old','v_new').
                " ELSEIF OLD.status='arrived' AND NEW.status IN ('active','completed') THEN ".
                $this->log('trip','NEW.trip_id',"'handover'",'v_old','v_new').' END IF;';
        }
        foreach ($documents as $field) {
            $sql .= "IF {$changes[$field]} AND v_action NOT IN ('deleted','restored') THEN
                SET v_document=IF(NEW.`{$field}` IS NULL OR NEW.`{$field}`='','document_removed',
                    IF(OLD.`{$field}` IS NULL OR OLD.`{$field}`='','document_uploaded','document_replaced'));
                IF FIND_IN_SET(v_document,v_seen)=0 THEN ".$log('v_document')."
                SET v_seen=CONCAT_WS(',',v_seen,v_document); END IF; END IF;";
        }
        return $sql." IF v_action!='updated' OR v_seen='' THEN ".$log('v_action')." END IF; END IF;";
    }

    public function up(): void
    {
        if (DB::getDriverName() !== 'mysql') {
            return;
        }
        $statements = [];
        $missing = [];
        $errors = [];
        $existing = collect(DB::select("SELECT TRIGGER_NAME AS name, EVENT_OBJECT_TABLE AS tbl,
            EVENT_MANIPULATION AS op, ACTION_TIMING AS timing, ACTION_STATEMENT AS body
            FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA=DATABASE()
            AND TRIGGER_NAME LIKE 'scb_history_%'"))->keyBy('name');
        foreach (ModuleActivity::TABLES as $table) {
            $module = ModuleActivity::module($table);
            if (!Schema::hasTable($table)) {
                // Installations differ in which modules and package tables exist.
                $missing[] = $table;
                continue;
            }
            $columns = Schema::getColumnListing($table);
            $keys = $table === 'role_permission' ? ['role_id', 'permission_id'] : ['id'];
            $required = [$module.'_id', 'action', 'message', 'performed_by', 'performed_by_type',
                'old_values', 'new_values', 'source', 'created_at', 'updated_at'];
            $missingKeys = array_diff($keys, $columns);
            $missingLog = array_diff($required, Schema::getColumnListing($module.'_logs'));
            if ($missingKeys || $missingLog) {
                if ($missingKeys) $errors[] = $table.' missing '.implode(', ', $missingKeys);
                if ($missingLog) $errors[] = $module.'_logs missing '.implode(', ', $missingLog);
                continue;
            }
            foreach (['insert','update','delete'] as $op) {
                $name = "scb_history_{$module}_{$op}";
                $body = $this->body($table, $module, $op, $columns);
                $definition = "BEGIN DECLARE v_action VARCHAR(50); DECLARE v_document VARCHAR(50);
                    DECLARE v_seen VARCHAR(200) DEFAULT ''; DECLARE v_fields TEXT;
                    DECLARE v_old LONGTEXT; DECLARE v_new LONGTEXT;
                    IF @scb_source IS NOT NULL THEN {$body} END IF; END";
                // A previous run can stop after MySQL committed some trigger DDL.
                if ($trigger = $existing->get($name)) {
                    if ($trigger->tbl !== $table || strtolower($trigger->op) !== $op || $trigger->timing !== 'AFTER'
                        || str_replace("\r", '', $trigger->body) !== str_replace("\r", '', $definition)) {
                        $errors[] = "Conflicting trigger {$name}";
                    }
                    continue;
                }
                $statements[$name] = "CREATE TRIGGER `{$name}` AFTER {$op} ON `{$table}` FOR EACH ROW {$definition}";
            }
        }
        if ($errors) {
            throw new RuntimeException("Activity schema conflicts:\n".implode("\n", $errors));
        }
        if (count($missing) === count(ModuleActivity::TABLES)) {
            throw new RuntimeException('No activity source tables found. Check the database connection.');
        }
        if ($missing) {
            $message = 'Activity triggers skipped for absent tables: '.implode(', ', $missing);
            logger()->warning($message);
            if (app()->runningInConsole() && defined('STDERR')) {
                fwrite(STDERR, PHP_EOL.$message.PHP_EOL);
            }
        }
        // DDL is not transactional on MySQL. Undo only triggers created by this run.
        $created = [];
        try {
            foreach ($statements as $name => $sql) {
                DB::unprepared($sql);
                $created[] = $name;
            }
        } catch (Throwable $error) {
            foreach ($created as $name) {
                DB::unprepared("DROP TRIGGER IF EXISTS `{$name}`");
            }
            throw $error;
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'mysql') {
            foreach (ModuleActivity::TABLES as $table) {
                $module = ModuleActivity::module($table);
                foreach (['insert','update','delete'] as $op) {
                    DB::unprepared("DROP TRIGGER IF EXISTS `scb_history_{$module}_{$op}`");
                }
            }
        }
    }
};
