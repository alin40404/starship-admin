<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('admin_menu', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('admin_id')->comment('管理员ID');
            $table->unsignedBigInteger('menu_id')->comment('菜单ID');
            $table->string('mode', 16)->default('grant')->comment('模式：grant=个人追加 deny=个人收回');
            $table->unsignedBigInteger('operator_id')->default(0)->comment('最后操作人ID');
            $table->timestamps();

            $table->unique(['admin_id', 'menu_id', 'mode'], 'uk_admin_menu_mode');
            $table->index('admin_id', 'idx_admin_menu_admin_id');
            $table->index('menu_id', 'idx_admin_menu_menu_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('admin_menu');
    }
};
