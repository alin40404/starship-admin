<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('languages')) {
            return;
        }

        Schema::create('languages', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 16)->unique()->comment('BCP-47 语言代码，如 zh-CN / en-US / ar-AE');
            $table->string('laravel_locale', 16)->index()->comment('Laravel/主题语言包目录名，如 zh_CN / en / ar');
            $table->string('name', 64)->comment('后台管理名称');
            $table->string('native_name', 64)->comment('本地显示名称');
            $table->string('direction', 8)->default('ltr')->comment('文本方向：ltr / rtl');
            $table->string('fallback_code', 16)->nullable()->comment('缺译优先回退语言码');
            $table->unsignedTinyInteger('is_default')->default(0)->index()->comment('默认语言：1 是 / 0 否');
            $table->unsignedTinyInteger('is_required')->default(0)->comment('业务表单是否必填：1 是 / 0 否');
            $table->unsignedTinyInteger('enabled')->default(1)->index()->comment('全局启用（后台录入）：1 启用 / 0 停用');
            $table->unsignedTinyInteger('portal_enabled')->default(0)->index()->comment('前台可见（灰度发布）：1 可见 / 0 隐藏');
            $table->unsignedInteger('sort')->default(0)->index()->comment('排序权重，越小越靠前');
            $table->string('created_by', 96)->default('system')->comment('创建者');
            $table->unsignedInteger('lock_version')->default(0)->comment('乐观锁版本号');
            $table->timestamps(3);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('languages');
    }
};
