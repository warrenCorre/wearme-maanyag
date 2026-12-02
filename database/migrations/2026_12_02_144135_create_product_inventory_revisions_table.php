<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('product_inventory_revisions', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('product_id')->nullable();
            $table->string('product_code', 50)->nullable();
            $table->string('product_name', 150)->nullable();
            $table->integer('quantity')->nullable();
            $table->decimal('price', 10, 2)->nullable();
            $table->integer('low_stock_threshold')->nullable();
            $table->date('collection_date')->nullable();
            $table->boolean('available')->default(false);
            $table->dateTime('recorded_at', 6);
            $table->index(['product_id', 'recorded_at', 'id']);
        });

        $baseline = now('UTC')->format('Y-m-d H:i:s.u');
        DB::table('product_inventory_revisions')->insert(['product_id' => null, 'recorded_at' => $baseline]);
        DB::table('tbl_products')->orderBy('id')->chunkById(200, function ($products) use ($baseline): void {
            DB::table('product_inventory_revisions')->insert($products->map(fn ($product): array => [
                'product_id' => $product->id,
                'product_code' => $product->product_code,
                'product_name' => $product->product_name,
                'quantity' => $product->quantity,
                'price' => $product->price,
                'low_stock_threshold' => $product->low_stock_threshold,
                'collection_date' => $product->collection_date,
                'available' => $product->status === 'active' && $product->deleted_at === null,
                'recorded_at' => $baseline,
            ])->all());
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (DB::table('product_inventory_revisions')->where('recorded_at', '>', DB::table('product_inventory_revisions')->whereNull('product_id')->value('recorded_at'))->exists()) {
            throw new RuntimeException('Cannot remove product inventory history after new revisions have been recorded.');
        }

        Schema::dropIfExists('product_inventory_revisions');
    }
};
