<?php
namespace App\Services\Public\Business\Admin\Approval\ApprovalWorkflows;

/** Explicit safe-write registry. Financial/stock posting endpoints MUST opt in with deferred posting. */
class ApprovalRegistry
{
    public const SAFE = [
        'customers' => 'business_customers',
        'suppliers' => 'config_suppliers',
        'units' => 'config_units',
        'sizes' => 'config_sizes',
        'colors' => 'config_colors',
        'brands' => 'config_brands',
        'categories' => 'config_categories',
        'sub-categories' => 'config_sub_categories',
        'taxes' => 'config_taxes',
        'currencies' => 'config_currencies',
        'payment-methods' => 'config_payment_methods',
        'shipping-methods' => 'config_shipping_methods',
        'dining-areas' => 'config_dining_areas',
        'tables' => 'config_dining_tables',
        'kitchen-stations' => 'config_kitchen_stations',
        'modifiers' => 'config_modifiers',
    ];

    public const CHILD_SAFE = [
        'business.admin.ecommerce.online-marketing.campaigns.store' => [
            'module'=>'ecommerce', 'menu'=>'online-marketing', 'child'=>'campaigns', 'table'=>'campaigns',
        ],
    ];

    public function forRoute(?string $route): ?array
    {
        if(isset(self::CHILD_SAFE[$route])) return in_array(self::CHILD_SAFE[$route]['table'],\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataRegistry::tables(),true)?null:self::CHILD_SAFE[$route];
        $prefix = 'business.admin.configurations.';
        if (!$route || !str_starts_with($route, $prefix) || !str_ends_with($route, '.store')) return null;
        $menu = substr($route, strlen($prefix), -strlen('.store'));
        return isset(self::SAFE[$menu]) && !isset(\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataRegistry::MODELS[$menu]) ? ['module' => 'configurations', 'menu' => $menu, 'child' => null, 'table' => self::SAFE[$menu]] : null;
    }

    public function tables(): array { return array_values(array_unique(array_merge(array_values(self::SAFE), array_column(self::CHILD_SAFE,'table')))); }

    public function triggerTables(): array {return array_values(array_diff($this->tables(),\App\Services\Public\Business\Admin\Configurations\Approval\MasterDataRegistry::tables()));}
    public function retiredTriggerTables(): array {return array_values(array_diff($this->tables(),$this->triggerTables()));}

    public function isSupported(string $type, int $scopeId): bool
    {
        $rows = \Illuminate\Support\Facades\DB::table('modules as m')->join('menus as n','n.module_id','=','m.id')
            ->where('m.slug','configurations')->whereIn('n.slug',array_keys(self::SAFE));
        if ($type === 'module') return $rows->where('m.id',$scopeId)->exists()
            || \Illuminate\Support\Facades\DB::table('modules')->where('slug','ecommerce')->where('id',$scopeId)->exists();
        if ($type === 'menu') return $rows->where('n.id',$scopeId)->exists()
            || \Illuminate\Support\Facades\DB::table('menus as n')->join('modules as m','m.id','=','n.module_id')
                ->where('m.slug','ecommerce')->where('n.slug','online-marketing')->where('n.id',$scopeId)->exists();
        if ($type === 'child') return \Illuminate\Support\Facades\DB::table('child_menus as c')
            ->join('menus as n','n.id','=','c.menu_id')->join('modules as m','m.id','=','n.module_id')
            ->where('m.slug','ecommerce')->where('n.slug','online-marketing')->where('c.slug','campaigns')
            ->where('c.id',$scopeId)->exists();
        return false; // Transaction-heavy writes require explicit deferred posting integration.
    }
}
