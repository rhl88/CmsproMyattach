<?php

namespace App\Apps\CmsproMyattach\Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * 我的附件应用 · 测试基类
 *
 * 说明：
 * 1. 应用建表迁移含 MySQL 专用 ALTER TABLE COMMENT 语句，SQLite 测试环境无法执行，
 *    因此参照迁移定义手工建表（SQLite 兼容写法）
 * 2. 应用 ServiceProvider 仅对已安装应用注册，测试环境需手动注册以加载路由与视图命名空间
 */
abstract class MyattachTestCase extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->createQuotaTable();
        $this->createUserQuotaTable();
        $this->registerMyattachProvider();
    }

    /**
     * 创建应用配额表（与迁移定义一致，SQLite 兼容写法）
     */
    protected function createQuotaTable(): void
    {
        if (! Schema::hasTable('app_cmspro_myattach_quotas')) {
            Schema::create('app_cmspro_myattach_quotas', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('group_id')->default(0);
                $table->unsignedInteger('quota_mb')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->unique('group_id', 'uk_group_id');
            });
        }
    }

    /**
     * 创建用户专属配额表（与迁移定义一致，SQLite 兼容写法）
     */
    protected function createUserQuotaTable(): void
    {
        if (! Schema::hasTable('app_cmspro_myattach_user_quotas')) {
            Schema::create('app_cmspro_myattach_user_quotas', function ($table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('user_id')->default(0);
                $table->unsignedInteger('quota_mb')->default(0);
                $table->unsignedTinyInteger('status')->default(1);
                $table->timestamp('create_time')->nullable();
                $table->timestamp('update_time')->nullable();
                $table->unique('user_id', 'uk_user_id');
            });
        }
    }

    /**
     * 手动注册应用 ServiceProvider（加载路由 / 视图命名空间）
     */
    protected function registerMyattachProvider(): void
    {
        $provider = $this->app->register(\App\Apps\CmsproMyattach\ServiceProvider::class);
        if ($provider && method_exists($provider, 'boot')) {
            $this->app->call([$provider, 'boot']);
        }

        // 手动注册的 Provider 晚于 RouteServiceProvider 的 booted 刷新回调，需重建路由名称索引
        $this->app->make('router')->getRoutes()->refreshNameLookups();
    }

    /**
     * 构造前台用户
     */
    protected function createUser(array $attributes = []): User
    {
        return User::create(array_merge([
            'username' => 'user_'.uniqid(),
            'password' => bcrypt('123456'),
            'nickname' => '测试用户',
            'group_id' => 0,
            'status' => 1,
        ], $attributes));
    }
}
