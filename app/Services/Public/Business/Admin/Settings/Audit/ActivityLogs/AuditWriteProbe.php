<?php
namespace App\Services\Public\Business\Admin\Settings\Audit\ActivityLogs;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Throwable;

/** Transaction is always rolled back, including test audit_logs. No lasting business data. */
class AuditWriteProbe
{
    public function run(): array
    {
        if(DB::getDriverName()!=='mysql')return ['ok'=>false,'message'=>'MySQL/MariaDB required'];
        if(!Schema::hasTable('audit_capture_probes')||!Schema::hasTable('audit_logs'))return ['ok'=>false,'message'=>'Run all migrations before audit:diagnose'];
        $connection=DB::connection();$connection->beginTransaction();
        try {
            $businessId=DB::table('businesses')->orderBy('id')->value('id');
            $nonce='probe-'.Str::uuid();
            $id=DB::table('audit_capture_probes')->insertGetId(['business_id'=>$businessId,'nonce'=>$nonce,'created_at'=>now(),'updated_at'=>now()]);
            $created=DB::table('audit_logs')->where('subject_table','audit_capture_probes')->where('subject_id',(string)$id)->where('action','created')->exists();
            DB::table('audit_capture_probes')->where('id',$id)->update(['nonce'=>$nonce.'-updated','updated_at'=>now()]);
            $updated=DB::table('audit_logs')->where('subject_table','audit_capture_probes')->where('subject_id',(string)$id)->where('action','updated')->exists();
            DB::table('audit_capture_probes')->where('id',$id)->delete();
            $deleted=DB::table('audit_logs')->where('subject_table','audit_capture_probes')->where('subject_id',(string)$id)->where('action','deleted')->exists();
            $connection->rollBack();
            return ['ok'=>$created&&$updated&&$deleted,'created'=>$created,'updated'=>$updated,'deleted'=>$deleted,'rolled_back'=>true];
        } catch(Throwable $error) {
            if($connection->transactionLevel()>0)$connection->rollBack();
            return ['ok'=>false,'message'=>$error->getMessage(),'rolled_back'=>true];
        }
    }
}
