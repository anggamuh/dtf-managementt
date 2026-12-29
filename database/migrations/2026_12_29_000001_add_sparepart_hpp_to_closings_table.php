<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('closings', function (Blueprint $table) {
            $table->decimal('sparepart_hpp', 15, 2)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('closings', function (Blueprint $table) {
            $table->dropColumn('sparepart_hpp');
        });
    }
};
