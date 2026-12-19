<?php
namespace Tests\Unit\Approval;
use App\Services\Public\Business\Admin\Approval\ApprovalWorkflows\ApprovalScopeResolver;
use PHPUnit\Framework\TestCase;

class ApprovalScopeActionTest extends TestCase
{
    public function test_write_methods_are_classified_and_reads_are_skipped(): void
    {
        $resolver=new ApprovalScopeResolver();
        $this->assertSame('create',$resolver->action('business.admin.sales.orders.store','POST'));
        $this->assertSame('create',$resolver->action('business.admin.inventory.movements.stock-transfer.store','POST'));
        $this->assertSame('update',$resolver->action('business.admin.sales.restaurant-pos.pay','POST'));
        $this->assertSame('update',$resolver->action('business.admin.sales.orders.update','PUT'));
        $this->assertSame('delete',$resolver->action('business.admin.configurations.customers.destroy','DELETE'));
        $this->assertNull($resolver->action('business.admin.sales.retail-pos.quote','POST'));
        $this->assertNull($resolver->action('business.admin.configurations.customers.index','GET'));
    }

    public function test_only_exact_authentication_writes_are_excluded_from_document_approval(): void
    {
        $resolver = new ApprovalScopeResolver();
        foreach (['password.email', 'password.update', 'login.post', 'logout'] as $suffix) {
            $this->assertNull($resolver->action('business.admin.'.$suffix, 'POST'));
        }
        $this->assertSame('create', $resolver->action('business.admin.authorization.users.store', 'POST'));
        $this->assertSame('update', $resolver->action('business.admin.authorization.users.password.update', 'POST'));
        $this->assertSame('create', $resolver->action('business.admin.sales.quotations.store', 'POST'));
        $this->assertSame('update', $resolver->action('business.admin.sales.quotations.convert', 'POST'));
        $this->assertSame('create', $resolver->action('business.admin.sales.unknown.store', 'POST'));
    }
}
