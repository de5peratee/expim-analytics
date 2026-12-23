<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales', function (Blueprint $table): void {
            $table->id();
            $table->date('day');
            $table->foreignId('product_id')->constrained();
            $table->string('marketplace', 16);
            $table->unsignedInteger('qty');
            $table->unsignedBigInteger('unit_price');

            $table->index(['product_id', 'day']);
            $table->index('day');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales');
    }
};
