<?php

namespace App\Http\Controllers\Authority\Settings\Audit\ActivityLogs;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ActivityLogController extends Controller
{
    public function index(Request $request)
    {
        $query=AuditLog::query()->latest('id');
        $list=app(\App\Services\Authority\Admin\Shared\Lists\AuthorityListService::class);
        $list->filter($query,$request,[
            'time'=>['dates',['created_at']], 'business'=>['number','business_id'],
            'record'=>['textAny',['subject_table','subject_id']], 'action'=>['text','action'],
            'actor'=>['textAny',['actor_name','actor_type']]
        ]);
        if($response=$list->export($query,$request,[
            'created_at'=>['label'=>'Time'],'business_id'=>['label'=>'Business'],
            'subject_table'=>['label'=>'Table'],'subject_id'=>['label'=>'Record ID'],
            'action'=>['label'=>'Action'],'actor_name'=>['label'=>'Actor']
        ],'Authority Audit Logs'))return $response;
        return view('authority.settings.audit.activity-logs.index',[
            'logs'=>$query->paginate($list->perPage($request,25))->withQueryString()
        ]);
    }
}
