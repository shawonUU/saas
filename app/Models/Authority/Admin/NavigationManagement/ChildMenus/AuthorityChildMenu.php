<?php
namespace App\Models\Authority\Admin\NavigationManagement\ChildMenus;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityChildMenu extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_child_menus';
    protected $guarded = [];
    public function menu() { return $this->belongsTo(\App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu::class, 'menu_id'); }
}
