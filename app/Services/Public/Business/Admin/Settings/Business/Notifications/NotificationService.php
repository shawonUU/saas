<?php
namespace App\Services\Public\Business\Admin\Settings\Business\Notifications;

use App\Models\{Business,BusinessUser};
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Illuminate\Support\Facades\{DB,Schema};
use Illuminate\Support\Str;

final class NotificationService
{
    public function ready(): bool
    {return Schema::hasColumn('notifications','approval_event_id')&&Schema::hasColumn('approval_events','notification_synced_at')&&Schema::hasColumn('approval_events','notification_retry_at')&&Schema::hasTable('business_notification_deliveries')&&Schema::hasTable('business_notification_preferences')&&Schema::hasTable('business_push_subscriptions');}
    public static function eligibleUser(Business $business,BusinessUser $user): bool
    {return $business->is_active&&$business->approval_status==='Approved'&&(int)$user->business_id===(int)$business->id&&$user->is_active&&$user->approval_status==='Approved'&&(int)$user->role?->business_id===(int)$business->id&&$user->role?->is_active&&$user->role?->approval_status==='Approved';}
    public function approvalScope(Business $business,BusinessUser $user)
    {
        $q=ApprovalRequest::where('business_id',$business->id);
        if(!self::eligibleUser($business,$user))return $q->whereRaw('1=0');
        $menu=app(BusinessNavigation::class)->forBusiness($business,$user)->firstWhere('slug','approval')?->menus->firstWhere('slug','pending-approvals');
        if(!$menu||$menu->children->isNotEmpty())return $q->whereRaw('1=0');
        $branch=app(BranchAccess::class);
        if(!$branch->ready()||$branch->allowed($business,$user)->isEmpty())return $q->whereRaw('1=0');
        return $branch->scopeApprovals($q,$business,$user);
    }
    public function visible(Business $business,BusinessUser $user)
    {
        abort_unless((int)$user->business_id===(int)$business->id&&$user->is_active&&$user->approval_status==='Approved',403);
        $q=$user->notifications();
        if(!self::eligibleUser($business,$user))return $q->whereRaw('1=0');
        if(!$this->ready())return $q;
        if(!$user->isOwnerOf($business)||(int)$user->role?->business_id!==(int)$business->id||!$user->role?->is_active||$user->role?->approval_status!=='Approved')$q->where(fn($q)=>$q->whereNull('category')->orWhere('category','!=','platform'));
        $reportEvents=OwnerReportDigest::permittedEvents($business,$user);foreach(OwnerReportDigest::DEFINITIONS as $event=>$definition)if(!in_array($event,$reportEvents,true))$q->where(fn($q)=>$q->whereNull('category')->orWhere('category','!=',$definition[6]));
        if(app(OperationalNotificationScanner::class)->ready())$q->where(fn($q)=>$q->whereNull('operation_event_id')->orWhereIn('operation_event_id',app(OperationalEventRegistry::class)->visibleEvents($business,$user)->select('id')));
        return $q->where(fn($q)=>$q->whereNull('notifications.business_id')->orWhere('notifications.business_id',$business->id))
            ->where(fn($q)=>$q->whereNull('approval_request_id')->orWhereIn('approval_request_id',$this->approvalScope($business,$user)->select('approval_requests.id')));
    }
    /** The approval_events table is the durable, committed source. No provider is called inside ERP transactions. */
    public function import(int $eventId): void
    {
        if(!$this->ready())return;
        DB::transaction(function()use($eventId){
            $e=DB::table('approval_events')->where('id',$eventId)->lockForUpdate()->first();
            if(!$e||$e->notification_synced_at)return;
            $b=Business::where('is_active',true)->where('approval_status','Approved')->find($e->business_id);
            $u=BusinessUser::where('business_id',$e->business_id)->where('is_active',true)->where('approval_status','Approved')->find($e->recipient_id);
            $r=$b&&$u?$this->approvalScope($b,$u)->whereKey($e->approval_request_id)->first():null;
            if(!$r){DB::table('approval_events')->where('id',$e->id)->update(['notification_synced_at'=>now()]);return;}
            $labels=match($e->event_type){
                'assigned'=>['Approval required','অনুমোদন প্রয়োজন','An approval task was assigned to you.','আপনাকে একটি অনুমোদনের দায়িত্ব দেওয়া হয়েছে।'],
                'overdue'=>['Approval overdue','অনুমোদনের সময় শেষ','An assigned approval is overdue.','নির্ধারিত অনুমোদনের সময় শেষ হয়েছে।'],
                'escalated'=>['Approval escalation','অনুমোদন সতর্কতা','An approval task is overdue.','একটি অনুমোদনের নির্ধারিত সময় শেষ হয়েছে।'],
                'approved'=>['Approval completed','অনুমোদন সম্পন্ন','Your request was approved.','আপনার আবেদন অনুমোদিত হয়েছে।'],
                'rejected'=>['Approval rejected','আবেদন প্রত্যাখ্যাত','Your request was rejected.','আপনার আবেদন প্রত্যাখ্যাত হয়েছে।'],
                'cancelled'=>['Approval cancelled','আবেদন বাতিল','Your request was cancelled.','আপনার আবেদন বাতিল হয়েছে।'],
                'reassigned'=>['Approval reassigned','অনুমোদনের দায়িত্ব পরিবর্তন','An approval assignment changed.','অনুমোদনের দায়িত্ব পরিবর্তন হয়েছে।'],
                default=>['Approval update','অনুমোদন আপডেট','An approval request was updated.','একটি অনুমোদনের আবেদন আপডেট হয়েছে।']};
            $tab=$e->event_type==='escalated'?'all':((int)$r->requested_by===(int)$u->id?'mine':'inbox');
            if($tab==='all'&&!$u->isOwnerOf($b))$tab='inbox';
            $snapshot=json_decode((string)$r->document_snapshot,true);$number=Str::limit(is_scalar($snapshot['number']??null)?(string)$snapshot['number']:('#'.$r->id),80);
            $module=explode('.',(string)$r->action_key)[0]?:'approval';
            $payload=['title'=>$labels[0],'title_bn'=>$labels[1],'message'=>$number.' · '.$labels[2],'message_bn'=>$number.' · '.$labels[3],'module'=>$module,'event'=>'approval.'.$e->event_type,'url'=>'/approval/pending-approvals?tab='.$tab.($tab==='mine'?'&approval_status=All':'')];
            $payload=NotificationPolicy::applyTemplate($payload,app(NotificationPolicy::class)->rule($b,$payload['event']));
            $id=$this->record($b,$u,'approval:'.$e->event_key,$payload,'approval',(int)$r->id,(int)$e->id,$e->read_at,$e->created_at);
            // Old history is imported silently; never flood external channels on upgrade or send stale task assignments.
            $currentTask=!in_array($e->event_type,['assigned','overdue'],true)||($r->approval_status==='Pending'&&(int)$r->current_assignee_id===(int)$u->id&&(int)$r->current_step===(int)$e->step_order);
            if($e->notification_delivery_requested&&!$e->read_at&&$currentTask&&now()->subDay()->lte(\Illuminate\Support\Carbon::parse($e->created_at)))$this->queueChannels($b,$u,$id);
            DB::table('approval_events')->where('id',$e->id)->update(['notification_synced_at'=>now()]);
        },3);
    }
    /** Internal-only primitive. Call with a server-authorized recipient and safe payload after committing the source event. */
    private function record(Business $b,BusinessUser $u,string $key,array $payload,string $category,?int $requestId,?int $eventId,mixed $readAt,mixed $createdAt,?int $operationId=null): string
    {
        $hash=hash('sha256',$key);$id=(string)Str::uuid();
        DB::table('notifications')->insertOrIgnore(['id'=>$id,'type'=>'business.notification','notifiable_type'=>$u->getMorphClass(),'notifiable_id'=>$u->id,'business_id'=>$b->id,'event_key'=>$hash,'approval_event_id'=>$eventId,'approval_request_id'=>$requestId,'category'=>$category,'data'=>json_encode($payload,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'read_at'=>$readAt,'created_at'=>$createdAt??now(),'updated_at'=>now()]+($operationId!==null?['operation_event_id'=>$operationId]:[]));
        $saved=DB::table('notifications')->where('business_id',$b->id)->where('notifiable_type',$u->getMorphClass())->where('notifiable_id',$u->id)->where('event_key',$hash)->value('id');
        if(!$saved)throw new \RuntimeException('Notification could not be persisted.');return $saved;
    }
    private function queueChannels(Business $b,BusinessUser $u,string $id,bool $external=true): void
    {
        if(!self::eligibleUser($b,$u))return;
        $policy=app(NotificationPolicy::class);
        $notice=DB::table('notifications')->where('id',$id)->where('business_id',$b->id)->first(['data','created_at']);
        if(!$notice)return;
        $data=json_decode((string)$notice->data,true,512,JSON_THROW_ON_ERROR);$event=(string)($data['event']??'');
        $known=isset(NotificationPolicy::catalog()[$event]);$rule=$policy->rule($b,$event);
        $muted=$known&&$policy->muted($b,$u,$event);
        if($known)$external=!$muted&&count(array_diff($rule['channels'],['pusher']))>0; // Policy can enable opt-in free channels for routine operations.
        $targets=[];$pref=DB::table('business_notification_preferences')->where('business_id',$b->id)->where('business_user_id',$u->id)->first();
        if(NotificationChannels::pusherReady())$targets[]=['pusher',0];
        if($external&&config('business_notifications.email.enabled')&&$pref?->email&&$u->email_verified_at)$targets[]=['email',0];
        if($external&&NotificationChannels::pushReady()&&$pref?->web_push)foreach(DB::table('business_push_subscriptions')->where('business_id',$b->id)->where('business_user_id',$u->id)->whereNull('revoked_at')->where('expires_at','>',now())->pluck('id') as $sub)$targets[]=['web_push',$sub];
        if($external&&MobilePushDevices::ready()&&MobilePushChannel::configured())foreach(MobilePushDevices::active($b,$u)->pluck('id') as $device)$targets[]=['mobile_push',$device];
        if($external&&(TwilioNotificationProvider::configured('sms')||TwilioNotificationProvider::configured('whatsapp'))&&PhoneNotificationContacts::ready()){
            $notice=DB::table('notifications')->where('id',$id)->where('business_id',$b->id)->first(['data','created_at']);
            if($notice&&\Illuminate\Support\Carbon::parse($notice->created_at)->gte(now()->subHour())){
                $event=(string)(json_decode((string)$notice->data,true)['event']??'');
                foreach(PhoneNotificationContacts::CHANNELS as $channel)if(TwilioNotificationProvider::configured($channel)&&PhoneNotificationContacts::allowed($channel,$event))foreach(PhoneNotificationContacts::active($b,$u,$channel)->where('consented_at','<',$notice->created_at)->pluck('id') as $target)$targets[]=[$channel,$target];
            }
        }
        $priorityReady=NotificationPolicy::ready();
        foreach($targets as [$channel,$target])if(\App\Services\Authority\Admin\PlatformSettings\Notifications\ChannelAccess\AuthorityChannelPolicy::allows((int)$b->id,$channel)&&(!$known||($rule['enabled']&&NotificationPolicy::recipientPermitted($b,$u,$rule)&&in_array($channel,$rule['channels'],true)&&($channel==='pusher'||!$muted))))DB::table('business_notification_deliveries')->insertOrIgnore(['business_id'=>$b->id,'business_user_id'=>$u->id,'notification_id'=>$id,'channel'=>$channel,'target_id'=>$target,'status'=>'queued','attempts'=>0,'available_at'=>now(),'created_at'=>now(),'updated_at'=>now()]+($priorityReady?['priority'=>$rule['priority']]:[]));
    }
    /** Publish a durable operational event, once per authorized recipient. Recheck scope when displaying and delivering. */
    public function publishOperation(int $id): void
    {
        if(!$this->ready()||!app(OperationalNotificationScanner::class)->ready())return;
        DB::transaction(function()use($id){
            $event=DB::table('business_notification_operations')->where('id',$id)->lockForUpdate()->first();if(!$event||$event->processed_at)return;
            $def=OperationalEventRegistry::EVENTS[$event->event_type]??throw new \LogicException('Unknown operational event');
            $b=Business::where('is_active',true)->where('approval_status','Approved')->find($event->business_id);
            if($b&&($rule=app(NotificationPolicy::class)->rule($b,$event->event_type))['enabled']){$registry=app(OperationalEventRegistry::class);$payload=NotificationPolicy::applyTemplate($registry->payload($event),$rule);
                BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->orderBy('id')->chunkById(100,function($users)use($b,$registry,$event,$payload,$def,$rule){
                    foreach($users as $u){
                        if(!self::eligibleUser($b,$u)||($def[7]&&!$u->isOwnerOf($b))||!NotificationPolicy::recipientPermitted($b,$u,$rule))continue;
                        if(!$registry->visibleEvents($b,$u)->where('id',$event->id)->exists())continue;
                        $notice=$this->record($b,$u,'operation:'.$event->id,$payload,$def[6]?'alert':'operation',null,null,null,$event->source_at,(int)$event->id);
                        // Do not send stale historical events to external channels after a worker outage.
                        if(\Illuminate\Support\Carbon::parse($event->source_at)->gte(now()->subDay()))$this->queueChannels($b,$u,$notice,$def[6]);
                    }
                });
            }
            DB::table('business_notification_operations')->where('id',$id)->update(['processed_at'=>now(),'retry_at'=>null,'updated_at'=>now()]);
        },3);
    }
    /** Internal automation only; callers must validate current tenant, policy and occurrence in a transaction. */
    public function publishAutomation(Business $b,BusinessUser $u,string $key,array $payload): void
    {
        if((int)$u->business_id!==(int)$b->id||!in_array($payload['event']??'',NotificationAutomation::EVENTS,true))throw new \LogicException('Invalid automation recipient or event');
        $event=$payload['event'];$report=OwnerReportDigest::DEFINITIONS[$event]??null;if($report&&!OwnerReportDigest::permitted($b,$u,$event))throw new \LogicException('Report scope denied');
        $id=$this->record($b,$u,$key,$payload,$report?$report[6]:'automation',null,null,null,now());$this->queueChannels($b,$u,$id,false);
    }
    public function publishPlatform(Business $b,BusinessUser $u,object $e): void
    {
        if((int)$e->business_id!==(int)$b->id||!$u->isOwnerOf($b)||(int)$u->role?->business_id!==(int)$b->id||!$u->role?->is_active||$u->role?->approval_status!=='Approved'||!$u->is_active||$u->approval_status!=='Approved')throw new \LogicException('Invalid platform notice recipient');
        $data=['event'=>'platform.'.$e->kind,'title'=>$e->title,'title_bn'=>$e->title_bn,'message'=>$e->message,'message_bn'=>$e->message_bn,'module'=>'platform','priority'=>(int)$e->priority,'url'=>'/settings/business/notifications'];
        $id=$this->record($b,$u,'platform:'.$e->id,$data,'platform',null,null,null,now());
        if(NotificationChannels::pusherReady()&&app(NotificationPolicy::class)->permits($b,$u,$data,'pusher'))DB::table('business_notification_deliveries')->insertOrIgnore(['business_id'=>$b->id,'business_user_id'=>$u->id,'notification_id'=>$id,'channel'=>'pusher','target_id'=>0,'status'=>'queued','attempts'=>0,'available_at'=>now(),'priority'=>(int)$e->priority,'created_at'=>now(),'updated_at'=>now()]);
    }
    public function importPending(?Business $b=null,?BusinessUser $u=null,int $limit=50): int
    {
        if(!$this->ready())return 0;
        $ids=DB::table('approval_events')->whereNull('notification_synced_at')->where(fn($q)=>$q->whereNull('notification_retry_at')->orWhere('notification_retry_at','<=',now()))->when($b,fn($q)=>$q->where('business_id',$b->id))->when($u,fn($q)=>$q->where('recipient_id',$u->id))->orderByDesc('notification_delivery_requested')->orderBy('id')->limit($limit)->pluck('id');
        foreach($ids as $id){try{$this->import((int)$id);}catch(\Throwable $e){DB::table('approval_events')->where('id',$id)->whereNull('notification_synced_at')->update(['notification_retry_at'=>now()->addMinutes(5)]);logger()->warning('Notification event import failed.',['approval_event_id'=>(int)$id]);}}return $ids->count();
    }
    public function syncReadHistory(Business $b,BusinessUser $u): void
    {
        if(!$this->ready())return;
        $read=DB::table('approval_events')->where('business_id',$b->id)->where('recipient_id',$u->id)->whereNotNull('read_at')->select('id');
        $u->notifications()->where('business_id',$b->id)->whereNull('read_at')->whereIn('approval_event_id',$read)->update(['read_at'=>now(),'updated_at'=>now()]);
    }
    public function read(Business $b,BusinessUser $u,?string $id=null): void
    {
        DB::transaction(function()use($b,$u,$id){
            $q=$this->visible($b,$u);
            if($id!==null){$notice=(clone $q)->whereKey($id)->firstOrFail();$q->whereKey($notice->id);}
            else $q->whereNull('read_at');
            if($this->ready()){
                // Use a subquery rather than loading all unread IDs into PHP.
                $ids=(clone $q)->select('approval_event_id')->whereNotNull('approval_event_id')->toBase();
                DB::table('approval_events')->where('business_id',$b->id)->where('recipient_id',$u->id)->whereNull('read_at')->whereIn('id',$ids)->update(['read_at'=>now(),'updated_at'=>now()]);
            }
            $q->update(['read_at'=>now(),'updated_at'=>now()]);
        },3);
    }
}
