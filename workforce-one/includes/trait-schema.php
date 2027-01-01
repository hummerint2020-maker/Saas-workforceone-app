<?php
if (!defined('ABSPATH')) exit;

/**
 * Database schema: the plugin's tables and columns, the schema version (ews_schema_target()) and the
 * one-time upgrade that runs when it changes (maybe_upgrade_schema()). A schema change = a new
 * ensure_*_schema() step + a bump of ews_schema_target().
 */
trait EWS_Schema_Trait {


    private function ensure_employee_attendance_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb;
            $employees=$this->employees;
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$employees))!==$employees)return;
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            if(!$wpdb->get_var("SHOW COLUMNS FROM {$employees} LIKE 'attendance_enabled'")){
                $wpdb->query("ALTER TABLE {$employees} ADD COLUMN attendance_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER default_shift_id");
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query($wpdb->prepare("UPDATE %i SET attendance_enabled=1 WHERE attendance_enabled IS NULL",$employees));
            }
        }

    private function ensure_employee_profile_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb;
            $employees=$this->employees;
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$employees))!==$employees)return;
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            $cols=$wpdb->get_col("SHOW COLUMNS FROM {$employees}",0);
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $defs=[
                'profile_image_type'=>"VARCHAR(20) NOT NULL DEFAULT 'initials'",
                'profile_image_url'=>"TEXT NULL",
                'avatar_key'=>"VARCHAR(80) NULL",
                'job_title'=>"VARCHAR(120) NULL", // 3.31.97, organization chart
                // HR letters (HL2): optional details for letters, filled by HR (docs/tasks/employee-details.md)
                'name_ar'=>"VARCHAR(190) NULL",
                'gender'=>"VARCHAR(10) NULL",
                'hire_date'=>"DATE NULL",
            ];
            foreach($defs as $col=>$def){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!in_array($col,$cols,true))$wpdb->query("ALTER TABLE {$employees} ADD COLUMN `{$col}` {$def}");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
        }

    private function ensure_time_feature_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb;
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$this->time_logs))===$this->time_logs){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                $cols=$wpdb->get_col("SHOW COLUMNS FROM {$this->time_logs}",0);
                if(!in_array('latitude',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN latitude DECIMAL(10,7) NULL AFTER ip_address");
                if(!in_array('longitude',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN longitude DECIMAL(10,7) NULL AFTER latitude");
                if(!in_array('accuracy',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN accuracy DECIMAL(10,2) NULL AFTER longitude");
                if(!in_array('location_status',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN location_status VARCHAR(30) NULL AFTER accuracy");
                if(!in_array('location_timestamp',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN location_timestamp BIGINT NULL AFTER location_status");
                if(!in_array('integrity_status',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN integrity_status VARCHAR(30) NULL AFTER location_timestamp");
                if(!in_array('integrity_reason',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN integrity_reason VARCHAR(190) NULL AFTER integrity_status");
                if(!in_array('distance_meters',$cols,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD COLUMN distance_meters DECIMAL(12,2) NULL AFTER location_status");
                $index_names=$wpdb->get_col("SHOW INDEX FROM {$this->time_logs}",2);
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                // work_date_at (3.31.148): the reports, open sign-ins, reminders and Location Capacity ask by date alone. Added here by name: dbDelta cannot read the one-line base CREATE.
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                foreach(['employee_date_type_at'=>'employee_id,work_date,event_type,event_at','work_date_at'=>'work_date,event_at'] as $key=>$cols)if(!in_array($key,$index_names,true))$wpdb->query("ALTER TABLE {$this->time_logs} ADD KEY {$key} ({$cols})");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            $employees=$this->employees;
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$employees))===$employees){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!$wpdb->get_var("SHOW COLUMNS FROM {$employees} LIKE 'wp_user_id'")){
                    $wpdb->query("ALTER TABLE {$employees} ADD COLUMN wp_user_id BIGINT UNSIGNED NULL AFTER email");
                    $wpdb->query("ALTER TABLE {$employees} ADD KEY wp_user_id (wp_user_id)");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                }
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!$wpdb->get_var("SHOW COLUMNS FROM {$employees} LIKE 'default_shift_id'")){
                    $wpdb->query("ALTER TABLE {$employees} ADD COLUMN default_shift_id BIGINT UNSIGNED NULL AFTER wp_user_id");
                    $wpdb->query("ALTER TABLE {$employees} ADD KEY default_shift_id (default_shift_id)");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                }
            }
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$this->time_logs))!==$this->time_logs){
                require_once ABSPATH.'wp-admin/includes/upgrade.php';
                $c=$wpdb->get_charset_collate();
                dbDelta("CREATE TABLE {$this->time_logs} (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,employee_id BIGINT UNSIGNED NOT NULL,user_id BIGINT UNSIGNED NOT NULL,work_date DATE NOT NULL,event_type VARCHAR(30) NOT NULL,event_at DATETIME NOT NULL,scheduled_status VARCHAR(40) NOT NULL,ip_address VARCHAR(64) NULL,latitude DECIMAL(10,7) NULL,longitude DECIMAL(10,7) NULL,accuracy DECIMAL(10,2) NULL,location_status VARCHAR(30) NULL,distance_meters DECIMAL(12,2) NULL,location_timestamp BIGINT NULL,integrity_status VARCHAR(30) NULL,integrity_reason VARCHAR(190) NULL,created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,PRIMARY KEY(id),KEY employee_date(employee_id,work_date),KEY event_type(event_type),KEY event_at(event_at),KEY work_date_at(work_date,event_at)) $c;");
            }
        }

    private function ensure_swap_schema(){
            global $wpdb;
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate();
            $table=$wpdb->prefix.'ews_schedule_swaps';
            if($this->ews_schema_is_current())return $table;
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                requester_employee_id BIGINT UNSIGNED NOT NULL,
                target_employee_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL,
                requester_status VARCHAR(40) NOT NULL,
                target_status VARCHAR(40) NOT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Pending',
                requested_by BIGINT UNSIGNED NOT NULL,
                responded_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                responded_at DATETIME NULL,
                decided_by BIGINT UNSIGNED NULL,
                decided_at DATETIME NULL,
                PRIMARY KEY(id),
                KEY requester_status(requester_employee_id,status),
                KEY target_status(target_employee_id,status),
                KEY work_date(work_date),
                KEY status(status)
            ) $c;");
            return $table;
        }

    

        private function ensure_leave_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php'; $c=$wpdb->get_charset_collate();
            $types=$wpdb->prefix.'ews_leave_types'; $bal=$wpdb->prefix.'ews_leave_balances';
            $req=$wpdb->prefix.'ews_leave_requests'; $snap=$wpdb->prefix.'ews_leave_schedule_snapshots';
            $early=$wpdb->prefix.'ews_early_leave_requests';
            dbDelta("CREATE TABLE {$types} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, name VARCHAR(120) NOT NULL,
                active TINYINT(1) NOT NULL DEFAULT 1, deduct_balance TINYINT(1) NOT NULL DEFAULT 1,
                annual_entitlement DECIMAL(8,2) NOT NULL DEFAULT 0, paid_percent TINYINT UNSIGNED NOT NULL DEFAULT 100,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id), KEY active(active)) {$c};");
            dbDelta("CREATE TABLE {$bal} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL,
                leave_type_id BIGINT UNSIGNED NOT NULL, leave_year INT NOT NULL, entitlement DECIMAL(8,2) NOT NULL DEFAULT 0,
                used DECIMAL(8,2) NOT NULL DEFAULT 0, pending DECIMAL(8,2) NOT NULL DEFAULT 0, updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id), UNIQUE KEY employee_type_year(employee_id,leave_type_id,leave_year), KEY employee_year(employee_id,leave_year)) {$c};");
            dbDelta("CREATE TABLE {$req} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, leave_type_id BIGINT UNSIGNED NOT NULL,
                start_date DATE NOT NULL, end_date DATE NOT NULL, requested_days DECIMAL(8,2) NOT NULL DEFAULT 0,
                reason TEXT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Pending', cancellation_status VARCHAR(30) NULL,
                requested_by BIGINT UNSIGNED NOT NULL, reviewed_by BIGINT UNSIGNED NULL, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                reviewed_at DATETIME NULL, cancelled_by BIGINT UNSIGNED NULL, cancelled_at DATETIME NULL, balance_id BIGINT UNSIGNED NULL, cancel_from DATE NULL,
                PRIMARY KEY(id), KEY employee_status(employee_id,status), KEY dates(start_date,end_date), KEY type_year(leave_type_id,start_date)) {$c};");
            dbDelta("CREATE TABLE {$snap} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, leave_request_id BIGINT UNSIGNED NOT NULL, employee_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL, had_schedule TINYINT(1) NOT NULL DEFAULT 0, schedule_id BIGINT UNSIGNED NULL,
                status VARCHAR(80) NULL, note TEXT NULL, schedule_data LONGTEXT NULL,
                PRIMARY KEY(id), KEY request_date(leave_request_id,work_date), KEY employee_date(employee_id,work_date)) {$c};");
            // Leave return (3.31.161, docs/tasks/leave-return.md): the history of a leave's changes, one row per round (the employee's
            // "back at work" asked, or a return HR recorded). The leave row keeps the current round, as before.
            dbDelta(\WorkforceOne\Leave\Data\LeaveReturnSchema::sql($wpdb->prefix,$c));
            // Company holidays given back (3.31.162, docs/tasks/leave-holidays.md): one row per leave day; the unique key means a day is
            // never given back twice.
            $refunds=$wpdb->prefix.'ews_leave_holiday_refunds';
            dbDelta("CREATE TABLE {$refunds} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, leave_request_id BIGINT UNSIGNED NOT NULL, employee_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL, days DECIMAL(8,2) NOT NULL DEFAULT 1, balance_id BIGINT UNSIGNED NULL, holiday VARCHAR(190) NULL,
                created_by BIGINT UNSIGNED NOT NULL DEFAULT 0, created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id), UNIQUE KEY leave_day(leave_request_id,work_date), KEY employee(employee_id,work_date)) {$c};");
            dbDelta("CREATE TABLE {$early} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, employee_id BIGINT UNSIGNED NOT NULL, work_date DATE NOT NULL,
                leave_minutes INT UNSIGNED NOT NULL, reason TEXT NULL, status VARCHAR(30) NOT NULL DEFAULT 'Pending',
                requested_by BIGINT UNSIGNED NOT NULL, reviewed_by BIGINT UNSIGNED NULL, requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                reviewed_at DATETIME NULL, PRIMARY KEY(id), KEY employee_date(employee_id,work_date), KEY employee_status(employee_id,status)) {$c};");
            // Payroll (3.31.41): share of a day's pay kept on each leave type; existing types stay fully paid.
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            if(!in_array('paid_percent',(array)$wpdb->get_col("SHOW COLUMNS FROM {$types}",0),true))$wpdb->query("ALTER TABLE {$types} ADD COLUMN `paid_percent` TINYINT UNSIGNED NOT NULL DEFAULT 100");
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            // 3.31.99: planned / unplanned, how late an unplanned leave may be asked, what is carried to the next year.
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            $type_cols=(array)$wpdb->get_col("SHOW COLUMNS FROM {$types}",0);
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            foreach(['kind'=>"VARCHAR(20) NOT NULL DEFAULT 'planned'",'after_days'=>"SMALLINT UNSIGNED NOT NULL DEFAULT 0",'carry_mode'=>"VARCHAR(10) NOT NULL DEFAULT 'none'",'carry_max'=>"DECIMAL(8,2) NOT NULL DEFAULT 0"] as $col=>$def){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!in_array($col,$type_cols,true))$wpdb->query("ALTER TABLE {$types} ADD COLUMN `{$col}` {$def}");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            if(!in_array('carried',(array)$wpdb->get_col("SHOW COLUMNS FROM {$bal}",0),true))$wpdb->query("ALTER TABLE {$bal} ADD COLUMN `carried` DECIMAL(8,2) NOT NULL DEFAULT 0");
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            // Upgrade-safe migration for installations that already had the legacy Vacation table.
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            $req_cols=$wpdb->get_col("SHOW COLUMNS FROM {$req}",0);
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $req_defs=[
                'employee_id'=>"BIGINT UNSIGNED NOT NULL DEFAULT 0",
                'leave_type_id'=>"BIGINT UNSIGNED NOT NULL DEFAULT 0",
                'start_date'=>"DATE NOT NULL DEFAULT '1970-01-01'",
                'end_date'=>"DATE NOT NULL DEFAULT '1970-01-01'",
                'requested_days'=>"DECIMAL(8,2) NOT NULL DEFAULT 0",
                'reason'=>"TEXT NULL",
                'status'=>"VARCHAR(30) NOT NULL DEFAULT 'Pending'",
                'cancellation_status'=>"VARCHAR(30) NULL",
                'requested_by'=>"BIGINT UNSIGNED NOT NULL DEFAULT 0",
                'reviewed_by'=>"BIGINT UNSIGNED NULL",
                'requested_at'=>"DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP",
                'reviewed_at'=>"DATETIME NULL",
                'cancelled_by'=>"BIGINT UNSIGNED NULL",
                'cancelled_at'=>"DATETIME NULL",
                // Balance row the request was charged to (NULL for requests created before 3.31.1).
                'balance_id'=>"BIGINT UNSIGNED NULL",
                // "I'm back early" (3.31.158): the first day a cancellation asked during the leave cancels; NULL = the whole leave.
                'cancel_from'=>"DATE NULL",
                // 3.31.162 (docs/tasks/leave-holidays.md): the company holidays (Y-m-d, comma separated) the leave was counted without; NULL = none.
                'holidays_skipped'=>"TEXT NULL"
            ];
            foreach($req_defs as $col=>$def){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!in_array($col,$req_cols,true))$wpdb->query("ALTER TABLE {$req} ADD COLUMN `{$col}` {$def}");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
            $snap_cols=$wpdb->get_col("SHOW COLUMNS FROM {$snap}",0);
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $snap_defs=[
                'leave_request_id'=>"BIGINT UNSIGNED NOT NULL DEFAULT 0",
                'employee_id'=>"BIGINT UNSIGNED NOT NULL DEFAULT 0",
                'work_date'=>"DATE NOT NULL DEFAULT '1970-01-01'",
                'had_schedule'=>"TINYINT(1) NOT NULL DEFAULT 0",
                'schedule_id'=>"BIGINT UNSIGNED NULL",
                'status'=>"VARCHAR(80) NULL",
                'note'=>"TEXT NULL",
                'schedule_data'=>"LONGTEXT NULL"
            ];
            foreach($snap_defs as $col=>$def){
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                if(!in_array($col,$snap_cols,true))$wpdb->query("ALTER TABLE {$snap} ADD COLUMN `{$col}` {$def}");
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            // A new install starts with one leave type. Once there are types they are the administrator's: an upgrade adds none and
            // changes none, whatever they are called (3.31.229; until then every upgrade added a missing "Annual Leave" and turned off
            // "Deduct balance" of "General Leave"). A count that could not be read is not taken for "none".
            $count=$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i",$types));
            if($count!==null && (int)$count===0)$wpdb->insert($types,['name'=>'Annual Leave','active'=>1,'deduct_balance'=>1,'annual_entitlement'=>21],['%s','%d','%d','%f']);
        }
        private function ensure_vacation_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate(); $table=$wpdb->prefix.'ews_vacation_requests';
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id BIGINT UNSIGNED NOT NULL,
                start_date DATE NOT NULL, end_date DATE NOT NULL,
                requested_days INT UNSIGNED NOT NULL DEFAULT 0,
                reason TEXT NULL, status VARCHAR(20) NOT NULL DEFAULT 'Pending',
                requested_by BIGINT UNSIGNED NOT NULL, reviewed_by BIGINT UNSIGNED NULL,
                requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, reviewed_at DATETIME NULL,
                PRIMARY KEY(id), KEY employee_status(employee_id,status), KEY dates(start_date,end_date), KEY status(status)
            ) {$c};");
        }

private function ensure_break_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate(); $table=$wpdb->prefix.'ews_break_sessions';
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                work_date DATE NOT NULL,
                start_at DATETIME NOT NULL,
                end_at DATETIME NULL,
                actual_minutes INT UNSIGNED NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Open',
                duration_notified TINYINT(1) NOT NULL DEFAULT 0,
                escalation_notified TINYINT(1) NOT NULL DEFAULT 0,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id),
                KEY employee_date(employee_id,work_date),
                KEY status(status),
                KEY start_at(start_at)
            ) {$c};");
        }

        private function ensure_overtime_schema(){
        if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate(); $table=$wpdb->prefix.'ews_overtime_requests';
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                employee_id BIGINT UNSIGNED NOT NULL,
                overtime_date DATE NOT NULL,
                start_time TIME NOT NULL,
                end_time TIME NOT NULL,
                requested_minutes INT UNSIGNED NOT NULL DEFAULT 0,
                reason TEXT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'Pending',
                requested_by BIGINT UNSIGNED NOT NULL,
                reviewed_by BIGINT UNSIGNED NULL,
                requested_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                reviewed_at DATETIME NULL,
                PRIMARY KEY(id),
                KEY employee_status(employee_id,status),
                KEY overtime_date(overtime_date),
                KEY status(status)
            ) {$c};");
        }

        /**
         * Idempotency keys (3.31.46): the stored result of a request sent with a key, so a retried
         * request returns the first result instead of acting twice. The unique key makes the claim
         * atomic on any database. Rows are kept 24 hours (attendance_idempotency_cleanup()).
         */
        private function ensure_api_idempotency_schema(){
            if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate(); $table=$wpdb->prefix.'ews_api_idempotency';
            dbDelta("CREATE TABLE {$table} (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                user_id BIGINT UNSIGNED NOT NULL,
                scope VARCHAR(40) NOT NULL,
                key_hash CHAR(64) NOT NULL,
                request_hash CHAR(64) NOT NULL,
                response LONGTEXT NULL,
                created_at DATETIME NOT NULL,
                PRIMARY KEY(id),
                UNIQUE KEY user_scope_key(user_id,scope,key_hash),
                KEY created_at(created_at)
            ) {$c};");
        }

        /**
         * Native app sessions (3.31.47): device sessions, their tokens (HMACs only, never the tokens)
         * and the login attempt buckets. See includes/trait-api-auth.php.
         */
        private function ensure_api_auth_schema(){
            if($this->ews_schema_is_current())return;
            global $wpdb; require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $c=$wpdb->get_charset_collate(); $p=$wpdb->prefix;
            dbDelta("CREATE TABLE {$p}ews_api_devices (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                public_id CHAR(32) NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                installation_id VARCHAR(100) NOT NULL,
                platform VARCHAR(20) NOT NULL,
                model VARCHAR(100) NOT NULL,
                app_version VARCHAR(30) NOT NULL,
                created_at DATETIME NOT NULL,
                last_seen_at DATETIME NOT NULL,
                expires_at DATETIME NOT NULL,
                revoked_at DATETIME NULL,
                revoked_reason VARCHAR(40) NULL,
                refresh_audited_at DATETIME NULL,
                PRIMARY KEY(id),
                UNIQUE KEY public_id(public_id),
                KEY user_installation(user_id,installation_id),
                KEY expires_at(expires_at)
            ) {$c};");
            dbDelta("CREATE TABLE {$p}ews_api_tokens (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                device_id BIGINT UNSIGNED NOT NULL,
                user_id BIGINT UNSIGNED NOT NULL,
                kind VARCHAR(10) NOT NULL,
                token_hash CHAR(64) NOT NULL,
                expires_at DATETIME NOT NULL,
                created_at DATETIME NOT NULL,
                used_at DATETIME NULL,
                grace_uses TINYINT UNSIGNED NOT NULL DEFAULT 0,
                revoked_at DATETIME NULL,
                PRIMARY KEY(id),
                UNIQUE KEY token_hash(token_hash),
                KEY device_kind(device_id,kind),
                KEY expires_at(expires_at)
            ) {$c};");
            dbDelta("CREATE TABLE {$p}ews_api_rate_limits (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                bucket VARCHAR(20) NOT NULL,
                key_hash CHAR(64) NOT NULL,
                window_start DATETIME NOT NULL,
                count INT UNSIGNED NOT NULL DEFAULT 0,
                PRIMARY KEY(id),
                UNIQUE KEY bucket_key(bucket,key_hash),
                KEY window_start(window_start)
            ) {$c};");
        }

        /** @var string[] errors a step kept itself, because its later queries clear $wpdb->last_error */
        private $ews_step_errors=[];

        private function ews_schema_target(){ return '3.31.225'; }   // 3.31.225: Sign In before the shift: ews_shift_versions.sign_in_early_minutes
        // 3.31.216: Achievements by year: ews_employee_achievements.period and its key
        // 3.31.169: Schedule change requests: ews_schedule_change_requests, ews_schedule_change_days; the Schedule Change workflow row
        // 3.31.166: System messages: the new capability ews_manage_messages reaches the roles (no table change)
        // 3.31.162: Company holidays are not leave days: ews_leave_holiday_refunds, ews_leave_requests.holidays_skipped
        // 3.31.161: Leave return: leave change rounds (ews_leave_changes), approval rounds (ews_approval_requests.entity_round), snapshot day key

        /*
         * True once maybe_upgrade_schema() has completed for the current schema
         * target. Every ensure_*_schema() routine returns early when this is true,
         * so request paths never run SHOW TABLES / SHOW COLUMNS / dbDelta.
         * To ship a schema change: update the ensure_* routine and bump
         * ews_schema_target().
         */
        private function ews_schema_is_current(){
            return $this->option('ews_schema_version')===$this->ews_schema_target();
        }

        private function maybe_upgrade_schema(){
            $target=$this->ews_schema_target();
            $done=$this->option('ews_schema_version');
            if($done===$target)return;
            // A failed update is tried again after 10 minutes, not on every request (3.31.92).
            if(get_transient('ews_schema_retry'))return;
            // One request per site runs the upgrade (3.31.151): right after an update several requests arrive together, and
            // two running the same ALTERs at once fail each other (a false "failed" notice, a duplicate Annual Leave type).
            // One that waited reads the version again and stops if the other finished or failed; one that could not get the
            // lock in time carries on as before, on the old schema, and tries on its next request. Unlocked where GET_LOCK is
            // not there (SQLite), as before.
            $this->ews_with_lock('schema',function()use($target){
                foreach(['ews_schema_version','alloptions','notoptions','_transient_ews_schema_retry','_transient_timeout_ews_schema_retry'] as $k)wp_cache_delete($k,'options');
                if($this->option('ews_schema_version')===$target || get_transient('ews_schema_retry'))return;
                $this->upgrade_schema_locked($target);
            },'busy',max(0,(int)apply_filters('ews_schema_lock_wait',10)));
        }

        /**
         * Before tables are made: the ones pay is worked out from that this site had and that are gone (3.31.231, docs/tasks/money-atomic.md §13). Whatever makes them again
         * makes them empty, and then nothing would show that a month's figures are not complete any more. So they are written down here, and lost_tables_remade()
         * says afterwards which were made; also when the request that made them never got that far. One query.
         * @return list<string>|null the ones not there now, without the prefix; null on a new site
         */
        private static function lost_tables(){
            global $wpdb;
            $had=(string)get_option('ews_schema_version','');
            if($had===''){   // a new site, or somebody who has no backup has them made again on purpose: nothing is said of them
                $note=(array)get_option('ews_tables_remade',[]);
                if(isset($note['lost'])){unset($note['lost']);if($note)update_option('ews_tables_remade',$note,false);else delete_option('ews_tables_remade');}
                return null;
            }
            if(version_compare($had,\WorkforceOne\Support\SchemaCheck::MONEY_SINCE,'<'))return null;
            $there=self::tables_there();
            if($there===null)return null;   // not read: nobody knows
            $all=\WorkforceOne\Support\SchemaCheck::MONEY;
            if(get_option('ews_journey_made'))$all=array_merge($all,\WorkforceOne\Support\SchemaCheck::MONEY_MADE);
            $note=(array)get_option('ews_tables_remade',[]);$before=array_map('strval',(array)($note['lost']??[]));
            $gone=array_values(array_diff($all,$there));
            $lost=array_values(array_unique(array_merge($before,$gone)));
            if($lost!==$before)update_option('ews_tables_remade',array_merge($note,['lost'=>$lost]),false);
            return $gone;
        }

        /** @return list<string>|null this site's tables without the prefix; null: not read */
        private static function tables_there(){
            global $wpdb;$wpdb->last_error='';
            $there=array_map(function($t)use($wpdb){return strtolower(substr((string)$t,strlen($wpdb->prefix)));},(array)$wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix.'ews_').'%')));
            return $wpdb->last_error===''?$there:null;
        }

        /**
         * After it: the ones that are there now were made again, and that is said once. One noted by an earlier request that is there and has rows was restored; one that is
         * still not there stays noted, as lost. @param list<string>|null $gone lost_tables()
         */
        private static function lost_tables_remade(?array $gone){
            global $wpdb;
            $note=(array)get_option('ews_tables_remade',[]);$lost=array_map('strval',(array)($note['lost']??[]));
            $there=$gone!==null&&$lost?self::tables_there():null;
            if($there===null)return;
            $made=[];
            foreach(array_intersect($lost,$there) as $t){
                // Those that get rows as they are made cannot be told from restored ones: a warning too many is the safe side.
                if(in_array($t,$gone,true) || in_array($t,['ews_leave_types','ews_shift_versions','ews_employee_shift_periods'],true)){$made[]=$t;continue;}
                $row=$wpdb->get_var($wpdb->prepare("SELECT 1 FROM %i LIMIT 1",$wpdb->prefix.$t));
                if($wpdb->last_error!=='')return;   // not read: looked at again the next time tables are made
                if($row===null)$made[]=$t;
            }
            $note['lost']=array_values(array_diff($lost,$there));
            if($made)$note=['at'=>current_time('mysql'),'tables'=>array_values(array_unique(array_merge((array)($note['tables']??[]),$made)))]+$note;
            if(!$note['lost'])unset($note['lost']);
            if($note)update_option('ews_tables_remade',$note,false);else delete_option('ews_tables_remade');
            if($made)$wpdb->insert($wpdb->prefix.'ews_audit_log',['user_id'=>get_current_user_id(),'action'=>'tables_remade','entity'=>'settings','entity_id'=>0,'created_at'=>current_time('mysql'),
                'details'=>'Tables of this site\'s records were missing from the database and were made again, empty: '.implode(', ',$made).'. What was in them is not there. Restore them from a backup before a payroll month is closed. Once that is done, deleting the option ews_tables_remade ends the warning.']);
        }

        /** maybe_upgrade_schema()'s work, run by the request that holds the 'schema' lock. */
        private function upgrade_schema_locked($target){
            $lost=self::lost_tables();
            // The base tables come from activate(). If this runs before activation has
            // created them (e.g. WP-CLI loads the plugin before the activation hook), create
            // them now; otherwise the column upgrades below would be skipped yet marked done.
            global $wpdb;
            if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$this->employees))!==$this->employees)self::activate();
            else self::base_tables();   // indexes added to the base tables reach installed sites (3.31.73)

            /* Existing schema routines are retained; they now run only once
               when the plugin schema version changes. Each one's database errors are collected
               (3.31.92): the version is marked done only when every step worked. */
            $failed=[];$this->ews_step_errors=[];
            $step=function($name,callable $fn)use($wpdb,&$failed){
                $wpdb->last_error='';
                $fn();
                if($wpdb->last_error!=='')$failed[]=$name.': '.$wpdb->last_error;
            };
            foreach(['ensure_time_feature_schema','ensure_schedule_config_schema','ensure_employee_email_column','ensure_employee_profile_schema',
                'ensure_employee_attendance_schema','ensure_roles_permissions','ensure_vacation_schema','ensure_overtime_schema','ensure_break_schema',
                'ensure_tasks_schema','ensure_notifications_schema','ensure_approval_schema','ensure_teams_schema','ensure_departments_schema',
                'ensure_auto_attendance_schema','ensure_achievements_schema','ensure_polls_schema','ensure_swap_schema','ensure_leave_schema',
                'ensure_push_schema','ensure_recognition_schema','ensure_payroll_schema','ensure_api_idempotency_schema','ensure_api_auth_schema',
                'ews_v321_ensure_locations_table','ews_v321_ensure_employee_map','ensure_branches_schema','ensure_corrections_schema','ensure_dw_schema',
                'ensure_evidence_schema','ensure_org_moves_schema','ensure_substitutes_schema','ensure_shift_history_schema','ensure_advances_schema',
                'ensure_hr_letters_schema','ensure_schedule_change_schema'] as $m){
                $step($m,$m==='ensure_notifications_schema'?function(){$this->ensure_notifications_schema(true);}:function()use($m){$this->$m();});
            }
            if(get_option('ews_feature_tasks',null)===null)update_option('ews_feature_tasks',false,false);
            if(get_option('ews_presence_qr_signin',null)===null)update_option('ews_presence_qr_signin',false,false);
            if(get_option('ews_presence_verification',null)===null)update_option('ews_presence_verification',false,false);
            if(method_exists($this,'ensure_presence_schema'))$step('ensure_presence_schema',function(){$this->ensure_presence_schema();});
            $this->repair_stale_location_integrity();
            self::lost_tables_remade($lost);
            // And what the steps were for is there: the core tables and the columns added to them later.
            foreach(\WorkforceOne\Support\SchemaCheck::missing($this->ews_schema_tables(),$this->ews_schema_columns()) as $m)$failed[]='missing '.$m;
            foreach($this->ews_step_errors as $m)$failed[]=$m;
            foreach(\WorkforceOne\Support\SchemaCheck::wrongKeys($this->ews_schema_keys()) as $m)$failed[]=$m;
            if($failed){
                // Not marked done: tried again in 10 minutes, and the administrator is told what failed.
                update_option('ews_schema_failed',['at'=>current_time('mysql'),'target'=>$target,'errors'=>array_slice($failed,0,10)],false);
                set_transient('ews_schema_retry',1,10*MINUTE_IN_SECONDS);
                return;
            }
            delete_option('ews_schema_failed');
            update_option('ews_schema_version',$target,false);
        }

        /** The plugin's tables that exist (without the prefix). @return string[] */
        private function ews_schema_tables(){
            global $wpdb;
            $n=strlen($wpdb->prefix);
            return array_map(function($t)use($n){return substr((string)$t,$n);},(array)$wpdb->get_col($wpdb->prepare("SHOW TABLES LIKE %s",$wpdb->esc_like($wpdb->prefix.'ews_').'%')));
        }

        /** The columns of the tables SchemaCheck looks at. @return array<string,string[]> */
        private function ews_schema_columns(){
            global $wpdb;
            $out=[];
            foreach(array_keys(\WorkforceOne\Support\SchemaCheck::COLUMNS) as $t){
                $full=$wpdb->prefix.$t;
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix, columns and definitions from fixed lists in the code
                $out[$t]=$wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$full))===$full?array_map('strtolower',(array)$wpdb->get_col("SHOW COLUMNS FROM {$full}",0)):[];
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            }
            return $out;
        }

        /** The key names of the tables SchemaCheck::KEYS looks at (none on SQLite, whose keys are not swapped). @return array<string,string[]> */
        private function ews_schema_keys(){
            global $wpdb;
            $out=[];
            if(defined('DB_ENGINE') && DB_ENGINE==='sqlite')return $out;
            foreach(array_keys(\WorkforceOne\Support\SchemaCheck::KEYS) as $t){
                $full=$wpdb->prefix.$t;
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter,WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- schema upkeep on the plugin's own tables: names from $wpdb->prefix and a fixed list
                if($wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s",$full))===$full)$out[$t]=(array)$wpdb->get_col("SHOW INDEX FROM {$full}",2);
            }
            return $out;
        }

        /** The warning while the database update has not finished (on Workforce One pages, for administrators). */
        public function ews_schema_notice(){
            if(!current_user_can('manage_options'))return;
            $page=sanitize_key($_GET['page']??''); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- which page is open
            if(strpos($page,'ews31')!==0)return;
            $r=get_option('ews_tables_remade');
            if(is_array($r) && !empty($r['tables']) && strtotime((string)($r['at']??''))>strtotime(current_time('mysql'))-60*DAY_IN_SECONDS){
                echo '<div class="notice notice-error" data-tables-remade><p><strong>'.esc_html__('Some of this site\'s records are missing.','workforce-one').'</strong> '
                    .esc_html(sprintf(/* translators: 1: date and time, 2: names of database tables */__('These tables were not in the database on %1$s and were made again, empty: %2$s. Restore them from a backup before you close a payroll month.','workforce-one'),(string)$r['at'],implode(', ',(array)$r['tables']))).'</p></div>';
            }
            $f=get_option('ews_schema_failed');
            if(!is_array($f) || empty($f['errors']))return;
            echo '<div class="notice notice-error" data-schema-failed><p><strong>'.esc_html__('The Workforce One database update did not finish.','workforce-one').'</strong> '
                .esc_html__('It is tried again every 10 minutes. If this stays, send this to your host or developer:','workforce-one').'</p><ul style="list-style:disc;margin-left:20px">';
            foreach((array)$f['errors'] as $e)echo '<li><code>'.esc_html((string)$e).'</code></li>';
            echo '</ul></div>';
        }

        /**
         * One-time repair (3.31.28): sites not on UTC compared the phone's UTC location time with local
         * time, so fresh locations were saved as "unreliable / stale_timestamp" (3 hours off in Cairo).
         * Re-evaluate those rows against the event's own time in UTC; rows that really were stale stay so.
         */
        private function repair_stale_location_integrity(){
            if($this->option('ews_integrity_repair_done'))return;
            global $wpdb;
            $last=0;
            do{
                $rows=$wpdb->get_results($wpdb->prepare("SELECT id,event_at,latitude,longitude,accuracy,location_timestamp FROM %i WHERE integrity_reason='stale_timestamp' AND location_timestamp IS NOT NULL AND id>%d ORDER BY id ASC LIMIT 500",$this->time_logs,$last));
                foreach((array)$rows as $r){
                    $last=(int)$r->id;
                    $utc=strtotime(get_gmt_from_date($r->event_at).' UTC');
                    if(!$utc)continue;
                    [$st,$why]=\WorkforceOne\Attendance\LocationAssessment::integrity($r->latitude!==null?(float)$r->latitude:null,$r->longitude!==null?(float)$r->longitude:null,$r->accuracy!==null?(float)$r->accuracy:null,(int)$r->location_timestamp,$utc,null);
                    if($why!=='stale_timestamp')$wpdb->update($this->time_logs,['integrity_status'=>$st,'integrity_reason'=>$why],['id'=>(int)$r->id]);
                }
            }while($rows && count($rows)===500);
            update_option('ews_integrity_repair_done',1,false);
        }

    private function ensure_schedule_config_schema(){
        if($this->ews_schema_is_current())return;
        global $wpdb;
        $table=$wpdb->prefix.'ews_face_profiles';
        $charset=$wpdb->get_charset_collate();
        $sql="CREATE TABLE IF NOT EXISTS {$table} (
          id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
          employee_id bigint(20) unsigned NOT NULL,
          face_template longtext NOT NULL,
          model_version varchar(100) NOT NULL DEFAULT '',
          status varchar(20) NOT NULL DEFAULT 'active',
          enrolled_at datetime NOT NULL,
          updated_at datetime NOT NULL,
          PRIMARY KEY (id), UNIQUE KEY employee_id (employee_id), KEY status (status)
        ) {$charset};";
        require_once ABSPATH.'wp-admin/includes/upgrade.php'; dbDelta($sql);


            if(get_option('ews_feature_overtime',null)===null)update_option('ews_feature_overtime',false,false);
            if(get_option('ews_feature_face_signin',null)===null)update_option('ews_feature_face_signin',false,false);
            if(get_option('ews_face_signin_settings',null)===null)update_option('ews_face_signin_settings',array(),false);
            
            global $wpdb;
            $version=$this->option('ews_schedule_config_schema');
            require_once ABSPATH.'wp-admin/includes/upgrade.php';
            $charset=$wpdb->get_charset_collate();
            $calendar=$wpdb->prefix.'ews_company_calendar';
            dbDelta("CREATE TABLE $calendar (
                id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                event_date DATE NOT NULL,
                title VARCHAR(190) NOT NULL,
                event_type VARCHAR(40) NOT NULL DEFAULT 'general_leave',
                active TINYINT(1) NOT NULL DEFAULT 1,
                created_by BIGINT UNSIGNED NULL,
                created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY(id),
                KEY event_date(event_date),
                KEY active(active)
            ) $charset;");
            if(!$version){
                update_option('ews_schedule_types_config',$this->default_schedule_types_config(),false);
                update_option('ews_working_days',$this->default_working_days(),false);
            }else{
                $types=$this->option('ews_schedule_types_config');
                if(!is_array($types)||empty($types))update_option('ews_schedule_types_config',$this->default_schedule_types_config(),false);
                $days=get_option('ews_working_days',null); if(!is_array($days))update_option('ews_working_days',$this->default_working_days(),false);
            }
            if($version!=='3.6.0')update_option('ews_schedule_config_schema','3.6.0',false);
        }
}
