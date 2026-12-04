<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('category_product', function (Blueprint $table) {
            $table->foreignId('category_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->primary(['category_id', 'product_id']);
        });

        // Backfill existing products with their assigned category and direct parent (if any).
        $products = DB::table('products')
            ->join('categories', 'products.category_id', '=', 'categories.id')
            ->select('products.id as product_id', 'categories.id as category_id', 'categories.parent_id')
            ->get();

        $rows = [];
        foreach ($products as $row) {
            $rows["{$row->category_id}:{$row->product_id}"] = [
                'category_id' => $row->category_id,
                'product_id' => $row->product_id,
            ];
            if ($row->parent_id) {
                $rows["{$row->parent_id}:{$row->product_id}"] = [
                    'category_id' => $row->parent_id,
                    'product_id' => $row->product_id,
                ];
            }
        }

        if (! empty($rows)) {
            DB::table('category_product')->insert(array_values($rows));
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('category_product');
    }
};
