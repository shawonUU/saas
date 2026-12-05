<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/** MySQL BEFORE/AFTER row hooks avoid bypass via Eloquent ->create, query builder or SQL. */
class ApprovalTriggerService
{
    private function quote(string $id): string { return '`'.str_replace('`','``',$id).'`'; }
    private function trigger(string $table,string $kind): string { return 'saas_ap_'.substr(sha1($table),0,18).'_'.$kind; }
    public function sync(): array
    {
        if(DB::getDriverName()!=='mysql') throw new RuntimeException('Approval row hooks require MySQL/MariaDB.');
        if(!Schema::hasTable('approval_requests')) throw new RuntimeException('Run approval migrations first.');
        $registry=app(ApprovalRegistry::class);
        if(!Schema::hasTable('master_data_requests'))throw new RuntimeException('Run Phase 5A migration before synchronizing approval triggers.');
        $retired=$registry->retiredTriggerTables();
        if(DB::table('approval_requests')->whereIn('subject_table',$retired)->where('approval_status','Pending')->exists())throw new RuntimeException('Resolve old master approvals before retiring triggers.');
        foreach($retired as $table)foreach(['bi','ai','bu'] as $kind)DB::unprepared('DROP TRIGGER IF EXISTS '.$this->quote($this->trigger($table,$kind)));
        $created=[];
        foreach(app(ApprovalRegistry::class)->triggerTables() as $table) {
            if(!Schema::hasTable($table)) continue;
            $cols=Schema::getColumnListing($table);
            foreach(['id','business_id','approval_status'] as $required) if(!in_array($required,$cols,true)) throw new RuntimeException("{$table} missing {$required}; review schema before enabling approval.");
            $quoted=$this->quote($table);$target="@saas_approval_target_table = '".$table."'";
            foreach(['bi','ai','bu'] as $kind) DB::unprepared('DROP TRIGGER IF EXISTS '.$this->quote($this->trigger($table,$kind)));
            $before='CREATE TRIGGER '.$this->quote($this->trigger($table,'bi')).' BEFORE INSERT ON '.$quoted.' FOR EACH ROW BEGIN '
                .'IF '.$target.' THEN '
                .'SET NEW.`approval_status` = IF(COALESCE(@saas_approval_required,0)=1,\'Pending\',\'Approved\'); '
                .(in_array('approved_at',$cols,true) ? 'IF COALESCE(@saas_approval_required,0)=1 THEN SET NEW.`approved_at`=NULL; END IF; ':'')
                .(in_array('approved_by',$cols,true) ? 'IF COALESCE(@saas_approval_required,0)=1 THEN SET NEW.`approved_by`=NULL; END IF; ':'')
                .(in_array('is_active',$cols,true) ? 'IF COALESCE(@saas_approval_required,0)=1 THEN SET @saas_approval_desired_active=NEW.`is_active`; SET NEW.`is_active`=0; END IF; ':'')
                .'END IF; END';
            DB::unprepared($before);
            $after='CREATE TRIGGER '.$this->quote($this->trigger($table,'ai')).' AFTER INSERT ON '.$quoted.' FOR EACH ROW BEGIN '
                .'IF '.$target.' AND COALESCE(@saas_approval_required,0)=1 AND NEW.`approval_status`=\'Pending\' THEN '
                .'INSERT INTO `approval_requests` (`business_id`,`workflow_id`,`subject_table`,`subject_id`,`requested_by`,`approval_status`,`current_step`,`desired_active`,`created_at`,`updated_at`) '
                .'VALUES (NEW.`business_id`, @saas_approval_workflow_id, \''.$table.'\', CAST(NEW.`id` AS CHAR), @saas_actor_id, \'Pending\', 1, @saas_approval_desired_active, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP); '
                .'END IF; END';
            DB::unprepared($after);
            // Protect a pending/rejected record from reactivation via ordinary edit endpoints.
            // Only the approval decision service may finalize a Pending record.
            $hasRequest='EXISTS(SELECT 1 FROM `approval_requests` WHERE `business_id`=OLD.`business_id` '
                .'AND `subject_table`=\''.$table.'\' AND `subject_id`=CAST(OLD.`id` AS CHAR) LIMIT 1)';
            $update='CREATE TRIGGER '.$this->quote($this->trigger($table,'bu')).' BEFORE UPDATE ON '.$quoted.' FOR EACH ROW BEGIN '
                .'IF '.$hasRequest.' AND OLD.`approval_status`=\'Pending\' AND NEW.`approval_status`<>\'Pending\' AND COALESCE(@saas_approval_finalize,0)<>1 THEN '
                .'SIGNAL SQLSTATE \'45000\' SET MESSAGE_TEXT=\'Use approval workflow to finalize a pending record\'; END IF; '
                .(in_array('is_active',$cols,true) ? 'IF '.$hasRequest.' AND NEW.`approval_status` IN (\'Pending\',\'Rejected\',\'Cancelled\') THEN SET NEW.`is_active`=0; END IF; ' : '')
                .'END';
            DB::unprepared($update);$created[]=$table;
        }
        return $created;
    }
    public function verify(): array
    {
        if(DB::getDriverName()!=='mysql') return ['error'=>'mysql_only'];
        $missing=[];
        foreach(app(ApprovalRegistry::class)->triggerTables() as $table) {
            if(!Schema::hasTable($table))continue;
            foreach(['bi','ai','bu'] as $kind) {
                $n=$this->trigger($table,$kind);
                if(!DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::getDatabaseName())->where('TRIGGER_NAME',$n)->exists()) $missing[]=$n;
            }
        }
        foreach(app(ApprovalRegistry::class)->retiredTriggerTables() as $table)foreach(['bi','ai','bu'] as $kind){
            $n=$this->trigger($table,$kind);
            if(DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::getDatabaseName())->where('TRIGGER_NAME',$n)->exists())$missing[]='Retired trigger still installed: '.$n;
        }
        // Refuse a false clean result when an unexpected historical saas_ap_ trigger remains.
        $expected=[];foreach(app(ApprovalRegistry::class)->triggerTables() as $table)foreach(['bi','ai','bu'] as $kind)$expected[]=$this->trigger($table,$kind);
        foreach(DB::table('information_schema.TRIGGERS')->where('TRIGGER_SCHEMA',DB::getDatabaseName())->whereRaw('LEFT(TRIGGER_NAME,8) = ?',['saas_ap_'])->pluck('TRIGGER_NAME') as $name)if(!in_array($name,$expected,true))$missing[]='Unexpected legacy trigger: '.$name;
        return array_values(array_unique($missing));
    }
}
