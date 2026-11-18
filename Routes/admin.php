<?php

use App\Apps\CmsproMyattach\Controllers\Admin\SettingController;
use Illuminate\Support\Facades\Route;

// 后台视图：附件空间配额设置页
Route::get('/settings', [SettingController::class, 'index'])
    ->name('admin.cmspro.myattach.settings');
