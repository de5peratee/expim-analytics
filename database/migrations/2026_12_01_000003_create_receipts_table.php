<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Поступление одновременно является партией для FIFO. Цена за единицу хранится в копейках.
        Schema::create('receipts', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->foreignId('product_id')->constrained();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_cost');

            $table->index(['product_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receipts');
    }
};
