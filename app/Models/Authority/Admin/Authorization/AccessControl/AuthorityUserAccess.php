<?php
namespace App\Models\Authority\Admin\Authorization\AccessControl;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityUserAccess extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_user_accesses';
    protected $guarded = [];

}
