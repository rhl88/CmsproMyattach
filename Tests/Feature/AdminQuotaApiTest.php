<?php

namespace App\Apps\CmsproMyattach\Tests\Feature;

use App\Apps\CmsproMyattach\Tests\MyattachTestCase;
use App\Enums\Status;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\UserGroup;

/**
 * 后台「附件空间配额」接口功能测试
 *
 * 覆盖：设置页可访问、配额读取、默认配额与组覆盖保存、空值移除覆盖、验证拦截。
 */
class AdminQuotaApiTest extends MyattachTestCase
{
    protected function actingAdmin(): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'admin_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '测试管理员',
            'status' => 1,
        ]);

        $role = AdminRole::firstOrCreate(
            ['code' => 'super_admin'],
            [
                'name' => '超级管理员',
                'description' => '系统内置超级管理员',
                'parent_id' => 0,
                'sort' => 0,
                'status' => Status::ENABLED,
            ]
        );
        $admin->roles()->attach($role->id);

        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function actingAdminNoPermission(): AdminUser
    {
        $admin = AdminUser::create([
            'username' => 'admin_np_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '无权限管理员',
            'status' => 1,
        ]);

        // 不绑定任何角色：can('cmspro.myattach.manage') 应返回 false
        $this->actingAs($admin, 'admin');

        return $admin;
    }

    protected function makeGroup(array $attributes = []): UserGroup
    {
        return UserGroup::create(array_merge([
            'name' => '普通组_'.uniqid(),
            'code' => 'grp_'.uniqid(),
            'description' => '测试用户组',
            'sort' => 0,
            'status' => 1,
        ], $attributes));
    }

    /**
     * 未登录访问后台配额接口应被拦截（401）
     */
    public function test_未登录访问后台接口返回401(): void
    {
        $this->getJson('/api/admin/cmspro/myattach/quotas')->assertStatus(401);
    }

    /**
     * 已登录管理员可访问配额设置页
     */
    public function test_后台设置页可访问(): void
    {
        $this->actingAdmin();
        $this->makeGroup();

        $response = $this->get('/admin/cmspro/myattach/settings');
        $response->assertStatus(200);
        $response->assertSee('附件空间配额', false);
    }

    /**
     * 配额读取接口返回默认配额与用户组列表（含覆盖值或 null）
     */
    public function test_配额读取接口(): void
    {
        $this->actingAdmin();
        $group = $this->makeGroup();

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveDefaultQuotaMb(100);
        $service->saveGroupQuotaMb($group->id, 300);

        $data = $this->getJson('/api/admin/cmspro/myattach/quotas')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data');

        $this->assertSame(100, $data['default_quota_mb']);

        $matched = collect($data['groups'])->firstWhere('id', $group->id);
        $this->assertNotNull($matched);
        $this->assertSame(300, $matched['quota_mb']);
    }

    /**
     * 保存默认配额与用户组覆盖后回读正确
     */
    public function test_保存默认配额与组覆盖(): void
    {
        $this->actingAdmin();
        $group = $this->makeGroup();

        $this->putJson('/api/admin/cmspro/myattach/quotas', [
            'default_quota_mb' => 150,
            'quotas' => [
                ['group_id' => $group->id, 'quota_mb' => 512],
            ],
        ])->assertOk()->assertJsonPath('code', 0);

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $this->assertSame(150, $service->getDefaultQuotaMb());
        $this->assertSame(512, $service->getGroupQuotaMb($group->id));
    }

    /**
     * 组配额提交 null 时移除覆盖（该组回到默认配额）
     */
    public function test_组配额置空移除覆盖(): void
    {
        $this->actingAdmin();
        $group = $this->makeGroup();

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveDefaultQuotaMb(120);
        $service->saveGroupQuotaMb($group->id, 300);

        $this->putJson('/api/admin/cmspro/myattach/quotas', [
            'default_quota_mb' => 120,
            'quotas' => [
                ['group_id' => $group->id, 'quota_mb' => null],
            ],
        ])->assertOk()->assertJsonPath('code', 0);

        $this->assertNull($service->getGroupQuotaMb($group->id));
    }

    /**
     * 默认配额为负数或缺失时返回验证错误且不落库
     */
    public function test_默认配额验证拦截(): void
    {
        $this->actingAdmin();

        // 缺失 default_quota_mb
        $this->putJson('/api/admin/cmspro/myattach/quotas', [])
            ->assertStatus(422);

        // 负数
        $this->putJson('/api/admin/cmspro/myattach/quotas', ['default_quota_mb' => -5])
            ->assertStatus(422);

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $this->assertNull($service->getDefaultQuotaMb());
    }

    /**
     * 无角色权限的管理员访问配额接口应被后端权限校验拦截（403）
     * （验收条目 F50：后端权限校验兜底，前端按钮隐藏仅为 UX 优化）
     */
    public function test_无权限管理员访问配额接口返回403(): void
    {
        $this->actingAdminNoPermission();

        $this->getJson('/api/admin/cmspro/myattach/quotas')->assertStatus(403);
        $this->putJson('/api/admin/cmspro/myattach/quotas', [
            'default_quota_mb' => 100,
        ])->assertStatus(403);
    }

    /**
     * 普通 put()（form 形态、无 JSON Accept 头）校验失败应返回 422 JSON 而非 302 重定向
     * （验收条目 F62 / 常见问题第1章：验证 ForceJsonResponse 中间件生效，暴露 302 盲区）
     */
    public function test_普通form请求校验失败返回422json(): void
    {
        $this->actingAdmin();

        $response = $this->put('/api/admin/cmspro/myattach/quotas', []);

        $response->assertStatus(422);
        $this->assertNotNull(json_decode($response->getContent()), '响应体应为可解析 JSON');
        $this->assertSame(0, preg_match('/^30[12]$/', (string) $response->getStatusCode()));
    }

    /**
     * 无权限管理员以普通 form 形态请求也应被 403 拦截（非 3xx 重定向）
     */
    public function test_无权限普通form请求返回403(): void
    {
        $this->actingAdminNoPermission();

        $response = $this->put('/api/admin/cmspro/myattach/quotas', ['default_quota_mb' => 100]);

        $response->assertStatus(403);
        $this->assertNotNull(json_decode($response->getContent()));
    }
}
