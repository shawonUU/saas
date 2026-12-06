<?php
namespace Tests\Feature;
use App\Services\Public\Business\Admin\Settings\Business\Notifications\NotificationDeliveryQueue as Queue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

final class NotificationProductionTest extends TestCase
{
    use RefreshDatabase;
    private function job(array $overrides=[]): int
    {
        return DB::table(Queue::TABLE)->insertGetId(array_replace(['business_id'=>1,'business_user_id'=>1,'notification_id'=>(string)Str::uuid(),'channel'=>'pusher','target_id'=>0,'status'=>'queued','priority'=>0,'attempts'=>0,'available_at'=>now(),'created_at'=>now(),'updated_at'=>now()],$overrides));
    }
    public function test_priority_and_oldest_lane_and_claim_token(): void
    {
        $queue=app(Queue::class);$old=$this->job();$high=$this->job(['priority'=>2]);$future=$this->job(['priority'=>2,'available_at'=>now()->addHour()]);
        $j=$queue->claim();$this->assertSame($high,(int)$j->id);$this->assertSame(1,(int)$j->attempts);
        $fake=clone $j;$fake->claim_token='wrong';$this->assertFalse($queue->finish($fake,'accepted',null));$this->assertTrue($queue->finish($j,'accepted',null));$this->assertFalse($queue->finish($j,'queued','stale'));
        $j=$queue->claim(true);$this->assertSame($old,(int)$j->id);$this->assertNull($queue->claim());$this->assertDatabaseHas(Queue::TABLE,['id'=>$future,'status'=>'queued','attempts'=>0]);
    }
    public function test_interrupted_only_pusher_retries_and_attempts_are_bounded(): void
    {
        $queue=app(Queue::class);$stale=['status'=>'processing','claimed_at'=>now()->subMinutes(16),'claim_token'=>'old-claim','attempts'=>1];
        $pusher=$this->job($stale);$sms=$this->job(array_replace($stale,['channel'=>'sms']));$limit=$this->job(array_replace($stale,['attempts'=>3]));$old=$this->job(array_replace($stale,['created_at'=>now()->subDays(2)]));$fresh=$this->job(array_replace($stale,['claimed_at'=>now()->subMinute()]));
        $expired=$this->job(['created_at'=>now()->subDays(2)]);$exhausted=$this->job(['attempts'=>3]);
        $before=$queue->counts();$this->assertSame(4,$before['stale']);
        $this->assertSame(['requeued'=>1,'uncertain'=>3,'expired'=>1,'exhausted'=>1],$queue->recover());
        $this->assertDatabaseHas(Queue::TABLE,['id'=>$pusher,'status'=>'queued','claim_token'=>null,'attempts'=>1]);
        foreach([$sms,$limit,$old] as $id)$this->assertDatabaseHas(Queue::TABLE,['id'=>$id,'status'=>'uncertain','failure_code'=>'worker_interrupted']);
        $this->assertDatabaseHas(Queue::TABLE,['id'=>$fresh,'status'=>'processing','claim_token'=>'old-claim']);
        $this->assertDatabaseHas(Queue::TABLE,['id'=>$expired,'status'=>'skipped','failure_code'=>'expired_before_dispatch']);$this->assertDatabaseHas(Queue::TABLE,['id'=>$exhausted,'status'=>'failed','failure_code'=>'attempt_limit_reached']);
        $this->assertSame(['requeued'=>0,'uncertain'=>0,'expired'=>0,'exhausted'=>0],$queue->recover());
        $this->assertFalse($queue->finish((object)['id'=>$pusher,'claim_token'=>'old-claim','attempts'=>1,'channel'=>'pusher'],'accepted',null));
    }
    public function test_recovery_default_is_read_only_and_counts_can_be_tenant_scoped(): void
    {
        $id=$this->job(['status'=>'processing','claimed_at'=>now()->subHour(),'channel'=>'email','claim_token'=>'stale']);$this->job(['business_id'=>2,'status'=>'uncertain']);
        $this->artisan('notifications:recover')->assertSuccessful();$this->assertDatabaseHas(Queue::TABLE,['id'=>$id,'status'=>'processing']);
        $q=app(Queue::class);$this->assertSame(1,$q->counts(1)['stale']);$this->assertSame(0,$q->counts(2)['stale']);$this->assertSame(1,$q->counts(2)['uncertain']);
    }
    public function test_retry_policy_distinguishes_preflight_and_ambiguous_transport(): void
    {
        foreach(['sms','whatsapp','email','mobile_push','web_push'] as $channel){$this->assertSame('uncertain',Queue::exceptionStatus($channel,1,true));$this->assertSame('queued',Queue::exceptionStatus($channel,1,false));$this->assertSame('failed',Queue::exceptionStatus($channel,3,false));}
        $this->assertSame('queued',Queue::exceptionStatus('pusher',2,true));$this->assertSame('uncertain',Queue::exceptionStatus('pusher',3,true));
    }
}
