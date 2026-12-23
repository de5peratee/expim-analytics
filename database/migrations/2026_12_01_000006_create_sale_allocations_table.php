<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // FIFO-расшифровка: сколько единиц какой партии (поступления) списано в продажу.
        // Таблица производная: пересчитывается из receipts и sales при каждой записи.
        Schema::create('sale_allocations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('receipt_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_cost');

            $table->unique(['sale_id', 'receipt_id']);
            $table->index('receipt_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sale_allocations');
    }
};
