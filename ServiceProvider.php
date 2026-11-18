<?php

namespace App\Apps\CmsproMyattach;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider as BaseServiceProvider;

class ServiceProvider extends BaseServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        $this->registerRoutes();
        $this->loadViews();
    }

    protected function registerRoutes(): void
    {
        // 后台视图路由：附件空间配额设置页
        Route::prefix('admin/cmspro/myattach')
            ->namespace('App\Apps\CmsproMyattach\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproMyattach/Routes/admin.php'));

        // 后台 API 路由：配额读取与保存
        Route::prefix('api/admin/cmspro/myattach')
            ->namespace('App\Apps\CmsproMyattach\Controllers\Admin')
            ->middleware(['web', 'auth:admin'])
            ->group(base_path('app/Apps/CmsproMyattach/Routes/admin-api.php'));

        // 用户端视图路由：我的附件页面
        Route::prefix('user/cmspro/myattach')
            ->namespace('App\Apps\CmsproMyattach\Controllers\User')
            ->middleware(['web', 'auth:web'])
            ->group(base_path('app/Apps/CmsproMyattach/Routes/user.php'));

        // 用户端 API 路由：附件列表/使用概览/删除
        Route::prefix('api/user/cmspro/myattach')
            ->namespace('App\Apps\CmsproMyattach\Controllers\User')
            ->middleware(['web', 'auth:web'])
            ->group(base_path('app/Apps/CmsproMyattach/Routes/user-api.php'));
    }

    protected function loadViews(): void
    {
        $this->loadViewsFrom(
            base_path('app/Apps/CmsproMyattach/Views'),
            'cmspro.myattach'
        );
    }
}
