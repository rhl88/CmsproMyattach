<?php

use App\Apps\CmsproMyattach\Controllers\Admin\SettingController;
use App\Apps\CmsproMyattach\Controllers\Admin\UserAttachmentController;
use App\Apps\CmsproMyattach\Http\Middleware\CheckManagePermission;
use App\Apps\CmsproMyattach\Http\Middleware\ForceJsonResponse;
use Illuminate\Support\Facades\Route;

// 后台 API：附件配额（默认配额 + 用户组覆盖）
// CheckManagePermission —— 后端权限校验兜底（验收条目 F50），复用框架 AdminUser::hasPermission
// ForceJsonResponse —— 校验失败恒返回 422 JSON，杜绝 302 重定向（验收条目 F61 / 常见问题第1章）
Route::middleware([ForceJsonResponse::class, CheckManagePermission::class.':cmspro.myattach.manage'])
    ->group(function () {
        Route::get('/quotas', [SettingController::class, 'quotas']);
        Route::put('/quotas', [SettingController::class, 'saveQuotas']);
    });

// 后台 API：用户附件（全系统前台用户附件治理）
// 独立权限码 cmspro.myattach.user_manage，可按角色单独授权
Route::middleware([ForceJsonResponse::class, CheckManagePermission::class.':cmspro.myattach.user_manage'])
    ->group(function () {
        Route::get('/users', [UserAttachmentController::class, 'users']);
        Route::get('/summary', [UserAttachmentController::class, 'summary']);
        Route::get('/users/{userId}/attachments', [UserAttachmentController::class, 'listByUser'])
            ->whereNumber('userId');
        Route::get('/users/{userId}/usage', [UserAttachmentController::class, 'userUsage'])
            ->whereNumber('userId');
        Route::put('/users/{userId}/quota', [UserAttachmentController::class, 'saveUserQuota'])
            ->whereNumber('userId');
        Route::delete('/users/{userId}/attachments/destroy', [UserAttachmentController::class, 'destroy'])
            ->whereNumber('userId');
    });