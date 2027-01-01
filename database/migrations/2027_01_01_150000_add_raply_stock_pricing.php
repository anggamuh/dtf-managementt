<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('closing_materials', 'so_layers')) {
            Schema::table('closing_materials', fn (Blueprint $table) => $table->json('so_layers')->nullable());
        }
        Schema::table('closing_materials', fn (Blueprint $table) => $table->decimal('raply_opening_price', 18, 2)->nullable());
    }

    public function down(): void
    {
        // so_layers may predate this migration. Preserve physical inventory.
        Schema::table('closing_materials', fn (Blueprint $table) => $table->dropColumn('raply_opening_price'));
    }
};
