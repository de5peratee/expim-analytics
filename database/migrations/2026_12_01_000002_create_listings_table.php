<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Один товар может продаваться на нескольких площадках, и на каждой у него свой SKU.
        Schema::create('listings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->string('marketplace', 16);
            $table->string('external_sku', 64);

            $table->unique(['marketplace', 'external_sku']);
            $table->unique(['product_id', 'marketplace']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('listings');
    }
};
