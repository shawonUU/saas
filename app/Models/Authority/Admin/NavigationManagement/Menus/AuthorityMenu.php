<?php
namespace App\Models\Authority\Admin\NavigationManagement\Menus;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityMenu extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_menus';
    protected $guarded = [];
    public function module() { return $this->belongsTo(\App\Models\Authority\Admin\NavigationManagement\Modules\AuthorityModule::class, 'module_id'); }
    public function children() { return $this->hasMany(\App\Models\Authority\Admin\NavigationManagement\ChildMenus\AuthorityChildMenu::class, 'menu_id')->orderBy('sort_order'); }
}
