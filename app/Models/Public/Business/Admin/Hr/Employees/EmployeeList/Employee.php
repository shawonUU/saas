<?php
namespace App\Models\Public\Business\Admin\Hr\Employees\EmployeeList;
use Illuminate\Database\Eloquent\Model;
class Employee extends Model
{
    protected $table='hr_employees';
    protected $guarded=['id','business_id','approval_status','approved_by','approved_at','created_by'];
    protected $casts=['is_active'=>'boolean'];
}
