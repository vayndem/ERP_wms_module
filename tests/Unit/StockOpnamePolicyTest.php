<?php

namespace Tests\Unit;

use App\Models\Gudang;
use App\Models\PembagianGudang;
use App\Models\User;
use App\Models\StockOpname;
use App\Policies\StockOpnamePolicy;
use Tests\TestCase;

class StockOpnamePolicyTest extends TestCase
{
    public function test_warehouse_controls_physical_count_and_submit(): void
    {
        $policy = new StockOpnamePolicy();
        $gudangId = (int) Gudang::where('aktif', true)->where('boleh_opname', true)->value('id');
        $warehouse = new User(['type' => User::ROLE_WAREHOUSE]);
        $warehouse->setRelation('pembagianGudangs', collect([new PembagianGudang(['gudang_id' => $gudangId, 'boleh_opname' => true])]));
        $opname = new StockOpname(['status' => StockOpname::DRAFT, 'warehouse_id' => $gudangId]);

        $this->assertTrue($policy->create($warehouse));
        $this->assertTrue($policy->update($warehouse, $opname));
        $this->assertTrue($policy->submit($warehouse, $opname));
        $this->assertFalse($policy->approve($warehouse, $opname));

        $opname->status = StockOpname::APPROVED;
        $this->assertFalse($policy->post($warehouse, $opname));
    }

    public function test_accounting_only_approves_submitted_document(): void
    {
        $policy = new StockOpnamePolicy();
        $accounting = new User(['type' => User::ROLE_ACCOUNTING]);
        $opname = new StockOpname(['status' => StockOpname::SUBMITTED]);

        $this->assertTrue($policy->approve($accounting, $opname));
        $this->assertTrue($policy->reject($accounting, $opname));
        $this->assertFalse($policy->create($accounting));
        $this->assertFalse($policy->post($accounting, $opname));
        $opname->status = StockOpname::APPROVED;
        $this->assertTrue($policy->post($accounting, $opname));
    }
}
