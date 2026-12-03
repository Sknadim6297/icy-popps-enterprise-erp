<?php

namespace Tests\Feature\Inventory;

use App\Enums\GrnStatus;
use App\Enums\PurchaseOrderStatus;
use App\Models\GrnReceipt;
use App\Models\LiquidStockBatch;
use App\Models\PurchaseOrder;
use App\Models\Role;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\SupplierClaim;
use App\Models\User;
use App\Models\Warehouse;
use Database\Seeders\AdminUserSeeder;
use Database\Seeders\Phase2ProcurementSeeder;
use Database\Seeders\Phase3InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class GrnLiquidStockTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $storekeeper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolePermissionSeeder::class);
        $this->seed(AdminUserSeeder::class);
        $this->seed(Phase2ProcurementSeeder::class);
        $this->seed(Phase3InventorySeeder::class);

        $this->owner = User::query()->where('email', 'owner@icypopps.local')->first()
            ?? User::factory()->create(['email' => 'owner@icypopps.local']);
        $ownerRole = Role::query()->where('slug', 'business-owner')->first();
        if ($ownerRole) {
            $this->owner->roles()->syncWithoutDetaching([$ownerRole->id]);
        }
        $this->storekeeper = User::query()->where('email', 'store@icypopps.local')->firstOrFail();
    }

    protected function makeApprovedPo(int $qtyPcs = 1000, float $rate = 5.5): array
    {
        $supplier = Supplier::query()->firstOrFail();
        $warehouse = Warehouse::query()->firstOrFail();
        $product = \App\Models\Product::query()->firstOrFail();

        $po = $this->actingAs($this->owner)->postJson('/procurement/purchase-orders', [
            'supplier_id' => $supplier->id,
            'warehouse_id' => $warehouse->id,
            'submit' => true,
            'items' => [[
                'product_id' => $product->id,
                'quantity' => $qtyPcs,
                'order_unit' => 'pcs',
                'unit_rate' => $rate,
            ]],
        ])->assertCreated()->json('data');

        $this->actingAs($this->owner)
            ->postJson('/procurement/purchase-orders/'.$po['id'].'/approve')
            ->assertOk();

        return $po;
    }

    public function test_draft_grn_does_not_increase_stock(): void
    {
        $po = $this->makeApprovedPo(1000);

        $grn = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 980,
            'damaged_pcs' => 20,
            'batch_number' => 'BATCH-TEST-01',
            'expiry_date' => '2027-06-30',
            'post' => false,
        ])->assertCreated()->json('data');

        $this->assertSame('draft', $grn['status']);
        $this->assertSame(0, LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertFalse(DB::table('stock_movements')->where('type', 'grn_in')->exists());
    }

    public function test_post_grn_increases_liquid_stock_and_idempotent(): void
    {
        $po = $this->makeApprovedPo(1000);

        $created = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 980,
            'damaged_pcs' => 20,
            'batch_number' => 'BATCH-TEST-02',
            'expiry_date' => '2027-06-30',
            'idempotency_key' => 'grn-idem-1',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertSame('posted', $created['status']);
        $this->assertSame(960, $created['stocked_pcs']);
        $this->assertSame(960, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(0, (int) LiquidStockBatch::query()->sum('held_pcs'));
        $this->assertTrue(StockMovement::query()->where('type', 'grn_in')->exists());

        $dup = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 980,
            'damaged_pcs' => 20,
            'batch_number' => 'BATCH-TEST-02',
            'expiry_date' => '2027-06-30',
            'idempotency_key' => 'grn-idem-1',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertSame($created['id'], $dup['id']);
        $this->assertSame(960, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(1, GrnReceipt::query()->where('idempotency_key', 'grn-idem-1')->count());
    }

    public function test_duplicate_post_is_safe(): void
    {
        $po = $this->makeApprovedPo(100);

        $grn = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 100,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-DUP',
            'expiry_date' => '2027-01-01',
            'post' => true,
        ])->json('data');

        $this->actingAs($this->owner)
            ->postJson('/inventory/grns/'.$grn['id'].'/post')
            ->assertOk();

        $this->assertSame(100, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(1, StockMovement::query()->where('type', 'grn_in')->count());
    }

    public function test_partial_then_remaining_completes_po(): void
    {
        $po = $this->makeApprovedPo(1000);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 400,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-PART-1',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $poModel = PurchaseOrder::query()->findOrFail($po['id']);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $poModel->status);
        $this->assertSame(400, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 600,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-PART-2',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $poModel->refresh();
        $this->assertSame(PurchaseOrderStatus::FullyReceived, $poModel->status);
        $this->assertSame('GRN Completed', $poModel->status->label());
        $this->assertSame(1000, (int) LiquidStockBatch::query()->sum('available_pcs'));
    }

    public function test_excess_held_until_approved(): void
    {
        $po = $this->makeApprovedPo(1000);

        $grn = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 1008,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-EXCESS',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertSame(1000, $grn['stocked_pcs']);
        $this->assertSame(8, $grn['excess_pcs']);
        $this->assertSame(1000, (int) LiquidStockBatch::query()->where('status', 'available')->sum('available_pcs'));
        $this->assertSame(8, (int) LiquidStockBatch::query()->where('status', 'held_excess')->sum('held_pcs'));

        $this->actingAs($this->owner)
            ->postJson('/inventory/grns/'.$grn['id'].'/approve-excess')
            ->assertOk();

        $this->assertSame(1008, (int) LiquidStockBatch::query()->where('status', 'available')->sum('available_pcs'));
        $this->assertSame(0, (int) LiquidStockBatch::query()->where('status', 'held_excess')->sum('held_pcs'));
    }

    public function test_damaged_never_enters_available_stock_and_creates_claim(): void
    {
        $po = $this->makeApprovedPo(1000);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 980,
            'damaged_pcs' => 20,
            'batch_number' => 'BATCH-DMG',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $this->assertSame(960, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertTrue(SupplierClaim::query()->where('pcs', '>=', 20)->exists());
    }

    public function test_storekeeper_cannot_post_grn(): void
    {
        $po = $this->makeApprovedPo(100);

        $this->actingAs($this->storekeeper)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 100,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-SK',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertForbidden();

        $draft = $this->actingAs($this->storekeeper)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 100,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-SK-2',
            'expiry_date' => '2027-06-30',
            'post' => false,
        ])->assertCreated()->json('data');

        $this->actingAs($this->storekeeper)
            ->postJson('/inventory/grns/'.$draft['id'].'/post')
            ->assertForbidden();

        $this->assertSame(0, (int) LiquidStockBatch::query()->sum('available_pcs'));
    }

    public function test_warehouse_transfer_and_adjust(): void
    {
        $po = $this->makeApprovedPo(432);
        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-TR',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $batch = LiquidStockBatch::query()->where('status', 'available')->firstOrFail();
        $dest = Warehouse::query()->where('id', '!=', $batch->warehouse_id)->firstOrFail();

        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', [
            'type' => 'TRANSFER',
            'batch_id' => $batch->id,
            'quantity' => 100,
            'warehouse_to_id' => $dest->id,
            'idempotency_key' => 'xfer-basic-1',
        ])->assertOk();

        $batch->refresh();
        $this->assertSame(332, (int) $batch->available_pcs);
        $this->assertSame(100, (int) LiquidStockBatch::query()->where('warehouse_id', $dest->id)->sum('available_pcs'));

        $src2 = LiquidStockBatch::query()->where('warehouse_id', $dest->id)->where('available_pcs', '>', 0)->firstOrFail();
        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', [
            'type' => 'ADJUST',
            'batch_id' => $src2->id,
            'quantity' => 10,
            'idempotency_key' => 'adj-basic-1',
        ])->assertOk();

        $this->assertSame(90, (int) LiquidStockBatch::query()->where('warehouse_id', $dest->id)->sum('available_pcs'));
        $this->assertTrue(StockMovement::query()->where('type', 'adjust_out')->exists());
    }

    public function test_transfer_and_adjust_are_idempotent_and_reject_payload_reuse(): void
    {
        $po = $this->makeApprovedPo(500);
        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 500,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-IDEM',
            'expiry_date' => '2027-06-30',
            'post' => true,
        ])->assertCreated();

        $batch = LiquidStockBatch::query()->where('status', 'available')->firstOrFail();
        $dest = Warehouse::query()->where('id', '!=', $batch->warehouse_id)->firstOrFail();
        $before = (int) LiquidStockBatch::query()->sum('available_pcs');

        $payload = [
            'type' => 'TRANSFER',
            'batch_id' => $batch->id,
            'quantity' => 50,
            'warehouse_to_id' => $dest->id,
            'idempotency_key' => 'liq-xfer-idem-1',
            'notes' => 'idem transfer',
        ];

        $first = $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', $payload)->assertOk()->json('data');
        $mid = (int) LiquidStockBatch::query()->sum('available_pcs');
        $this->assertSame($before, $mid);

        $replay = $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', $payload)->assertOk()->json('data');
        $this->assertTrue((bool) ($replay['idempotent_replay'] ?? false));
        $this->assertSame($first['operation_id'], $replay['operation_id']);
        $this->assertSame($mid, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(1, \App\Models\LiquidStockOperation::query()->where('idempotency_key', 'liq-xfer-idem-1')->count());
        $this->assertSame(2, StockMovement::query()->where('notes', 'like', '%idem:liq-xfer-idem-1%')->count());

        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', array_merge($payload, [
            'quantity' => 51,
        ]))->assertStatus(422);

        // New intentional transfer with same qty but new key is allowed.
        $batch->refresh();
        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', [
            'type' => 'TRANSFER',
            'batch_id' => $batch->id,
            'quantity' => 50,
            'warehouse_to_id' => $dest->id,
            'idempotency_key' => 'liq-xfer-idem-2',
        ])->assertOk();
        $this->assertSame($before, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $destBatch = LiquidStockBatch::query()->where('warehouse_id', $dest->id)->where('available_pcs', '>', 0)->orderByDesc('id')->firstOrFail();
        $adjPayload = [
            'type' => 'ADJUST',
            'batch_id' => $destBatch->id,
            'quantity' => 5,
            'idempotency_key' => 'liq-adj-idem-1',
            'notes' => 'idem adjust',
        ];
        $beforeAdj = (int) LiquidStockBatch::query()->sum('available_pcs');
        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', $adjPayload)->assertOk();
        $this->assertSame($beforeAdj - 5, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->actingAs($this->owner)->postJson('/inventory/liquid/transfer-or-adjust', $adjPayload)->assertOk();
        $this->assertSame($beforeAdj - 5, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertSame(1, StockMovement::query()->where('type', 'adjust_out')->where('notes', 'like', '%idem:liq-adj-idem-1%')->count());
    }

    public function test_module_payload_lists_receivable_pos(): void
    {
        $this->makeApprovedPo(50);
        $this->actingAs($this->owner)
            ->getJson('/inventory/module-payload')
            ->assertOk()
            ->assertJsonStructure([
                'purchase_orders',
                'liquid_batches',
                'permissions' => ['create', 'post', 'transfer', 'adjust'],
                'inventory_note',
            ]);
    }

    public function test_liquid_display_consolidates_same_batch_layers_and_uses_reorder_level(): void
    {
        $po = $this->makeApprovedPo(864, 8.5);
        $product = \App\Models\Product::query()->firstOrFail();
        $product->update(['reorder_level' => 100]);

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-CONSOL-01',
            'expiry_date' => '2027-12-03',
            'idempotency_key' => 'grn-consol-1',
            'post' => true,
        ])->assertCreated();

        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-CONSOL-01',
            'expiry_date' => '2027-12-03',
            'idempotency_key' => 'grn-consol-2',
            'post' => true,
        ])->assertCreated();

        $this->assertSame(2, LiquidStockBatch::query()->count());
        $this->assertSame(864, (int) LiquidStockBatch::query()->sum('available_pcs'));

        $payload = $this->actingAs($this->owner)->getJson('/inventory/module-payload')->assertOk()->json();

        $this->assertCount(1, $payload['liquid_batches']);
        $this->assertCount(2, $payload['liquid_layers']);
        $this->assertSame(864, (int) $payload['liquid_batches'][0]['pcs']);
        $this->assertEquals(7344.0, (float) $payload['liquid_batches'][0]['valuation']);
        $this->assertSame('OK', $payload['liquid_batches'][0]['alert']);
        $this->assertSame(0, (int) $payload['low_stock_count']);
        $this->assertSame([], $payload['purchase_orders']);

        // Reject further GRN against completed PO.
        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 10,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-CONSOL-X',
            'expiry_date' => '2027-12-03',
            'post' => true,
        ])->assertStatus(422);
    }

    public function test_preview_variance_is_against_remaining(): void
    {
        $this->actingAs($this->owner)->postJson('/inventory/grn/preview', [
            'ordered_pcs' => 864,
            'remaining_pcs' => 432,
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
        ])->assertOk()
            ->assertJsonPath('variance', 0)
            ->assertJsonPath('stocked_pcs', 432)
            ->assertJsonPath('excess_pcs', 0)
            ->assertJsonPath('variance_text', '0 pcs (Exact)');
    }

    public function test_strawberry_style_864_partial_then_complete_valuation(): void
    {
        // Mirrors owner PO-2026-101 numbers without touching the live MySQL row.
        $po = $this->makeApprovedPo(864, 8.5);

        $preview = $this->actingAs($this->owner)->postJson('/inventory/grn/preview', [
            'ordered_pcs' => 864,
            'remaining_pcs' => 864,
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'pieces_per_packet' => 36,
            'packets_per_box' => 12,
        ])->assertOk()->json();

        $this->assertSame(432, $preview['stocked_pcs']);
        $this->assertSame(-432, $preview['variance']);

        $first = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-STRAW-1',
            'expiry_date' => '2027-06-30',
            'idempotency_key' => 'grn-straw-1',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertSame(432, $first['stocked_pcs']);
        // shortage_pcs on the GRN row is informational remaining variance; claims stay empty on intentional partials.
        $this->assertSame(0, SupplierClaim::query()->count());
        $this->assertSame(432, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertEquals(3672.0, (float) LiquidStockBatch::query()->get()->sum(fn ($b) => (float) $b->available_pcs * (float) $b->cost_per_piece));

        $poModel = PurchaseOrder::query()->findOrFail($po['id']);
        $this->assertSame(PurchaseOrderStatus::PartiallyReceived, $poModel->status);

        $payload = $this->actingAs($this->owner)->getJson('/inventory/module-payload')->assertOk()->json();
        $row = collect($payload['purchase_orders'])->firstWhere('id', $po['id']);
        $this->assertNotNull($row);
        $this->assertSame(432, $row['remainingPcs']);
        $this->assertSame(8.5, (float) $row['rate']);

        $second = $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-STRAW-2',
            'expiry_date' => '2027-06-30',
            'idempotency_key' => 'grn-straw-2',
            'post' => true,
        ])->assertCreated()->json('data');

        $this->assertSame(432, $second['stocked_pcs']);
        $poModel->refresh();
        $this->assertSame(PurchaseOrderStatus::FullyReceived, $poModel->status);
        $this->assertSame('GRN Completed', $poModel->status->label());
        $this->assertSame(864, (int) LiquidStockBatch::query()->sum('available_pcs'));
        $this->assertEquals(7344.0, (float) LiquidStockBatch::query()->get()->sum(fn ($b) => (float) $b->available_pcs * (float) $b->cost_per_piece));
        $this->assertSame(0, (int) DB::table('frozen_zone_stock')->count());

        $payloadDone = $this->actingAs($this->owner)->getJson('/inventory/module-payload')->assertOk()->json();
        $this->assertNull(collect($payloadDone['purchase_orders'])->firstWhere('id', $po['id']));

        // Duplicate idempotent submit must not increase stock.
        $this->actingAs($this->owner)->postJson('/inventory/grns', [
            'purchase_order_id' => $po['id'],
            'received_pcs' => 432,
            'damaged_pcs' => 0,
            'batch_number' => 'BATCH-STRAW-2',
            'expiry_date' => '2027-06-30',
            'idempotency_key' => 'grn-straw-2',
            'post' => true,
        ])->assertCreated();
        $this->assertSame(864, (int) LiquidStockBatch::query()->sum('available_pcs'));
    }

    public function test_next_grn_number_uses_numeric_max_not_lexicographic_order(): void
    {
        // Legacy / recovered numbers without zero-padding must not collide with padded seq.
        GrnReceipt::query()->create([
            'grn_number' => 'GRN-'.now()->format('Y').'-002',
            'purchase_order_id' => $this->makeApprovedPo(10)['id'],
            'purchase_order_item_id' => null,
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'warehouse_id' => Warehouse::query()->firstOrFail()->id,
            'product_id' => \App\Models\Product::query()->firstOrFail()->id,
            'flavor_name' => 'TEST',
            'size_name' => '40 ML',
            'status' => GrnStatus::Draft,
            'ordered_pcs' => 10,
            'previously_received_pcs' => 0,
            'received_pcs' => 1,
            'damaged_pcs' => 0,
            'accepted_pcs' => 1,
            'stocked_pcs' => 1,
            'shortage_pcs' => 0,
            'excess_pcs' => 0,
            'excess_approved_pcs' => 0,
            'batch_number' => 'BATCH-SEQ',
            'expiry_date' => '2027-12-03',
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'unit_rate_snapshot' => 5.5,
            'accepted_value' => 5.5,
            'claim_value' => 0,
            'is_family_pack' => false,
            'created_by' => $this->owner->id,
            'idempotency_key' => 'seq-legacy-002',
        ]);

        // Also insert a padded lower number that sorts higher lexicographically than a future padded 0003 conflict case.
        GrnReceipt::query()->create([
            'grn_number' => 'GRN-'.now()->format('Y').'-0001',
            'purchase_order_id' => PurchaseOrder::query()->firstOrFail()->id,
            'purchase_order_item_id' => null,
            'supplier_id' => Supplier::query()->firstOrFail()->id,
            'warehouse_id' => Warehouse::query()->firstOrFail()->id,
            'product_id' => \App\Models\Product::query()->firstOrFail()->id,
            'flavor_name' => 'TEST',
            'size_name' => '40 ML',
            'status' => GrnStatus::Draft,
            'ordered_pcs' => 10,
            'previously_received_pcs' => 0,
            'received_pcs' => 1,
            'damaged_pcs' => 0,
            'accepted_pcs' => 1,
            'stocked_pcs' => 1,
            'shortage_pcs' => 0,
            'excess_pcs' => 0,
            'excess_approved_pcs' => 0,
            'batch_number' => 'BATCH-SEQ-1',
            'expiry_date' => '2027-12-03',
            'pieces_per_packet_snapshot' => 36,
            'packets_per_box_snapshot' => 12,
            'unit_rate_snapshot' => 5.5,
            'accepted_value' => 5.5,
            'claim_value' => 0,
            'is_family_pack' => false,
            'created_by' => $this->owner->id,
            'idempotency_key' => 'seq-padded-0001',
        ]);

        $next = app(\App\Services\Inventory\GrnService::class)->nextGrnNumber();
        $this->assertSame('GRN-'.now()->format('Y').'-0003', $next);
    }
}
