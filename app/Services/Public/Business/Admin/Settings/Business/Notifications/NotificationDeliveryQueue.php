<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Only notification transport rows are touched; business posting is never retried here. */
final class NotificationDeliveryQueue
{
    public const TABLE='business_notification_deliveries';
    public const MAX_ATTEMPTS=3;
    public const STALE_MINUTES=15;
    public const MAX_AGE_HOURS=24;
    public const RECOVERY_LIMIT=200;

    public static function interruptedStatus(string $channel,int $attempts,bool $fresh): string
    {return $channel==='pusher'&&$attempts<self::MAX_ATTEMPTS&&$fresh?'queued':'uncertain';}

    public static function exceptionStatus(string $channel,int $attempts,bool $transportStarted): string
    {
        if(!$transportStarted)return $attempts<self::MAX_ATTEMPTS?'queued':'failed';
        return self::interruptedStatus($channel,$attempts,true);
    }

    public function claim(bool $oldestFirst=false): ?object
    {
        return DB::transaction(function()use($oldestFirst){
            $q=DB::table(self::TABLE)->where('status','queued')->where('available_at','<=',now())->where('created_at','>=',now()->subHours(self::MAX_AGE_HOURS))->where('attempts','<',self::MAX_ATTEMPTS);
            if(!$oldestFirst)$q->orderByDesc('priority');
            $j=$q->orderBy('id')->lockForUpdate()->first();if(!$j)return null;
            $token=(string)Str::uuid();$claimed=now();
            $updated=DB::table(self::TABLE)->where('id',$j->id)->where('status','queued')->update(['status'=>'processing','claimed_at'=>$claimed,'claim_token'=>$token,'attempts'=>$j->attempts+1,'updated_at'=>$claimed]);
            if(!$updated)return null;
            $j->claim_token=$token;$j->claimed_at=$claimed;$j->attempts++;return $j;
        },3);
    }

    public function finish(object $job,string $status,?string $failure,array $receipt=[]): bool
    {
        $now=now();
        $fields=['status'=>$status,'failure_code'=>$failure,'available_at'=>$now->copy()->addSeconds(30*$job->attempts),'accepted_at'=>$status==='accepted'?$now:null,'updated_at'=>$now,'claim_token'=>null];
        if($status==='queued')$fields['claimed_at']=null;
        // Provider receipt comes only from a server-side adapter, never an HTTP client.
        if($receipt)$fields+=['provider_sid'=>$receipt['sid'],'provider_status'=>$receipt['status'],'provider_error_code'=>$receipt['error_code'],'provider_checked_at'=>$now,'provider_next_check_at'=>NotificationMaintenance::nextCheck($receipt['status'],$job->channel)];
        return DB::table(self::TABLE)->where('id',$job->id)->where('status','processing')->where('claim_token',$job->claim_token)->update($fields)===1;
    }

    private function stale($at)
    {return DB::table(self::TABLE)->where('status','processing')->where(fn($q)=>$q->whereNull('claimed_at')->orWhere('claimed_at','<',$at));}
    private function expired($at)
    {return DB::table(self::TABLE)->where('status','queued')->where('created_at','<',$at);}
    private function exhausted()
    {return DB::table(self::TABLE)->where('status','queued')->where('attempts','>=',self::MAX_ATTEMPTS);}

    public function counts(?int $businessId=null): array
    {
        $now=now();$scope=fn($q)=>$businessId===null?$q:$q->where('business_id',$businessId);
        $due=$scope(DB::table(self::TABLE)->where('status','queued')->where('available_at','<=',$now));
        return ['due'=>(clone $due)->count(),'oldest_due'=>(clone $due)->min('available_at'),'stale'=>$scope($this->stale($now->copy()->subMinutes(self::STALE_MINUTES)))->count(),'expired'=>$scope($this->expired($now->copy()->subHours(self::MAX_AGE_HOURS)))->count(),'exhausted'=>$scope($this->exhausted())->count(),'uncertain'=>$scope(DB::table(self::TABLE)->where('status','uncertain'))->count()];
    }

    /** Bounded recovery; CAS prevents an old worker overwriting a new claim. No provider I/O. */
    public function recover(): array
    {
        $now=now();$staleAt=$now->copy()->subMinutes(self::STALE_MINUTES);$freshAt=$now->copy()->subHours(self::MAX_AGE_HOURS);
        $result=['requeued'=>0,'uncertain'=>0,'expired'=>0,'exhausted'=>0];
        foreach($this->stale($staleAt)->orderBy('id')->limit(self::RECOVERY_LIMIT)->get(['id','channel','attempts','claimed_at','claim_token','created_at']) as $j){
            if(app()->isDownForMaintenance())return $result;
            $status=self::interruptedStatus($j->channel,(int)$j->attempts,$j->created_at!==null&&\Illuminate\Support\Carbon::parse($j->created_at)->gte($freshAt));
            $q=$this->stale($staleAt)->where('id',$j->id)->where('claim_token',$j->claim_token)->where('claimed_at',$j->claimed_at);
            $fields=['status'=>$status,'failure_code'=>'worker_interrupted','claim_token'=>null,'updated_at'=>$now];
            if($status==='queued')$fields+=['claimed_at'=>null,'available_at'=>$now->copy()->addSeconds(30*max(1,$j->attempts))];
            $result[$status==='queued'?'requeued':'uncertain']+=$q->update($fields);
        }
        foreach(['expired'=>$this->expired($freshAt),'exhausted'=>$this->exhausted()] as $key=>$query){
            if(app()->isDownForMaintenance())break;
            $ids=(clone $query)->orderBy('id')->limit(self::RECOVERY_LIMIT)->pluck('id');
            if($ids->isNotEmpty())$result[$key]+=$query->whereIn('id',$ids)->update(['status'=>$key==='expired'?'skipped':'failed','failure_code'=>$key==='expired'?'expired_before_dispatch':'attempt_limit_reached','claim_token'=>null,'updated_at'=>$now]);
        }
        return $result;
    }
}
