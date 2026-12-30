<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('categories')) {
            Schema::table('categories', function (Blueprint $table): void {
                $table->string('name', 100)->change();
                if (! Schema::hasColumn('categories', 'i18n')) {
                    $table->json('i18n')->nullable()->after('description')->comment('多语言内容JSON: {name,keywords,description}');
                }
            });
        }

        if (Schema::hasTable('dict_types') && ! Schema::hasColumn('dict_types', 'i18n')) {
            Schema::table('dict_types', function (Blueprint $table): void {
                $table->json('i18n')->nullable()->after('name')->comment('字典名称多语言JSON');
            });
        }

        if (Schema::hasTable('dict_items') && ! Schema::hasColumn('dict_items', 'i18n')) {
            Schema::table('dict_items', function (Blueprint $table): void {
                $table->json('i18n')->nullable()->after('label')->comment('显示文本多语言JSON');
            });
        }

        // 将站点品牌配置项标记为 i18n 类型，不覆盖已有 value（运行时自动兼容旧纯字符串）
        if (Schema::hasTable('configs')) {
            DB::table('configs')
                ->whereIn('key', ['site.name', 'site.subtitle'])
                ->update(['type' => 'i18n']);
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('configs')) {
            DB::table('configs')
                ->whereIn('key', ['site.name', 'site.subtitle'])
                ->update(['type' => 'string']);
        }

        if (Schema::hasTable('dict_items') && Schema::hasColumn('dict_items', 'i18n')) {
            Schema::table('dict_items', function (Blueprint $table): void {
                $table->dropColumn('i18n');
            });
        }

        if (Schema::hasTable('dict_types') && Schema::hasColumn('dict_types', 'i18n')) {
            Schema::table('dict_types', function (Blueprint $table): void {
                $table->dropColumn('i18n');
            });
        }

        if (Schema::hasTable('categories')) {
            Schema::table('categories', function (Blueprint $table): void {
                if (Schema::hasColumn('categories', 'i18n')) {
                    $table->dropColumn('i18n');
                }
            });
        }
    }
};
