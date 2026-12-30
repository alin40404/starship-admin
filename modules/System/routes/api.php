<?php

use Illuminate\Support\Facades\Route;
use Modules\System\App\Http\Controllers\Admin\LanguageController;

/*
|--------------------------------------------------------------------------
| System 模块 — 独立 API（非 admin-api 前缀的对外公开接口）
|--------------------------------------------------------------------------
*/

Route::middleware('api')->prefix('api/system')->group(function () {
    // 前台门户 / Nuxt / H5 / 小程序公开拉取前台可见语言列表
    Route::get('languages', [LanguageController::class, 'portal']);
});
