<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class RequisitionItemInventariableTest extends TestCase
{
    use RefreshDatabase;

    public function test_requisition_items_have_non_inventory_default_field(): void
    {
        $this->assertTrue(Schema::hasColumn('requisition_items', 'es_inventariable'));
    }

    public function test_only_explicitly_exempt_items_can_be_valid_without_budget_classification(): void
    {
        $item = new \App\Models\RequisitionItem([
            'product_service_id' => 1, 'cost_center_id' => 1, 'quantity' => 1,
            'budget_exempt_non_inventory' => true,
        ]);
        $this->assertTrue($item->isValid());
        $item->budget_exempt_non_inventory = null;
        $this->assertFalse($item->isValid());
    }
}
