<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(File::get(database_path('sql/sale_financials_view.sql')));
    }

    public function down(): void
    {
        DB::unprepared('DROP VIEW IF EXISTS sale_financials');
    }
};
