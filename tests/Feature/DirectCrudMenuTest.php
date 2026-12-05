<?php

namespace Tests\Feature;

use App\Models\ChildMenu;
use App\Models\Menu;
use App\Models\Module;
use Database\Seeders\ModuleMenuSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DirectCrudMenuTest extends TestCase
{
    use RefreshDatabase;

    public function test_reseeding_retires_old_crud_children_without_removing_their_ids(): void
    {
        $this->seed(ModuleMenuSeeder::class);
        $sales = Module::where('slug', 'sales')->firstOrFail();
        $orders = Menu::where('module_id', $sales->id)->where('slug', 'orders')->firstOrFail();
        $legacy = ChildMenu::withTrashed()->updateOrCreate(
            ['menu_id' => $orders->id, 'slug' => 'new-order'],
            ['name' => 'New Order', 'approval_status' => 'Approved', 'is_active' => true, 'deleted_at' => null]
        );
        $this->seed(ModuleMenuSeeder::class);
        $this->seed(ModuleMenuSeeder::class);
        $this->assertSame($orders->id, Menu::where('module_id', $sales->id)->where('slug', 'orders')->value('id'));
        $this->assertTrue($orders->children()->get()->isEmpty());
        $this->assertSoftDeleted('child_menus', ['id' => $legacy->id]);
        $reports = Menu::where('module_id', $sales->id)->where('slug', 'reports')->firstOrFail();
        $this->assertTrue($reports->children()->where('slug', 'sales-summary')->exists());
    }

    public function test_implemented_direct_menus_register_index_and_store_under_the_same_menu(): void
    {
        foreach (['sales.orders', 'sales.quotations', 'sales.returns', 'purchase.purchase-orders', 'purchase.receiving', 'purchase.purchase-returns'] as $scope) {
            $uri = str_replace('.', '/', $scope);
            $index = Route::getRoutes()->getByName('business.admin.'.$scope.'.index');
            $store = Route::getRoutes()->getByName('business.admin.'.$scope.'.store');
            $this->assertNotNull($index);
            $this->assertNotNull($store);
            $this->assertSame($uri, $index->uri());
            $this->assertSame($uri, $store->uri());
            $this->assertContains('GET', $index->methods());
            $this->assertContains('POST', $store->methods());
            if ($scope !== 'purchase.purchase-returns') {
                $create = Route::getRoutes()->getByName('business.admin.'.$scope.'.create');
                $this->assertNotNull($create);
                $this->assertSame($uri.'/create', $create->uri());
            }
        }
    }
}
