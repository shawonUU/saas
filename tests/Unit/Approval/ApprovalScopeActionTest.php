<?php
namespace Tests\Unit\Approval;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use PHPUnit\Framework\TestCase;

class ApprovalScopeActionTest extends TestCase
{
    public function test_write_methods_are_classified_and_reads_are_skipped(): void
    {
        $resolver=new ApprovalScopeResolver();
        $this->assertSame('create',$resolver->action('business.admin.sales.orders.new-order.store','POST'));
        $this->assertSame('create',$resolver->action('business.admin.inventory.movements.stock-transfer.store','POST'));
        $this->assertSame('update',$resolver->action('business.admin.sales.restaurant-pos.pay','POST'));
        $this->assertSame('update',$resolver->action('business.admin.sales.orders.order-details.update','PUT'));
        $this->assertSame('delete',$resolver->action('business.admin.configurations.customers.destroy','DELETE'));
        $this->assertNull($resolver->action('business.admin.sales.retail-pos.quote','POST'));
        $this->assertNull($resolver->action('business.admin.configurations.customers.index','GET'));
    }
}
