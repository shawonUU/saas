<?php
namespace App\Services\Authority\Admin\PlatformSettings\Notifications\Announcements;
use App\Models\Business;
use Illuminate\Support\Facades\DB;
final class AnnouncementService
{
    public function create(array $data,int $actor): int
    {
        return DB::transaction(function()use($data,$actor){
            $fields=array_intersect_key($data,array_flip(['title','title_bn','message','message_bn','priority','scope']));
            $inserted=DB::table('authority_notification_campaigns')->insertOrIgnore($fields+['request_key'=>$data['request_key'],'created_by'=>$actor,'created_at'=>now(),'updated_at'=>now()]);
            $campaign=DB::table('authority_notification_campaigns')->where('request_key',$data['request_key'])->lockForUpdate()->first();
            if(!$campaign||(int)$campaign->created_by!==$actor)throw new \RuntimeException('Invalid announcement request.');
            if(!$inserted)return (int)$campaign->id;
            $targets=Business::where('is_active',true)->where('approval_status','Approved');
            if($data['scope']==='selected')$targets->whereIn('id',$data['business_ids']??[]);
            if($data['scope']==='selected'&&(clone $targets)->count()!==count($data['business_ids']??[]))throw \Illuminate\Validation\ValidationException::withMessages(['business_ids'=>t('Every selected business must be active and approved.','প্রতিটি নির্বাচিত বিজনেস সক্রিয় ও অনুমোদিত হতে হবে।')]);
            $max=(clone $targets)->max('id');$count=0;
            if($max)$targets->where('id','<=',$max)->select('id')->chunkById(200,function($businesses)use($campaign,$fields,&$count){
                $rows=[];foreach($businesses as $b)$rows[]=array_diff_key($fields,['scope'=>true])+['business_id'=>$b->id,'kind'=>'announcement','campaign_id'=>$campaign->id,'event_key'=>hash('sha256','campaign:'.$campaign->id.':'.$b->id),'owner_pending'=>true,'created_at'=>now()];
                DB::table('authority_notification_events')->insert($rows);$count+=count($rows);
            });
            if(!$count)throw \Illuminate\Validation\ValidationException::withMessages(['business_ids'=>'No active and approved business matches the selection.']);
            DB::table('authority_notification_campaigns')->where('id',$campaign->id)->update(['target_count'=>$count,'updated_at'=>now()]);return (int)$campaign->id;
        },3);
    }
}
