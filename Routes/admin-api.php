<?php

use App\Apps\CmsproMyattach\Http\Middleware\CheckManagePermission;
use App\Apps\CmsproMyattach\Http\Middleware\ForceJsonResponse;
use App\Apps\CmsproMyattach\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

// 后台 API：配额读取与保存
// CheckManagePermission —— 后端权限校验兜底（验收条目 F50），复用框架 AdminUser::hasPermission
// ForceJsonResponse —— 校验失败恒返回 422 JSON，杜绝 302 重定向（验收条目 F61 / 常见问题第1章）
Route::middleware([ForceJsonResponse::class, CheckManagePermission::class])
    ->group(function () {
        Route::get('/quotas', [SettingController::class, 'quotas']);
        Route::put('/quotas', [SettingController::class, 'saveQuotas']);
    });
