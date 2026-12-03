<?php

namespace Database\Seeders;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Flavor;
use App\Models\PackagingUnit;
use App\Models\Permission;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\Role;
use App\Models\Size;
use App\Models\Supplier;
use App\Models\SupplierPriceHistory;
use App\Models\SupplierProduct;
use App\Models\User;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class Phase2ProcurementSeeder extends Seeder
{
    public function run(): void
    {
        $this->seedPermissions();
        $this->seedOrgSkeleton();
        $this->seedPackaging();
        $this->seedUsers();

        // Demo catalog (flavors/products/suppliers/warehouses) only for automated tests
        // or when SEED_DEMO_CATALOG=true. Never auto-restores into the live app database.
        if ($this->shouldSeedDemoCatalog()) {
            $this->seedOrgWarehouses();
            $this->seedCatalog();
            $this->seedSuppliersAndMappings();
        }
    }

    protected function shouldSeedDemoCatalog(): bool
    {
        if (filter_var(env('SEED_DEMO_CATALOG', false), FILTER_VALIDATE_BOOLEAN)) {
            return true;
        }

        return app()->environment('testing');
    }

    protected function seedPermissions(): void
    {
        $perms = [
            ['name' => 'View suppliers', 'slug' => 'supplier.view', 'module' => 'supplier-purchase'],
            ['name' => 'Create suppliers', 'slug' => 'supplier.create', 'module' => 'supplier-purchase'],
            ['name' => 'Edit suppliers', 'slug' => 'supplier.edit', 'module' => 'supplier-purchase'],
            ['name' => 'View supplier bank', 'slug' => 'supplier.view-bank', 'module' => 'supplier-purchase'],
            ['name' => 'Manage products & packaging', 'slug' => 'product.manage', 'module' => 'supplier-purchase'],
            ['name' => 'View purchase orders', 'slug' => 'purchase-order.view', 'module' => 'supplier-purchase'],
            ['name' => 'Create purchase orders', 'slug' => 'purchase-order.create', 'module' => 'supplier-purchase'],
            ['name' => 'Edit purchase orders', 'slug' => 'purchase-order.edit', 'module' => 'supplier-purchase'],
            ['name' => 'Approve purchase orders', 'slug' => 'purchase-order.approve', 'module' => 'supplier-purchase'],
            ['name' => 'Cancel purchase orders', 'slug' => 'purchase-order.cancel', 'module' => 'supplier-purchase'],
            ['name' => 'Export purchase orders', 'slug' => 'purchase-order.export', 'module' => 'supplier-purchase'],
        ];

        foreach ($perms as $perm) {
            Permission::query()->updateOrCreate(['slug' => $perm['slug']], $perm);
        }

        $owner = Role::query()->where('slug', 'business-owner')->first();
        $manager = Role::query()->where('slug', 'operations-manager')->first();
        $storekeeper = Role::query()->where('slug', 'storekeeper')->first();
        $accounts = Role::query()->where('slug', 'accounts-officer')->first();

        $all = Permission::query()->pluck('id');
        $owner?->permissions()->syncWithoutDetaching($all);

        $managerPerms = Permission::query()->whereIn('slug', [
            'module.supplier-purchase.view',
            'supplier.view', 'supplier.create', 'supplier.edit',
            'product.manage',
            'purchase-order.view', 'purchase-order.create', 'purchase-order.edit',
            'purchase-order.approve', 'purchase-order.cancel', 'purchase-order.export',
        ])->pluck('id');
        $manager?->permissions()->syncWithoutDetaching($managerPerms);

        $storePerms = Permission::query()->whereIn('slug', [
            'module.supplier-purchase.view',
            'supplier.view',
            'product.manage',
            'purchase-order.view', 'purchase-order.create', 'purchase-order.edit',
        ])->pluck('id');
        $storekeeper?->permissions()->syncWithoutDetaching($storePerms);

        $acctPerms = Permission::query()->whereIn('slug', [
            'module.supplier-purchase.view',
            'supplier.view', 'supplier.view-bank',
            'purchase-order.view', 'purchase-order.export',
        ])->pluck('id');
        $accounts?->permissions()->syncWithoutDetaching($acctPerms);
    }

    protected function seedOrgSkeleton(): void
    {
        $company = Company::query()->updateOrCreate(
            ['code' => 'IPHQ'],
            ['name' => 'Icy Popps HQ', 'is_active' => true]
        );

        Branch::query()->updateOrCreate(
            ['company_id' => $company->id, 'code' => 'KOL'],
            ['name' => 'Kolkata Branch', 'is_active' => true]
        );
        Branch::query()->updateOrCreate(
            ['company_id' => $company->id, 'code' => 'GHT'],
            ['name' => 'Ghatal Branch', 'is_active' => true]
        );
    }

    protected function seedOrgWarehouses(): void
    {
        $kol = Branch::query()->where('code', 'KOL')->first();
        $gha = Branch::query()->where('code', 'GHT')->first();

        if ($kol) {
            Warehouse::query()->updateOrCreate(
                ['code' => 'CCS-KOL'],
                ['branch_id' => $kol->id, 'name' => 'Central Cold Storage (Kolkata)', 'location' => 'Kolkata', 'is_active' => true]
            );
        }
        if ($gha) {
            Warehouse::query()->updateOrCreate(
                ['code' => 'DEP-GHT'],
                ['branch_id' => $gha->id, 'name' => 'Ghatal Depot (West Bengal)', 'location' => 'Ghatal', 'is_active' => true]
            );
        }
    }

    protected function seedPackaging(): void
    {
        foreach ([
            ['code' => 'pcs', 'name' => 'Piece', 'base_pieces' => 1, 'description' => '1 Piece = 1 piece'],
            ['code' => 'packets', 'name' => 'Packet', 'base_pieces' => 36, 'description' => '1 Packet = 36 pieces (default)'],
            ['code' => 'boxes', 'name' => 'Box', 'base_pieces' => 432, 'description' => '1 Box = 12 packets = 432 pieces (default)'],
        ] as $row) {
            PackagingUnit::query()->updateOrCreate(['code' => $row['code']], $row + ['is_active' => true]);
        }
    }

    protected function seedCatalog(): void
    {
        ProductCategory::query()->updateOrCreate(
            ['code' => 'ICE-POP'],
            ['name' => 'Ice Popps', 'description' => 'Frozen ice pop SKUs', 'is_active' => true]
        );

        $flavors = [
            'ZESTY LEMON', 'GUAVA DELIGHT', 'TASTY MIX FRUIT', 'STRAWBERRY LOVE', 'KACHHI KERI',
            'SPICY JEERA', 'MANGO BANGO', 'TANGY ORANGE', 'KALA KHATTA', 'CHATPATI IMLI',
            'FAMILY PACK (11 PCS)',
        ];
        foreach ($flavors as $name) {
            Flavor::query()->updateOrCreate(
                ['code' => strtoupper(str_replace([' ', '(', ')'], ['_', '', ''], $name))],
                ['name' => $name, 'is_active' => true]
            );
        }

        foreach ([
            ['code' => '40ML', 'name' => '40 ML', 'volume_ml' => 40, 'label' => '40 ML (MRP ₹15)', 'mrp_default' => 15],
            ['code' => '80ML', 'name' => '80 ML', 'volume_ml' => 80, 'label' => '80 ML (MRP ₹25)', 'mrp_default' => 25],
            ['code' => '70ML', 'name' => '70 ML', 'volume_ml' => 70, 'label' => '70 ML Family Pack (MRP ₹220)', 'mrp_default' => 220],
        ] as $size) {
            Size::query()->updateOrCreate(['code' => $size['code']], $size + ['is_active' => true]);
        }

        $category = ProductCategory::query()->where('code', 'ICE-POP')->first();
        $size40 = Size::query()->where('code', '40ML')->first();
        $size80 = Size::query()->where('code', '80ML')->first();
        $size70 = Size::query()->where('code', '70ML')->first();

        foreach (Flavor::query()->where('name', '!=', 'FAMILY PACK (11 PCS)')->get() as $flavor) {
            foreach ([[$size40, 15, 5.5], [$size80, 25, 9.0]] as [$size, $mrp, $rate]) {
                $sku = strtoupper($flavor->code.'-'.$size->code);
                Product::query()->updateOrCreate(
                    ['sku' => $sku],
                    [
                        'product_code' => $sku,
                        'name' => $flavor->name.' '.$size->name,
                        'flavor_id' => $flavor->id,
                        'size_id' => $size->id,
                        'category_id' => $category?->id,
                        'selling_price' => $mrp,
                        'mrp' => $mrp,
                        'purchase_rate' => $rate,
                        'cost_per_piece' => $rate,
                        'pieces_per_packet' => 36,
                        'packets_per_box' => 12,
                        'batch_tracking' => true,
                        'expiry_tracking' => true,
                        'reorder_level' => 432,
                        'is_active' => true,
                    ]
                );
            }
        }

        $fp = Flavor::query()->where('name', 'FAMILY PACK (11 PCS)')->first();
        if ($fp && $size70) {
            Product::query()->updateOrCreate(
                ['sku' => 'FAMILY_PACK_11_PCS-70ML'],
                [
                    'product_code' => 'FAMILY_PACK_11_PCS-70ML',
                    'name' => 'FAMILY PACK (11 PCS) 70 ML',
                    'flavor_id' => $fp->id,
                    'size_id' => $size70->id,
                    'category_id' => $category?->id,
                    'selling_price' => 220,
                    'mrp' => 220,
                    'purchase_rate' => 85,
                    'cost_per_piece' => 85,
                    'pieces_per_packet' => 1,
                    'packets_per_box' => 12,
                    'is_active' => true,
                ]
            );
        }
    }

    protected function seedSuppliersAndMappings(): void
    {
        $defs = [
            ['code' => 'SUP-BFE', 'name' => 'Bengal Flavours & Essences Ltd.', 'on_time_percent' => 96, 'opening_balance' => 42500],
            ['code' => 'SUP-ELC', 'name' => 'Eastern Liquid Concentrates', 'on_time_percent' => 91, 'opening_balance' => 18900],
            ['code' => 'SUP-HBB', 'name' => 'Hooghly Beverage Bottlers', 'on_time_percent' => 88, 'opening_balance' => 11400],
        ];

        foreach ($defs as $def) {
            $supplier = Supplier::query()->updateOrCreate(
                ['code' => $def['code']],
                [
                    'name' => $def['name'],
                    'contact_person' => 'Purchase Desk',
                    'mobile' => '9000000000',
                    'email' => strtolower($def['code']).'@example.test',
                    'address' => 'West Bengal',
                    'payment_terms' => 'Net 15',
                    'on_time_percent' => $def['on_time_percent'],
                    'opening_balance' => $def['opening_balance'],
                    'bank_name' => 'HDFC Bank',
                    'bank_account_no' => 'XXXX'.substr($def['code'], -3).'001',
                    'bank_ifsc' => 'HDFC0001234',
                    'is_active' => true,
                ]
            );

            // Map a few active products
            foreach (Product::query()->where('is_active', true)->limit(6)->get() as $product) {
                $ppp = (int) $product->pieces_per_packet;
                $ppb = (int) $product->packets_per_box;
                $rate = (string) $product->purchase_rate;
                $mapping = SupplierProduct::query()->updateOrCreate(
                    [
                        'supplier_id' => $supplier->id,
                        'product_id' => $product->id,
                        'effective_date' => now()->toDateString(),
                    ],
                    [
                        'supplier_sku' => $supplier->code.'-'.$product->sku,
                        'rate_per_piece' => $rate,
                        'rate_per_packet' => bcmul($rate, (string) $ppp, 4),
                        'rate_per_box' => bcmul($rate, (string) ($ppp * $ppb), 4),
                        'pieces_per_packet' => $ppp,
                        'packets_per_box' => $ppb,
                        'min_order_qty' => 36,
                        'order_unit' => 'pcs',
                        'lead_time_days' => 3,
                        'is_active' => true,
                    ]
                );

                if (! $mapping->priceHistories()->exists()) {
                    SupplierPriceHistory::query()->create([
                        'supplier_product_id' => $mapping->id,
                        'rate_per_piece' => $mapping->rate_per_piece,
                        'rate_per_packet' => $mapping->rate_per_packet,
                        'rate_per_box' => $mapping->rate_per_box,
                        'pieces_per_packet' => $mapping->pieces_per_packet,
                        'packets_per_box' => $mapping->packets_per_box,
                        'effective_from' => now()->toDateString(),
                    ]);
                }
            }
        }
    }

    protected function seedUsers(): void
    {
        $manager = User::query()->updateOrCreate(
            ['email' => 'manager@icypopps.local'],
            [
                'name' => 'Operations Manager',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );
        $role = Role::query()->where('slug', 'operations-manager')->first();
        if ($role) {
            $manager->roles()->syncWithoutDetaching([$role->id]);
        }

        $store = User::query()->updateOrCreate(
            ['email' => 'store@icypopps.local'],
            [
                'name' => 'Storekeeper',
                'password' => Hash::make('password'),
                'is_active' => true,
                'email_verified_at' => now(),
            ]
        );
        $storeRole = Role::query()->where('slug', 'storekeeper')->first();
        if ($storeRole) {
            $store->roles()->syncWithoutDetaching([$storeRole->id]);
        }
    }
}
