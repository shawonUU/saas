<?php
namespace App\Services\Public\Business\Admin\Settings\Business\BusinessDate;

use App\Models\{Business,BusinessUser};
use App\Models\Public\Business\Admin\Settings\Business\BusinessDate\{BranchDaySetting,BranchDayClosure};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use App\Services\Public\Business\Admin\Authorization\AccessControl\Access;
use App\Services\Public\Business\Admin\Settings\NavigationManagement\BusinessNavigation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\{DB,Schema,Validator};
use Illuminate\Validation\ValidationException;

/** Opt-in operational calendar. The existing tenant financial/audit date remains authoritative. */
final class BranchDayService
{
    public function __construct(private BusinessDateService $days,private BranchAccess $branches) {}
    public function ready(): bool {return Schema::hasTable('branch_day_settings')&&Schema::hasTable('branch_day_closures');}
    public function setting(Business $b,int $branch): ?BranchDaySetting
    {
        if(!$this->ready())return null;
        return BranchDaySetting::where('business_id',$b->id)->where('branch_id',$branch)->first();
    }
    public function status(Business $b,int $branch): ?array
    {
        $state=$this->setting($b,$branch);
        return $state?->manual_mode?$this->days->status($state):null;
    }
    private function fail(string $en,string $bn): never {throw ValidationException::withMessages(['branch_day'=>t($en,$bn)]);}
    private function lockBranch(Business $b,int $branch): object
    {
        $row=DB::table('branches')->where('business_id',$b->id)->where('id',$branch)->lockForUpdate()->first();
        abort_unless($row,403,'Invalid branch.');return $row;
    }
    public function version(Business $b,int $branch): string
    {
        return $this->versionFor($b,$branch,$this->setting($b,$branch));
    }
    public function versionFor(Business $b,int $branch,?BranchDaySetting $s): string
    {
        return hash('sha256',json_encode([(int)$b->id,$branch,$s?(int)$s->revision:0],JSON_THROW_ON_ERROR));
    }
    private function authorize(Business $b,BusinessUser $actor,int $branch,bool $configure): void
    {
        $user=BusinessUser::where('business_id',$b->id)->where('is_active',true)->where('approval_status','Approved')->find($actor->id);
        abort_unless($user&&(int)$actor->business_id===(int)$b->id&&$this->branches->allowed($b,$user)->contains('id',$branch),403);
        $modules=app(BusinessNavigation::class)->forBusiness($b,$user);
        $module=$modules->firstWhere('slug','settings');$menu=$module?->menus->firstWhere('slug','business');$child=$menu?->children->firstWhere('slug','business-date');
        abort_unless($child,403);
        abort_unless(app(Access::class)->permissions(['business'=>$b,'user'=>$user,'modules'=>$modules],'settings','business','business-date')['update'],403);
        if($configure)abort_unless($this->branches->global($b,$user),403,'Business-wide access is required to change the branch day policy.');
        // Do not replay a time-sensitive closing request through a legacy workflow. Any matching policy requires a dedicated migration.
        $keys=['module:'.$module->id,'menu:'.$menu->id,'child:'.$child->id];
        $configured=DB::table('approval_workflows')->where('business_id',$b->id)->where('is_enabled',true)->where(function($q)use($keys,$module,$menu,$child){
            $q->whereIn('scope_key',$keys)->orWhere(fn($s)=>$s->where('module_id',$module->id)->where(function($m)use($menu,$child){$m->whereNull('menu_id')->orWhere(fn($n)=>$n->where('menu_id',$menu->id)->where(fn($x)=>$x->whereNull('child_menu_id')->orWhere('child_menu_id',$child->id)));}));
        })->exists();
        if($configured)$this->fail('A Business Date approval policy is configured. Branch day controls require an explicit migration of that policy; no change was made.','বিজনেস তারিখের অনুমোদন নীতি চালু আছে। শাখার দিন নিয়ন্ত্রণের জন্য আগে সেই নীতি মাইগ্রেট করতে হবে।');
    }
    /** Protect against starting a payment that may settle after this independent day is closed. */
    public function gatewayAvailable(Business $b,?int $branch=null): bool
    {
        if(!$this->ready())return true;
        $branch=$branch??(int)DB::table('branches')->where('business_id',$b->id)->where('default_key',1)->value('id');
        return !$this->setting($b,$branch)?->manual_mode;
    }
    private function assertGatewaySafe(Business $b,int $branch,object $row): void
    {
        if(!(bool)$row->is_default)return;
        if(DB::table('integrations')->where('business_id',$b->id)->where('provider','sslcommerz')->where('is_active',true)->exists()||DB::table('gateway_payments')->where('business_id',$b->id)->whereIn('status',['initiated','init_failed'])->exists()){
            $this->fail('Independent primary-branch closing is not available with active SSLCommerz or unresolved gateway payments. Reconcile gateway payments first.','SSLCommerz চালু থাকলে বা অমীমাংসিত গেটওয়ে পেমেন্ট থাকলে প্রধান শাখার স্বাধীন ডে ক্লোজ চালু করা যাবে না।');
        }
    }
    public function configure(Business $b,BusinessUser $actor,int $branch,array $data): void
    {
        abort_unless($this->ready(),503,'Run the branch day migration.');
        $v=Validator::make($data,['manual_mode'=>'required|boolean','alert_start_time'=>'required|date_format:H:i','closing_deadline'=>'required|date_format:H:i','version'=>'required|string|size:64'])->validate();
        if($v['alert_start_time']>$v['closing_deadline'])$this->fail('Reminder must not be after deadline.','সতর্কতার সময় শেষ সময়ের পরে হতে পারবে না।');
        DB::transaction(function()use($b,$actor,$branch,$v){
            Business::whereKey($b->id)->lockForUpdate()->firstOrFail();$row=$this->lockBranch($b,$branch);$this->authorize($b,$actor,$branch,true);
            $s=BranchDaySetting::where('business_id',$b->id)->where('branch_id',$branch)->lockForUpdate()->first();
            if(!hash_equals($this->versionFor($b,$branch,$s),$v['version']))$this->fail('Branch day settings changed. Reload.','শাখার দিন সেটিংস বদলেছে। রিফ্রেশ করুন।');
            $enabled=(bool)$v['manual_mode'];
            if($s?->manual_mode&&$this->days->today($s)!==$s->open_date->toDateString())$this->fail('Close the current branch day before changing its policy.','শাখার চলমান দিন বন্ধ করে তারপর নীতি পরিবর্তন করুন।');
            if($enabled)$this->assertGatewaySafe($b,$branch,$row);
            if(!$s&&!$enabled)return; // inherited mode is the default; no row needed.
            $timezone=$s?->timezone?:$this->days->setting($b)->timezone;
            $today=CarbonImmutable::now($timezone)->toDateString();
            $date=$s?->manual_mode?$s->open_date->toDateString():$today;
            if($enabled&&BranchDayClosure::where('business_id',$b->id)->where('branch_id',$branch)->where('closed_business_date','>=',$date)->exists())$this->fail('A closed date cannot be reopened.','বন্ধ তারিখ পুনরায় খোলা যাবে না।');
            BranchDaySetting::updateOrCreate(['business_id'=>$b->id,'branch_id'=>$branch],['manual_mode'=>$enabled,'timezone'=>$timezone,'open_date'=>$date,'alert_start_time'=>$v['alert_start_time'].':00','closing_deadline'=>$v['closing_deadline'].':00','revision'=>(int)($s?->revision??0)+1,'updated_by'=>$actor->id]);
        });
    }
    public function close(Business $b,BusinessUser $actor,int $branch,string $expectedDate,string $version,?string $notes=null): BranchDayClosure
    {
        abort_unless($this->ready(),503,'Run the branch day migration.');
        Validator::make(['date'=>$expectedDate,'version'=>$version,'notes'=>$notes],['date'=>'required|date_format:Y-m-d','version'=>'required|string|size:64','notes'=>'nullable|string|max:1000'])->validate();
        return DB::transaction(function()use($b,$actor,$branch,$expectedDate,$version,$notes){
            Business::whereKey($b->id)->lockForUpdate()->firstOrFail();$this->lockBranch($b,$branch);$this->authorize($b,$actor,$branch,false);
            $s=BranchDaySetting::where('business_id',$b->id)->where('branch_id',$branch)->lockForUpdate()->first();
            if(!$s?->manual_mode||!hash_equals($this->versionFor($b,$branch,$s),$version)||$s->open_date->toDateString()!==$expectedDate)$this->fail('Branch day changed or is not independently managed. Reload.','শাখার দিন পরিবর্তিত হয়েছে বা আলাদাভাবে নিয়ন্ত্রিত নয়। রিফ্রেশ করুন।');
            $status=$this->days->status($s);
            if(!$status['can_close'])$this->fail('Close only after the branch business date ends.','শাখার বিজনেস তারিখ শেষ হওয়ার পর দিন বন্ধ করুন।');
            $closed=BranchDayClosure::create(['business_id'=>$b->id,'branch_id'=>$branch,'closed_business_date'=>$expectedDate,'next_business_date'=>$status['today'],'closed_at'=>now(),'closed_by'=>$actor->id,'closed_by_name'=>$actor->name,'notes'=>$notes]);
            $s->update(['open_date'=>$status['today'],'revision'=>(int)$s->revision+1,'updated_by'=>$actor->id]);
            return $closed;
        });
    }
    /** Called from inside the same DB transaction as posting, using persistent source location. */
    public function postingDate(Business $b,?int $branch): ?string
    {
        if($branch===null||!$this->ready())return null;
        if(DB::transactionLevel()<1){
            if($this->setting($b,$branch)?->manual_mode)$this->fail('Independent branch posting requires a database transaction.','স্বাধীন শাখায় পোস্টিংয়ের জন্য ডাটাবেজ ট্রানজেকশন প্রয়োজন।');
            return null;
        }
        $this->lockBranch($b,$branch); // serialize close/configure and posting, including first opt-in
        $s=BranchDaySetting::where('business_id',$b->id)->where('branch_id',$branch)->lockForUpdate()->first();if(!$s?->manual_mode)return null;
        if($this->days->status($s)['overdue'])$this->fail('Close the overdue day of the source branch before posting.','পোস্ট করার আগে মূল শাখার মেয়াদোত্তীর্ণ দিন বন্ধ করুন।');
        return $s->open_date->toDateString();
    }
}
