<?php

use App\Apps\CmsproMyattach\Controllers\Admin\SettingController;
use App\Apps\CmsproMyattach\Controllers\Admin\UserAttachmentController;
use Illuminate\Support\Facades\Route;

// 后台视图：附件配额设置页
Route::get('/settings', [SettingController::class, 'index'])
    ->name('admin.cmspro.myattach.settings');

// 后台视图：用户附件（用户维度用量总览）
Route::get('/users', [UserAttachmentController::class, 'index'])
    ->name('admin.cmspro.myattach.users');

// 后台视图：指定用户的附件明细
Route::get('/users/{userId}/attachments', [UserAttachmentController::class, 'attachments'])
    ->whereNumber('userId')
    ->name('admin.cmspro.myattach.users.attachments');