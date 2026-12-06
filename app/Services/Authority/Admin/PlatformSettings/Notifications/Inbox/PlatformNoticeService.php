<?php
namespace App\Services\Authority\Admin\PlatformSettings\Notifications\Inbox;
use App\Models\{Business,BusinessSubscription,BusinessUser};
use App\Services\Authority\Admin\PlatformSettings\Notifications\Templates\PlatformTemplates;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationService;
use Illuminate\Support\Facades\{DB,Schema};
use Carbon\CarbonImmutable;
final class PlatformNoticeService
{
    public const TABLE='authority_notification_events';
    public static function ready(): bool {return Schema::hasTable(self::TABLE)&&Schema::hasTable('authority_notification_scan')&&Schema::hasTable('authority_notification_reads')&&Schema::hasTable('authority_notification_templates')&&Schema::hasTable('authority_notification_states');}
    public static function businessState(Business $b): string
    {return match($b->approval_status){'Pending'=>'pending','Rejected'=>'rejected','Cancelled'=>'cancelled','Approved'=>$b->is_active?'approved':'suspended',default=>'pending'};}
    public static function subscriptions(Business $b)
    {
        if(!$b->category||!$b->category->is_active||$b->category->approval_status!=='Approved')return collect();
        return BusinessSubscription::query()->with('plan')->where('business_id',$b->id)->where('subscription_status','active')->where('is_active',true)->whereNull('canceled_at')->where(fn($q)=>$q->whereNull('starts_at')->orWhere('starts_at','<=',now()))->latest('starts_at')->latest('id')->get()->filter(fn($s)=>$s->plan&&(int)$s->plan->business_category_id===(int)$b->category_id&&$s->plan->is_active&&$s->plan->approval_status==='Approved');
    }
    public static function currentSubscription(Business $b): ?BusinessSubscription
    {return self::subscriptions($b)->first(fn($s)=>!$s->ends_at||$s->ends_at->gt(now()));}
    public static function expiryKey(string $kind,int $id,string $end): string {return $kind.':'.$id.':'.$end;}
    private function event(Business $b,string $kind,string $key,bool $owner=false,?BusinessSubscription $subscription=null): void
    {
        $payload=PlatformTemplates::get($kind);
        DB::table(self::TABLE)->insertOrIgnore($payload+['business_id'=>$b->id,'kind'=>$kind,'event_key'=>hash('sha256',$b->id.':'.$key),'priority'=>str_starts_with($kind,'subscription.')?1:0,'subscription_id'=>$subscription?->id,'subscription_end'=>$subscription?->ends_at,'owner_pending'=>$owner,'created_at'=>now()]);
    }
    private function observe(Business $b,object $scan): void
    {
        $state=self::businessState($b);
        $old=DB::table('authority_notification_states')->where('business_id',$b->id)->lockForUpdate()->first();
        $revision=(int)($old->revision??0);
        if(!$old&&$b->created_at&&$b->created_at->gte(CarbonImmutable::parse($scan->activated_at)))$this->event($b,'business.registered','registered');
        if(($old&&$old->state!==$state)||(!$old&&($state==='pending'||($b->created_at&&$b->created_at->gte(CarbonImmutable::parse($scan->activated_at)))))){
            $revision++;$this->event($b,'business.'.$state,'state:'.$revision.':'.$state,$state==='approved');
        }
        DB::table('authority_notification_states')->upsert([['business_id'=>$b->id,'state'=>$state,'revision'=>$revision,'updated_at'=>now()]],['business_id'],['state','revision','updated_at']);
        if($state!=='approved')return;
        $subscriptions=self::subscriptions($b);$active=$subscriptions->first(fn($s)=>!$s->ends_at||$s->ends_at->gt(now()));
        if($active&&$active->ends_at&&$active->ends_at->lte(now()->addDays(7))){$kind='subscription.expiring';$this->event($b,$kind,self::expiryKey($kind,$active->id,$active->ends_at->format('Y-m-d H:i:s')),true,$active);}
        if(!$active&&($oldPlan=$subscriptions->first())&&$oldPlan->ends_at&&$oldPlan->ends_at->lte(now())){$kind='subscription.expired';$this->event($b,$kind,self::expiryKey($kind,$oldPlan->id,$oldPlan->ends_at->format('Y-m-d H:i:s')),false,$oldPlan);}
    }
    public function scan(): int
    {
        if(!self::ready())throw new \RuntimeException('Phase 7 migration required.');
        // Bounded rotating scan, durable cursor. Transaction lock also protects concurrent commands.
        return DB::transaction(function(){
            $scan=DB::table('authority_notification_scan')->where('id',1)->lockForUpdate()->first();if(!$scan)throw new \RuntimeException('Scan state missing.');
            $businesses=Business::where('id','>',$scan->cursor)->orderBy('id')->limit(100)->get();
            foreach($businesses as $b)$this->observe($b,$scan);
            DB::table('authority_notification_scan')->where('id',1)->update(['cursor'=>$businesses->count()<100?0:$businesses->last()->id,'last_success_at'=>now()]);return $businesses->count();
        },3);
    }
    public function publish(NotificationService $service): int
    {
        $ids=DB::table(self::TABLE)->where('owner_pending',true)->whereNull('owner_synced_at')->where(fn($q)=>$q->whereNull('retry_at')->orWhere('retry_at','<=',now()))->orderBy('id')->limit(100)->pluck('id');$count=0;$error=false;
        foreach($ids as $id){
            if(app()->isDownForMaintenance())break;
            try{DB::transaction(function()use($id,$service,&$count){
                $e=DB::table(self::TABLE)->where('id',$id)->lockForUpdate()->first();if(!$e||$e->owner_synced_at||!$e->owner_pending||($e->retry_at&&CarbonImmutable::parse($e->retry_at)->gt(now())))return;
                $b=Business::where('is_active',true)->where('approval_status','Approved')->find($e->business_id);$sent=0;
                $eligible=$b&&CarbonImmutable::parse($e->created_at)->gte(now()->subDays(7));
                if($eligible&&$e->kind==='subscription.expiring'){$active=self::currentSubscription($b);$eligible=$active&&(int)$active->id===(int)$e->subscription_id&&$active->ends_at&&$active->ends_at->format('Y-m-d H:i:s')===CarbonImmutable::parse($e->subscription_end)->format('Y-m-d H:i:s')&&$active->ends_at->gt(now())&&$active->ends_at->lte(now()->addDays(7));}
                if($eligible){
                    BusinessUser::where('business_id',$b->id)->where('user_id',$b->owner_id)->where('is_active',true)->where('approval_status','Approved')->with('role')->orderBy('id')->chunkById(100,function($users)use($b,$e,$service,&$sent){
                        foreach($users as $u)if($u->isOwnerOf($b)&&(int)$u->role?->business_id===(int)$b->id&&$u->role?->is_active&&$u->role?->approval_status==='Approved'){$service->publishPlatform($b,$u,$e);$sent++;}
                    });
                }
                DB::table(self::TABLE)->where('id',$id)->update(['owner_synced_at'=>now(),'retry_at'=>null,'owner_result'=>$sent?'published':'skipped']);$count++;
            },3);}catch(\Throwable $ex){$error=true;DB::table(self::TABLE)->where('id',$id)->whereNull('owner_synced_at')->update(['retry_at'=>now()->addMinutes(5)]);logger()->warning('Platform notice publish failed.',['event_id'=>(int)$id]);}
        }
        if($error)throw new \RuntimeException('One or more platform notices could not publish.');return $count;
    }
}
