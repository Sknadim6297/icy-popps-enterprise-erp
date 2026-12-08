<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $hasIndex = static function (string $table, string $name): bool {
            return DB::table('information_schema.statistics')->where('table_schema', DB::getDatabaseName())->where('table_name', $table)->where('index_name', $name)->exists();
        };
        $hasColumnsIndex = static function (string $table, array $columns, bool $unique = false) use ($hasIndex): bool {
            $expected = implode(',', $columns);
            foreach (DB::select("SELECT INDEX_NAME, NON_UNIQUE, GROUP_CONCAT(COLUMN_NAME ORDER BY SEQ_IN_INDEX) AS cols FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? GROUP BY INDEX_NAME, NON_UNIQUE", [DB::getDatabaseName(), $table]) as $index) {
                if ((int) $index->NON_UNIQUE === ($unique ? 0 : (int) $index->NON_UNIQUE) && $index->cols === $expected) return true;
            }
            return false;
        };
        $hasForeign = static function (string $table, string $column, string $referenced): bool {
            return DB::table('information_schema.key_column_usage')->where('constraint_schema', DB::getDatabaseName())->where('table_name', $table)->where('column_name', $column)->where('referenced_table_name', $referenced)->exists();
        };
        $ensureIndex = static function (string $table, array $columns, string $name, bool $unique = false) use ($hasIndex, $hasColumnsIndex): void {
            if (! $hasIndex($table, $name) && ! $hasColumnsIndex($table, $columns, $unique)) {
                Schema::table($table, function (Blueprint $blueprint) use ($columns, $name, $unique): void { $unique ? $blueprint->unique($columns, $name) : $blueprint->index($columns, $name); });
            }
        };
        $ensureForeign = static function (string $table, string $column, string $referenced, string $name) use ($hasForeign): void {
            if (! $hasForeign($table, $column, $referenced)) {
                Schema::table($table, function (Blueprint $blueprint) use ($column, $referenced, $name): void { $blueprint->foreign($column, $name)->references('id')->on($referenced)->restrictOnDelete(); });
            }
        };
        $ensureColumns = static function (string $table, array $definitions): void {
            if (! Schema::hasTable($table)) return;
            Schema::table($table, function (Blueprint $blueprint) use ($table, $definitions): void {
                foreach ($definitions as $column => $definition) if (! Schema::hasColumn($table, $column)) $definition($blueprint);
            });
        };

        $ensureColumns('franchises', [
            'contact_email' => fn (Blueprint $t) => $t->string('contact_email', 160)->nullable(), 'contact_phone' => fn (Blueprint $t) => $t->string('contact_phone', 40)->nullable(),
            'address' => fn (Blueprint $t) => $t->string('address', 255)->nullable(), 'agreement_number' => fn (Blueprint $t) => $t->string('agreement_number', 64)->nullable(),
            'agreement_start' => fn (Blueprint $t) => $t->date('agreement_start')->nullable(), 'payment_terms' => fn (Blueprint $t) => $t->string('payment_terms', 120)->nullable(),
        ]);
        $ensureIndex('franchises', ['is_active', 'valid_till'], 'fr_active_valid_idx');

        if (! Schema::hasTable('franchise_stock_layers')) Schema::create('franchise_stock_layers', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('franchise_id'); $t->unsignedBigInteger('frozen_dispatch_id'); $t->unsignedBigInteger('product_id'); $t->unsignedBigInteger('freezing_batch_id')->nullable();
            $t->string('zone_code', 64); $t->string('batch_number', 64); $t->string('source_batch_code', 64)->nullable(); $t->date('expiry_date')->nullable(); $t->decimal('unit_cost', 14, 4)->default(0); $t->unsignedInteger('received_pcs'); $t->unsignedInteger('available_pcs'); $t->timestamps();
            $t->index(['franchise_id', 'available_pcs'], 'fsl_franchise_available_idx'); $t->index(['franchise_id', 'expiry_date'], 'fsl_franchise_expiry_idx');
            $t->foreign('franchise_id', 'fsl_franchise_fk')->references('id')->on('franchises')->restrictOnDelete(); $t->foreign('frozen_dispatch_id', 'fsl_dispatch_fk')->references('id')->on('frozen_dispatches')->restrictOnDelete(); $t->foreign('product_id', 'fsl_product_fk')->references('id')->on('products')->restrictOnDelete(); $t->foreign('freezing_batch_id', 'fsl_batch_fk')->references('id')->on('freezing_batches')->restrictOnDelete();
        });
        $ensureColumns('franchise_stock_layers', ['franchise_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_id'),'frozen_dispatch_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('frozen_dispatch_id'),'product_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('product_id'),'freezing_batch_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('freezing_batch_id')->nullable(),'zone_code'=>fn(Blueprint $t)=>$t->string('zone_code',64),'batch_number'=>fn(Blueprint $t)=>$t->string('batch_number',64),'source_batch_code'=>fn(Blueprint $t)=>$t->string('source_batch_code',64)->nullable(),'expiry_date'=>fn(Blueprint $t)=>$t->date('expiry_date')->nullable(),'unit_cost'=>fn(Blueprint $t)=>$t->decimal('unit_cost',14,4)->default(0),'received_pcs'=>fn(Blueprint $t)=>$t->unsignedInteger('received_pcs'),'available_pcs'=>fn(Blueprint $t)=>$t->unsignedInteger('available_pcs'),'created_at'=>fn(Blueprint $t)=>$t->timestamp('created_at')->nullable(),'updated_at'=>fn(Blueprint $t)=>$t->timestamp('updated_at')->nullable()]);
        $ensureIndex('franchise_stock_layers', ['franchise_id','available_pcs'], 'fsl_franchise_available_idx'); $ensureIndex('franchise_stock_layers', ['franchise_id','expiry_date'], 'fsl_franchise_expiry_idx');
        $ensureForeign('franchise_stock_layers','franchise_id','franchises','fsl_franchise_fk'); $ensureForeign('franchise_stock_layers','frozen_dispatch_id','frozen_dispatches','fsl_dispatch_fk'); $ensureForeign('franchise_stock_layers','product_id','products','fsl_product_fk'); $ensureForeign('franchise_stock_layers','freezing_batch_id','freezing_batches','fsl_batch_fk');

        if (! Schema::hasTable('franchise_sales')) Schema::create('franchise_sales', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('franchise_id'); $t->date('reported_on'); $t->unsignedInteger('sold_pcs'); $t->decimal('unit_sell_price',14,2); $t->decimal('turnover',14,2); $t->string('revenue_model',32); $t->decimal('rate_val',12,2); $t->decimal('hybrid_base',12,2)->default(0); $t->decimal('company_share',14,2); $t->decimal('partner_share',14,2); $t->string('idempotency_key',64); $t->string('payload_hash',64); $t->text('notes')->nullable(); $t->unsignedBigInteger('reported_by'); $t->timestamps();
            $t->unique('idempotency_key','fs_idempotency_uq'); $t->index(['franchise_id','reported_on'],'fs_franchise_date_idx'); $t->foreign('franchise_id','fs_franchise_fk')->references('id')->on('franchises')->restrictOnDelete(); $t->foreign('reported_by','fs_reported_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
        $ensureColumns('franchise_sales', ['franchise_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_id'),'reported_on'=>fn(Blueprint $t)=>$t->date('reported_on'),'sold_pcs'=>fn(Blueprint $t)=>$t->unsignedInteger('sold_pcs'),'unit_sell_price'=>fn(Blueprint $t)=>$t->decimal('unit_sell_price',14,2),'turnover'=>fn(Blueprint $t)=>$t->decimal('turnover',14,2),'revenue_model'=>fn(Blueprint $t)=>$t->string('revenue_model',32),'rate_val'=>fn(Blueprint $t)=>$t->decimal('rate_val',12,2),'hybrid_base'=>fn(Blueprint $t)=>$t->decimal('hybrid_base',12,2)->default(0),'company_share'=>fn(Blueprint $t)=>$t->decimal('company_share',14,2),'partner_share'=>fn(Blueprint $t)=>$t->decimal('partner_share',14,2),'idempotency_key'=>fn(Blueprint $t)=>$t->string('idempotency_key',64),'payload_hash'=>fn(Blueprint $t)=>$t->string('payload_hash',64),'notes'=>fn(Blueprint $t)=>$t->text('notes')->nullable(),'reported_by'=>fn(Blueprint $t)=>$t->unsignedBigInteger('reported_by'),'created_at'=>fn(Blueprint $t)=>$t->timestamp('created_at')->nullable(),'updated_at'=>fn(Blueprint $t)=>$t->timestamp('updated_at')->nullable()]);
        $ensureIndex('franchise_sales',['idempotency_key'],'fs_idempotency_uq',true); $ensureIndex('franchise_sales',['franchise_id','reported_on'],'fs_franchise_date_idx'); $ensureForeign('franchise_sales','franchise_id','franchises','fs_franchise_fk'); $ensureForeign('franchise_sales','reported_by','users','fs_reported_by_fk');

        if (! Schema::hasTable('franchise_stock_events')) Schema::create('franchise_stock_events', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('franchise_id'); $t->unsignedBigInteger('franchise_stock_layer_id'); $t->string('event_type',16); $t->unsignedInteger('qty_pcs'); $t->decimal('unit_cost',14,4); $t->decimal('total_cost',14,2); $t->string('idempotency_key',64); $t->text('reason'); $t->unsignedBigInteger('processed_by'); $t->timestamps();
            $t->unique('idempotency_key','fse_idempotency_uq'); $t->index(['franchise_id','event_type'],'fse_franchise_event_idx'); $t->foreign('franchise_id','fse_franchise_fk')->references('id')->on('franchises')->restrictOnDelete(); $t->foreign('franchise_stock_layer_id','fse_layer_fk')->references('id')->on('franchise_stock_layers')->restrictOnDelete(); $t->foreign('processed_by','fse_processed_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
        $ensureColumns('franchise_stock_events', ['franchise_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_id'),'franchise_stock_layer_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_stock_layer_id'),'event_type'=>fn(Blueprint $t)=>$t->string('event_type',16),'qty_pcs'=>fn(Blueprint $t)=>$t->unsignedInteger('qty_pcs'),'unit_cost'=>fn(Blueprint $t)=>$t->decimal('unit_cost',14,4),'total_cost'=>fn(Blueprint $t)=>$t->decimal('total_cost',14,2),'idempotency_key'=>fn(Blueprint $t)=>$t->string('idempotency_key',64),'reason'=>fn(Blueprint $t)=>$t->text('reason'),'processed_by'=>fn(Blueprint $t)=>$t->unsignedBigInteger('processed_by'),'created_at'=>fn(Blueprint $t)=>$t->timestamp('created_at')->nullable(),'updated_at'=>fn(Blueprint $t)=>$t->timestamp('updated_at')->nullable()]);
        $ensureIndex('franchise_stock_events',['idempotency_key'],'fse_idempotency_uq',true); $ensureIndex('franchise_stock_events',['franchise_id','event_type'],'fse_franchise_event_idx'); $ensureForeign('franchise_stock_events','franchise_id','franchises','fse_franchise_fk'); $ensureForeign('franchise_stock_events','franchise_stock_layer_id','franchise_stock_layers','fse_layer_fk'); $ensureForeign('franchise_stock_events','processed_by','users','fse_processed_by_fk');

        if (! Schema::hasTable('franchise_sale_layers')) Schema::create('franchise_sale_layers', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('franchise_sale_id'); $t->unsignedBigInteger('franchise_stock_layer_id'); $t->string('batch_number',64); $t->date('expiry_date')->nullable(); $t->decimal('unit_cost',14,4); $t->unsignedInteger('qty_pcs'); $t->decimal('total_cost',14,2); $t->timestamps();
            $t->index(['franchise_sale_id','franchise_stock_layer_id'],'fsl_sale_stock_idx'); $t->foreign('franchise_sale_id','fsl_sale_fk')->references('id')->on('franchise_sales')->restrictOnDelete(); $t->foreign('franchise_stock_layer_id','fsl_sale_layer_fk')->references('id')->on('franchise_stock_layers')->restrictOnDelete();
        });
        $ensureColumns('franchise_sale_layers', ['franchise_sale_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_sale_id'),'franchise_stock_layer_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_stock_layer_id'),'batch_number'=>fn(Blueprint $t)=>$t->string('batch_number',64),'expiry_date'=>fn(Blueprint $t)=>$t->date('expiry_date')->nullable(),'unit_cost'=>fn(Blueprint $t)=>$t->decimal('unit_cost',14,4),'qty_pcs'=>fn(Blueprint $t)=>$t->unsignedInteger('qty_pcs'),'total_cost'=>fn(Blueprint $t)=>$t->decimal('total_cost',14,2),'created_at'=>fn(Blueprint $t)=>$t->timestamp('created_at')->nullable(),'updated_at'=>fn(Blueprint $t)=>$t->timestamp('updated_at')->nullable()]);
        $ensureIndex('franchise_sale_layers',['franchise_sale_id','franchise_stock_layer_id'],'fsl_sale_stock_idx'); $ensureForeign('franchise_sale_layers','franchise_sale_id','franchise_sales','fsl_sale_fk'); $ensureForeign('franchise_sale_layers','franchise_stock_layer_id','franchise_stock_layers','fsl_sale_layer_fk');

        if (! Schema::hasTable('franchise_settlements')) Schema::create('franchise_settlements', function (Blueprint $t): void {
            $t->id(); $t->unsignedBigInteger('franchise_id'); $t->decimal('amount',14,2); $t->string('payment_method',16); $t->string('payment_reference',120)->nullable(); $t->date('settled_on'); $t->string('idempotency_key',64); $t->text('notes')->nullable(); $t->unsignedBigInteger('processed_by'); $t->timestamps();
            $t->unique('idempotency_key','fst_idempotency_uq'); $t->index(['franchise_id','settled_on'],'fst_franchise_date_idx'); $t->foreign('franchise_id','fst_franchise_fk')->references('id')->on('franchises')->restrictOnDelete(); $t->foreign('processed_by','fst_processed_by_fk')->references('id')->on('users')->restrictOnDelete();
        });
        $ensureColumns('franchise_settlements', ['franchise_id'=>fn(Blueprint $t)=>$t->unsignedBigInteger('franchise_id'),'amount'=>fn(Blueprint $t)=>$t->decimal('amount',14,2),'payment_method'=>fn(Blueprint $t)=>$t->string('payment_method',16),'payment_reference'=>fn(Blueprint $t)=>$t->string('payment_reference',120)->nullable(),'settled_on'=>fn(Blueprint $t)=>$t->date('settled_on'),'idempotency_key'=>fn(Blueprint $t)=>$t->string('idempotency_key',64),'notes'=>fn(Blueprint $t)=>$t->text('notes')->nullable(),'processed_by'=>fn(Blueprint $t)=>$t->unsignedBigInteger('processed_by'),'created_at'=>fn(Blueprint $t)=>$t->timestamp('created_at')->nullable(),'updated_at'=>fn(Blueprint $t)=>$t->timestamp('updated_at')->nullable()]);
        $ensureIndex('franchise_settlements',['idempotency_key'],'fst_idempotency_uq',true); $ensureIndex('franchise_settlements',['franchise_id','settled_on'],'fst_franchise_date_idx'); $ensureForeign('franchise_settlements','franchise_id','franchises','fst_franchise_fk'); $ensureForeign('franchise_settlements','processed_by','users','fst_processed_by_fk');
    }

    public function down(): void
    {
        Schema::dropIfExists('franchise_settlements'); Schema::dropIfExists('franchise_sale_layers'); Schema::dropIfExists('franchise_stock_events'); Schema::dropIfExists('franchise_sales'); Schema::dropIfExists('franchise_stock_layers');
        if (Schema::hasTable('franchises')) Schema::table('franchises', function (Blueprint $table): void { foreach (['contact_email','contact_phone','address','agreement_number','agreement_start','payment_terms'] as $column) if (Schema::hasColumn('franchises',$column)) $table->dropColumn($column); });
    }
};
