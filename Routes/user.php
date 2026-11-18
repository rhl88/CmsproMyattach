<?php

use App\Apps\CmsproMyattach\Controllers\User\AttachmentController;
use Illuminate\Support\Facades\Route;

// 用户端视图：我的附件页面
Route::get('/', [AttachmentController::class, 'index'])
    ->name('user.cmspro.myattach.index');
