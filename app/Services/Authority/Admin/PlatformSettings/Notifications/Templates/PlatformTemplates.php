<?php
namespace App\Services\Authority\Admin\PlatformSettings\Notifications\Templates;
use Illuminate\Support\Facades\DB;
final class PlatformTemplates
{
    public const DEFAULTS=[
        'business.registered'=>['Business registered','বিজনেস নিবন্ধিত','A new business has been registered.','একটি নতুন বিজনেস নিবন্ধিত হয়েছে।'],
        'business.approved'=>['Business approved','বিজনেস অনুমোদিত','Business approval is active.','বিজনেস অনুমোদন সক্রিয় হয়েছে।'],
        'business.pending'=>['Business pending approval','বিজনেস অনুমোদনের অপেক্ষায়','A business requires approval review.','একটি বিজনেস অনুমোদনের অপেক্ষায় রয়েছে।'],
        'business.rejected'=>['Business rejected','বিজনেস প্রত্যাখ্যাত','Business approval was rejected.','বিজনেস অনুমোদন প্রত্যাখ্যাত হয়েছে।'],
        'business.cancelled'=>['Business approval cancelled','বিজনেস অনুমোদন বাতিল','Business approval was cancelled.','বিজনেস অনুমোদন বাতিল হয়েছে।'],
        'business.suspended'=>['Business suspended','বিজনেস স্থগিত','Business access is inactive.','বিজনেস অ্যাক্সেস নিষ্ক্রিয়।'],
        'subscription.expiring'=>['Subscription expiring','সাবস্ক্রিপশন মেয়াদ শেষ হবে','The current subscription expires within seven days.','বর্তমান সাবস্ক্রিপশনের মেয়াদ সাত দিনের মধ্যে শেষ হবে।'],
        'subscription.expired'=>['Subscription expired','সাবস্ক্রিপশনের মেয়াদ শেষ','The subscription has ended and no eligible replacement was found.','সাবস্ক্রিপশনের মেয়াদ শেষ হয়েছে এবং কার্যকর বিকল্প পাওয়া যায়নি।'],
    ];
    public static function get(string $kind): array
    {
        $d=self::DEFAULTS[$kind]??throw new \InvalidArgumentException('Unknown platform event');
        $row=DB::table('authority_notification_templates')->where('kind',$kind)->first();
        return $row?['title'=>$row->title,'title_bn'=>$row->title_bn,'message'=>$row->message,'message_bn'=>$row->message_bn]:array_combine(['title','title_bn','message','message_bn'],$d);
    }
}
