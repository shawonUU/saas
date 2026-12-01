<?php
namespace App\Models\Authority\Admin\Authorization\ExtraPermissions;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityUserPermission extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_user_permissions';
    protected $guarded = [];

}
