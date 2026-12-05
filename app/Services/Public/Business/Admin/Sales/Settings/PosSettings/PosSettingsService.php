<?php

namespace App\Services\Public\Business\Admin\Sales\Settings\PosSettings;

use App\Models\Business;
use App\Models\Public\Business\Admin\Sales\Settings\PosSettings\RestaurantPosSetting;
use Illuminate\Support\Facades\DB;
use App\Services\Public\Business\Admin\Approval\Core\{ApprovalEngine,ApprovalActionRegistry as Actions};
use App\Services\Public\Business\Admin\Configurations\Branch\BranchAccess;
use Illuminate\Validation\ValidationException;

class PosSettingsService
{
    /** @return array{kitchen_mode: string, auto_send_to_kitchen: bool, default_service: string} */
    public function forBusiness(Business $business): array
    {
        $settings = RestaurantPosSetting::where('business_id', $business->id)->first();

        return $this->normalize($settings?->only(['kitchen_mode', 'auto_send_to_kitchen', 'default_service']) ?? []);
    }

    /** Trusted single-location compatibility entry point. HTTP writes use the registered approval service. */
    public function save(Business $business, array $values): RestaurantPosSetting
    {
        return DB::transaction(function() use ($business,$values){
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $branches=app(BranchAccess::class);
            if($branches->multiple($business)||DB::table('branch_restaurant_pos_settings')->where('business_id',$business->id)->exists()||app(Actions::class)->configuredWorkflow($business,Actions::POS_SETTINGS)||DB::table('branch_pos_setting_requests')->where('business_id',$business->id)->where('approval_status','Pending')->exists())
                throw ValidationException::withMessages(['approval'=>'Use the registered POS settings approval action.']);
            return $this->persistDefault($business,$values);
        });
    }

    public function override(Business $business,int $branchId): ?array
    {
        abort_unless(app(BranchAccess::class)->active($business)->whereKey($branchId)->exists(),403,'Invalid branch.');
        $row=DB::table('branch_restaurant_pos_settings')->where('business_id',$business->id)->where('branch_id',$branchId)->first();
        return $row?$this->normalize((array)$row):null;
    }

    public function forBranch(Business $business,int $branchId): array
    {
        return $this->override($business,$branchId)??$this->forBusiness($business);
    }

    /** Only the final approved action can mutate branch overrides or the shared default. */
    public function applyApproved(Business $business,object $document,int $actor,ApprovalEngine $engine): void
    {
        $engine->assertGrant($business,Actions::POS_SETTINGS,(int)$document->id,$actor,'Approved');
        abort_unless((int)$document->business_id===(int)$business->id,403);
        $values=$this->normalize(json_decode($document->after_data,true,512,JSON_THROW_ON_ERROR));
        if($document->mode==='shared'){$this->persistDefault($business,$values);return;}
        $query=DB::table('branch_restaurant_pos_settings')->where('business_id',$business->id)->where('branch_id',$document->branch_id);
        if($document->mode==='inherit'){$query->delete();return;}
        abort_unless($document->mode==='override',422);
        if($query->exists())$query->update($values+['updated_at'=>now()]);
        else DB::table('branch_restaurant_pos_settings')->insert($values+['business_id'=>$business->id,'branch_id'=>$document->branch_id,'created_at'=>now(),'updated_at'=>now()]);
    }

    private function persistDefault(Business $business, array $values): RestaurantPosSetting
    {
        return DB::transaction(function () use ($business, $values): RestaurantPosSetting {
            Business::whereKey($business->id)->lockForUpdate()->firstOrFail();
            $settings = RestaurantPosSetting::firstOrNew(['business_id' => $business->id]);
            if (! $settings->exists) {
                $settings->code = 'RESTAURANT-POS-SETTINGS-'.$business->id;
                $settings->approval_status = 'Approved';
            }
            $settings->fill($this->normalize($values))->save();

            return $settings;
        }, 3);
    }

    /** @return array{kitchen_mode: string, auto_send_to_kitchen: bool, default_service: string} */
    public function normalize(array $settings): array
    {
        $mode = in_array($settings['kitchen_mode'] ?? null, ['off', 'optional', 'required'], true)
            ? $settings['kitchen_mode'] : 'optional';

        return [
            'kitchen_mode' => $mode,
            'auto_send_to_kitchen' => $mode !== 'off' && in_array($settings['auto_send_to_kitchen'] ?? false, [true, 1, '1'], true),
            'default_service' => in_array($settings['default_service'] ?? null, ['takeaway', 'dine_in', 'delivery'], true)
                ? $settings['default_service'] : 'takeaway',
        ];
    }
}
