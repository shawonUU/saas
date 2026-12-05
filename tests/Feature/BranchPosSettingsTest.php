<?php
namespace Tests\Feature;

use App\Models\{Business,BusinessCategory,BusinessRole,BusinessUser,BusinessUserAccess,ChildMenu,Menu,Module,User};
use App\Models\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalWorkflow;
use App\Models\Public\Business\Admin\Approval\PendingApprovals\ApprovalRequest;
use App\Models\Public\Business\Admin\Sales\Orders\Order;
use App\Services\BusinessSubscriptionService;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalActionRegistry as Actions,ApprovalEngine,ApprovalPolicyResolver};
use App\Services\Public\Business\Admin\Configurations\Approval\MasterDataApprovalService;
use App\Services\Public\Business\Admin\Configurations\Branch\{BranchAccess,BranchMembershipService};
use App\Services\Public\Business\Admin\Sales\RestaurantPos\RestaurantWorkflow;
use App\Services\Public\Business\Admin\Sales\Settings\PosSettings\{BranchPosSettingsApprovalService,PosSettingsService};
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class BranchPosSettingsTest extends TestCase
{
    use RefreshDatabase;
    private const DEFAULTS=['kitchen_mode'=>'required','auto_send_to_kitchen'=>true,'default_service'=>'dine_in'];
    private const OUTLET=['kitchen_mode'=>'off','auto_send_to_kitchen'=>false,'default_service'=>'takeaway'];
    private function tenant(string $key='branch-pos-settings'): array
    {
        $this->seed(ModuleMenuSeeder::class);
        $u=User::create(['name'=>'Owner','email'=>$key.'@test.local','approval_status'=>'Approved']);
        $b=Business::create(['owner_id'=>$u->id,'category_id'=>BusinessCategory::where('slug','restaurant')->value('id'),'name'=>$key,'domain'=>$key,'approval_status'=>'Approved']);
        app(BusinessSubscriptionService::class)->activateBasic($b);
        $r=BusinessRole::create(['business_id'=>$b->id,'name'=>'Owner','is_owner'=>true,'approval_status'=>'Approved']);
        $owner=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$r->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $r=BusinessRole::create(['business_id'=>$b->id,'name'=>'Reviewer','is_owner'=>false,'approval_status'=>'Approved']);
        $u=User::create(['name'=>'Reviewer','email'=>$key.'-review@test.local','approval_status'=>'Approved']);
        $reviewer=BusinessUser::create(['business_id'=>$b->id,'user_id'=>$u->id,'role_id'=>$r->id,'name'=>$u->name,'email'=>$u->email,'password'=>'secret-secret','approval_status'=>'Approved']);
        $approval=Module::where('slug','approval')->firstOrFail();$pending=Menu::where('module_id',$approval->id)->where('slug','pending-approvals')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$approval->id,'menu_id'=>$pending->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $module=Module::where('slug','sales')->firstOrFail();$menu=Menu::where('module_id',$module->id)->where('slug','settings')->firstOrFail();$child=ChildMenu::where('menu_id',$menu->id)->where('slug','pos-settings')->firstOrFail();
        BusinessUserAccess::create(['business_user_id'=>$reviewer->id,'module_id'=>$module->id,'menu_id'=>$menu->id,'child_menu_id'=>$child->id,'can_view'=>true,'can_update'=>true,'approval_status'=>'Approved']);
        $main=app(BranchAccess::class)->ensureDefault($b);return [$b,$owner,$reviewer,$main];
    }
    private function addOutlet($b,$owner)
    {
        $doc=app(MasterDataApprovalService::class)->submit($b,$owner,'branch','create',['code'=>'OUTLET','name'=>'Outlet','name_bn'=>'আউটলেট','is_active'=>true]);
        return app(BranchAccess::class)->active($b)->findOrFail($doc->record_id);
    }
    private function select($branch): void {request()->attributes->set('current_branch',$branch);}
    private function workflow($b,$reviewer,$branch): void
    {
        $scope=app(Actions::class)->scope(Actions::POS_SETTINGS);
        $w=ApprovalWorkflow::create($scope+['business_id'=>$b->id,'scope_key'=>'action:'.Str::uuid(),'action_key'=>Actions::POS_SETTINGS,'conditions'=>json_encode(app(ApprovalPolicyResolver::class)->normalize($b,Actions::POS_SETTINGS,['branch_id'=>$branch->id])),'priority'=>100,'name'=>'POS settings review','is_enabled'=>true]);
        $w->steps()->create(['business_id'=>$b->id,'step_order'=>1,'approver_user_id'=>$reviewer->id]);
    }
    private function requestFor($b,$doc): ApprovalRequest
    {return ApprovalRequest::where('business_id',$b->id)->where('subject_table','branch_pos_setting_requests')->where('subject_id',(string)$doc->id)->firstOrFail();}
    private function noFinancialSideEffects(): void
    {$this->assertDatabaseCount('stock_movements',0);$this->assertDatabaseCount('journals',0);$this->assertDatabaseCount('payments',0);}
    public function test_single_branch_uses_legacy_default_and_new_branch_inherits_it(): void
    {
        [$b,$owner,,$main]=$this->tenant();$settings=app(PosSettingsService::class);$s=app(BranchPosSettingsApprovalService::class);
        $this->select($main);$doc=$s->submit($b,$owner,(int)$main->id,self::DEFAULTS);
        $this->assertSame('Approved',$doc->approval_status);$this->assertSame('shared',$doc->mode);$this->assertSame(self::DEFAULTS,$settings->forBusiness($b));
        $outlet=$this->addOutlet($b,$owner);$this->assertSame(self::DEFAULTS,$settings->forBranch($b,(int)$outlet->id));
        $this->select($outlet);$doc=$s->submit($b,$owner,(int)$outlet->id,self::OUTLET);
        $this->assertSame('Approved',$doc->approval_status);$this->assertSame(self::OUTLET,$settings->forBranch($b,(int)$outlet->id));$this->assertSame(self::DEFAULTS,$settings->forBranch($b,(int)$main->id));$this->noFinancialSideEffects();
    }
    public function test_pending_settings_do_not_change_runtime_and_final_approval_uses_original_branch(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$settings=app(PosSettingsService::class);$settings->save($b,self::DEFAULTS);$outlet=$this->addOutlet($b,$owner);
        app(BranchMembershipService::class)->submit($b,$owner,$reviewer->id,[(int)$main->id,(int)$outlet->id],false);$this->workflow($b,$reviewer,$outlet);
        $this->select($outlet);$s=app(BranchPosSettingsApprovalService::class);$doc=$s->submit($b,$owner,(int)$outlet->id,self::OUTLET);
        $this->assertSame('Pending',$doc->approval_status);$this->assertSame(self::DEFAULTS,$settings->forBranch($b,(int)$outlet->id));$this->assertDatabaseCount('branch_restaurant_pos_settings',0);
        $oldWorkflow=app(RestaurantWorkflow::class)->snapshot($b,(int)$outlet->id);
        $this->select($main);app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($b,$doc)->id,'Approved',null,1);
        $this->assertSame(self::OUTLET,$settings->forBranch($b,(int)$outlet->id));$this->assertSame(self::DEFAULTS,$settings->forBranch($b,(int)$main->id));
        $old=new Order();$old->restaurant_workflow=$oldWorkflow;
        $this->assertSame('required',app(RestaurantWorkflow::class)->forOrder($old)['kitchen_mode']);$this->assertSame('off',app(RestaurantWorkflow::class)->snapshot($b,(int)$outlet->id)['kitchen_mode']);$this->noFinancialSideEffects();
    }
    public function test_reject_and_approved_reset_preserve_default(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$settings=app(PosSettingsService::class);$settings->save($b,self::DEFAULTS);$outlet=$this->addOutlet($b,$owner);
        app(BranchMembershipService::class)->submit($b,$owner,$reviewer->id,[(int)$main->id,(int)$outlet->id],false);$this->select($outlet);$s=app(BranchPosSettingsApprovalService::class);
        $s->submit($b,$owner,(int)$outlet->id,self::OUTLET);$this->workflow($b,$reviewer,$outlet);
        $doc=$s->submit($b,$owner,(int)$outlet->id,self::OUTLET,true);$this->assertSame('Pending',$doc->approval_status);
        app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($b,$doc)->id,'Rejected','Keep outlet settings',1);
        $this->assertSame(self::OUTLET,$settings->forBranch($b,(int)$outlet->id));
        $doc=$s->submit($b,$owner,(int)$outlet->id,self::OUTLET,true);app(ApprovalEngine::class)->decide($b,$reviewer,$this->requestFor($b,$doc)->id,'Approved',null,1);
        $this->assertNull($settings->override($b,(int)$outlet->id));$this->assertSame(self::DEFAULTS,$settings->forBranch($b,(int)$outlet->id));$this->noFinancialSideEffects();
    }
    public function test_stale_form_and_unassigned_branch_are_blocked(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$outlet=$this->addOutlet($b,$owner);$s=app(BranchPosSettingsApprovalService::class);$this->select($outlet);
        try{$s->submit($b,$reviewer,(int)$outlet->id,self::OUTLET);$this->fail('Unassigned user must not change outlet settings.');}catch(HttpException $e){$this->assertSame(403,$e->getStatusCode());}
        $version=$s->formVersion($b,(int)$outlet->id);$s->submit($b,$owner,(int)$outlet->id,self::OUTLET);
        try{$s->submit($b,$owner,(int)$outlet->id,self::DEFAULTS,false,$version);$this->fail('Stale settings form accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('restaurant_pos',$e->errors());}
        $this->select($main);try{$s->submit($b,$owner,(int)$outlet->id,self::DEFAULTS);$this->fail('Stale branch accepted.');}catch(HttpException $e){$this->assertSame(409,$e->getStatusCode());}
        $this->assertDatabaseCount('branch_restaurant_pos_settings',1);$this->noFinancialSideEffects();
    }
    public function test_configured_policy_blocks_direct_legacy_settings_write_and_duplicate_pending(): void
    {
        [$b,$owner,$reviewer,$main]=$this->tenant();$this->select($main);$this->workflow($b,$reviewer,$main);$s=app(BranchPosSettingsApprovalService::class);$s->submit($b,$owner,(int)$main->id,self::DEFAULTS);
        try{app(PosSettingsService::class)->save($b,self::DEFAULTS);$this->fail('Legacy settings write bypassed approval.');}catch(ValidationException $e){$this->assertArrayHasKey('approval',$e->errors());}
        try{$s->submit($b,$owner,(int)$main->id,self::OUTLET);$this->fail('Duplicate pending settings accepted.');}catch(ValidationException $e){$this->assertArrayHasKey('restaurant_pos',$e->errors());}
        $this->assertDatabaseCount('branch_pos_setting_requests',1);$this->assertDatabaseCount('restaurant_pos_settings',0);$this->noFinancialSideEffects();
    }
    public function test_http_settings_write_targets_selected_branch_and_uses_workspace_token(): void
    {
        [$b,$owner,,$main]=$this->tenant();$outlet=$this->addOutlet($b,$owner);$s=app(BranchPosSettingsApprovalService::class);
        $session=app(BranchAccess::class)->sessionKey($b,$owner);
        $url='http://admin.'.$b->domain.'.'.config('saas.domain').'/sales/settings/pos-settings';
        $this->actingAs($owner,'business_admin')->withSession([$session=>(int)$outlet->id])->get($url)->assertOk()->assertViewHas('posBranch',fn($branch)=>(int)$branch->id===(int)$outlet->id);
        $input=['branch_id'=>$outlet->id,'branch_context_id'=>$outlet->id,'settings_version'=>$s->formVersion($b,(int)$outlet->id),'restaurant_pos'=>self::OUTLET];
        $this->put($url,$input)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(self::OUTLET,app(PosSettingsService::class)->forBranch($b,(int)$outlet->id));
        $this->withSession([$session=>(int)$main->id])->putJson($url,$input)->assertUnprocessable()->assertJsonValidationErrors('branch_context_id');
        $this->assertDatabaseCount('branch_restaurant_pos_settings',1);$this->noFinancialSideEffects();
    }

}
