<?php
namespace App\Models\Authority\Admin\Authorization\Roles;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityRole extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_roles';
    protected $guarded = [];
    public function users() { return $this->hasMany(\App\Models\AuthorityUser::class, 'role_id'); }
}
