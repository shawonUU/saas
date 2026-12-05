<?php
namespace App\Models\Public\Business\Admin\Hr\Attendance\DailyAttendance;
use Illuminate\Database\Eloquent\Model;
class Attendance extends Model
{
    protected $table='hr_attendances';
    protected $guarded=['id','business_id','approval_status','approved_by','approved_at','requested_by','active_date'];
}
