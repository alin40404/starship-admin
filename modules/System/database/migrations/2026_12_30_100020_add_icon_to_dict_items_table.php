<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('dict_items') && ! Schema::hasColumn('dict_items', 'icon')) {
            Schema::table('dict_items', function (Blueprint $table): void {
                $table->string('icon', 100)->nullable()->after('value')->comment('图标（如 lucide:image）');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('dict_items') && Schema::hasColumn('dict_items', 'icon')) {
            Schema::table('dict_items', function (Blueprint $table): void {
                $table->dropColumn('icon');
            });
        }
    }
};
