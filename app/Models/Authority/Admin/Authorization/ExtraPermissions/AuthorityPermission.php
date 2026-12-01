<?php
namespace App\Models\Authority\Admin\Authorization\ExtraPermissions;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityPermission extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_permissions';
    protected $guarded = [];

}
