<?php
namespace Tests\Unit\Approval;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalRegistry;
use PHPUnit\Framework\TestCase;
class ApprovalRegistryTest extends TestCase
{
    public function test_customer_create_is_safe_mapped():void
    {
        $value=(new ApprovalRegistry())->forRoute('business.admin.configurations.customers.store');
        self::assertSame('business_customers',$value['table']);
        self::assertSame('customers',$value['menu']);
    }
    public function test_campaign_child_menu_can_be_approved():void
    {
        $value=(new ApprovalRegistry())->forRoute('business.admin.ecommerce.online-marketing.campaigns.store');
        self::assertSame('campaigns',$value['table']);self::assertSame('campaigns',$value['child']);
    }
    public function test_pos_and_stock_posting_must_not_be_automatically_approved():void
    {
        $value=new ApprovalRegistry();
        self::assertNull($value->forRoute('business.admin.sales.restaurant-pos.checkout'));
        self::assertNull($value->forRoute('business.admin.purchase.receiving.new-grn.store'));
    }
}
