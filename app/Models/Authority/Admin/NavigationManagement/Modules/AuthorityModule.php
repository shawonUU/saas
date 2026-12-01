<?php
namespace App\Models\Authority\Admin\NavigationManagement\Modules;
use App\Models\Concerns\ErpCrud;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class AuthorityModule extends Model
{
    use ErpCrud, SoftDeletes;
    protected $table = 'authority_modules';
    protected $guarded = [];
    public function menus() { return $this->hasMany(\App\Models\Authority\Admin\NavigationManagement\Menus\AuthorityMenu::class, 'module_id')->orderBy('sort_order'); }
}
