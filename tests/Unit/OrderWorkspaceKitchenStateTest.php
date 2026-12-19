<?php

namespace Tests\Unit;

use App\Services\Public\Business\Admin\Sales\Orders\OrderWorkspace;
use PHPUnit\Framework\TestCase;

final class OrderWorkspaceKitchenStateTest extends TestCase
{
    public function test_no_ticket_is_not_sent(): void
    {
        $this->assertSame('not_sent',OrderWorkspace::kitchenLabel([]));
        $this->assertSame('not_sent',OrderWorkspace::kitchenLabel(['draft'=>2]));
    }
    public function test_active_and_completed_states(): void
    {
        $this->assertSame('queued',OrderWorkspace::kitchenLabel(['queued'=>4]));
        $this->assertSame('preparing',OrderWorkspace::kitchenLabel(['queued'=>1,'preparing'=>2]));
        $this->assertSame('ready',OrderWorkspace::kitchenLabel(['ready'=>2,'served'=>1]));
        $this->assertSame('served',OrderWorkspace::kitchenLabel(['served'=>2]));
    }
    public function test_a_partially_ready_or_unsent_ticket_is_never_reported_ready(): void
    {
        $this->assertSame('queued',OrderWorkspace::kitchenLabel(['ready'=>1,'queued'=>2]));
        $this->assertSame('mixed',OrderWorkspace::kitchenLabel(['ready'=>1,'not_sent'=>1]));
        $this->assertSame('mixed',OrderWorkspace::kitchenLabel(['served'=>1,'draft'=>1]));
        $this->assertSame('not_sent',OrderWorkspace::kitchenLabel(['void'=>3]));
    }
}
