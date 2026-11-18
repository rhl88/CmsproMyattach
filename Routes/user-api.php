<?php

use App\Apps\CmsproMyattach\Http\Middleware\ForceJsonResponse;
use App\Apps\CmsproMyattach\Controllers\User\AttachmentController;
use Illuminate\Support\Facades\Route;

// 用户端 API：附件列表 / 空间使用概览 / 删除
// ForceJsonResponse —— 校验失败恒返回 422 JSON，杜绝 302 重定向（验收条目 F61 / 常见问题第1章）
Route::middleware([ForceJsonResponse::class])->group(function () {
    Route::get('/attachments', [AttachmentController::class, 'list']);
    Route::get('/usage', [AttachmentController::class, 'usage']);
    Route::delete('/attachments/destroy', [AttachmentController::class, 'destroy']);
});
