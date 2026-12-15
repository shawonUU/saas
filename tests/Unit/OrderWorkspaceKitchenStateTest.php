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
}
