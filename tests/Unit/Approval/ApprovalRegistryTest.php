<?php
namespace Tests\Unit\Approval;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use PHPUnit\Framework\TestCase;
class ApprovalRegistryTest extends TestCase
{
    public function test_customer_create_uses_document_registry_not_legacy_insert_trigger():void
    {
        $value=(new ApprovalRegistry())->forRoute('business.admin.configurations.customers.store');
        self::assertNull($value);
        $registry=new \App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry();
        self::assertContains('business.admin.configurations.customers.store',$registry::routes());
        self::assertSame('master_data_requests',$registry->definition('configurations.customers.change')['table']);
        self::assertNotContains('business_customers',(new ApprovalRegistry())->triggerTables());
    }
    public function test_campaign_child_menu_can_be_approved():void
    {
        $value=(new ApprovalRegistry())->forRoute('business.admin.ecommerce.online-marketing.campaigns.store');
        self::assertNull($value);
        $registry=new \App\Services\Public\Business\Admin\Approval\Core\ApprovalActionRegistry();
        self::assertContains('business.admin.ecommerce.online-marketing.campaigns.toggle',$registry::routes());
        $def=$registry->definition('ecommerce.online-marketing.campaigns.change');
        self::assertSame('master_data_requests',$def['table']);self::assertSame('campaigns',$def['child']);
        self::assertSame([], (new ApprovalRegistry())->triggerTables());
    }
    public function test_pos_and_stock_posting_must_not_be_automatically_approved():void
    {
        $value=new ApprovalRegistry();
        self::assertNull($value->forRoute('business.admin.sales.restaurant-pos.checkout'));
        self::assertNull($value->forRoute('business.admin.purchase.receiving.store'));
    }
}
