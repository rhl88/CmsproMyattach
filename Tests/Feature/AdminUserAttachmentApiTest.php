<?php

namespace App\Apps\CmsproMyattach\Tests\Feature;

use App\Apps\CmsproMyattach\Tests\MyattachTestCase;
use App\Enums\Status;
use App\Models\AdminRole;
use App\Models\AdminUser;
use App\Models\Attachment;
use App\Models\UserGroup;
use Illuminate\Support\Facades\Storage;

/**
 * 后台「用户附件」接口功能测试
 *
 * 覆盖：用户维度用量列表（聚合/筛选/排序/配额来源）、系统汇总、
 * 单用户附件明细、单用户专属配额设置（含回落）、附件删除与权限校验。
 */
class AdminUserAttachmentApiTest extends MyattachTestCase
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

    protected function makeAttachment(int $userId, array $overrides = []): Attachment
    {
        return Attachment::create(array_merge([
            'user_id' => $userId,
            'uploader_type' => 'user',
            'name' => 'demo.png',
            'path' => '2026/11/23/'.uniqid().'.png',
            'url' => '/uploads/2026/11/23/demo.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 1024 * 1024,
            'hash' => 'hash_'.uniqid(),
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ], $overrides));
    }

    /**
     * 未登录访问用户附件接口应被拦截（401）
     */
    public function test_未登录访问用户附件接口返回401(): void
    {
        $this->getJson('/api/admin/cmspro/myattach/users')->assertStatus(401);
        $this->getJson('/api/admin/cmspro/myattach/summary')->assertStatus(401);
    }

    /**
     * 已登录管理员可访问「用户附件」页面与用户明细页
     */
    public function test_用户附件页面可访问(): void
    {
        $this->actingAdmin();
        $user = $this->createUser();

        $this->get('/admin/cmspro/myattach/users')
            ->assertStatus(200)
            ->assertSee('用户附件', false);

        $this->get('/admin/cmspro/myattach/users/'.$user->id.'/attachments')
            ->assertStatus(200)
            ->assertSee('用户附件明细', false);
    }

    /**
     * 用户明细页访问不存在的用户返回 404
     */
    public function test_用户明细页用户不存在返回404(): void
    {
        $this->actingAdmin();

        $this->get('/admin/cmspro/myattach/users/999999/attachments')->assertStatus(404);
    }

    /**
     * 用户维度列表返回各用户已用空间、附件数与配额解析结果
     * 配额来源按 用户专属 > 用户组 > 默认 解析
     */
    public function test_用户用量列表返回配额与用量(): void
    {
        $this->actingAdmin();

        $group = $this->makeGroup();
        $specialUser = $this->createUser(['group_id' => $group->id]);
        $groupUser = $this->createUser(['group_id' => $group->id]);
        $plainUser = $this->createUser(['group_id' => 0]);

        $this->makeAttachment($specialUser->id, ['size' => 3 * 1024 * 1024]);

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveDefaultQuotaMb(100);
        $service->saveGroupQuotaMb($group->id, 500);
        $service->saveUserQuotaMb($specialUser->id, 2048);

        $items = $this->getJson('/api/admin/cmspro/myattach/users?per_page=100')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data.items');

        $byId = collect($items)->keyBy('id');

        // 用户专属配额优先
        $this->assertSame(2048, $byId[$specialUser->id]['quota_mb']);
        $this->assertSame('user', $byId[$specialUser->id]['quota_source']);
        $this->assertSame(1, $byId[$specialUser->id]['attachment_count']);
        $this->assertSame(3.0, (float) $byId[$specialUser->id]['used_mb']);

        // 用户组配额次之
        $this->assertSame(500, $byId[$groupUser->id]['quota_mb']);
        $this->assertSame('group', $byId[$groupUser->id]['quota_source']);

        // 默认配额兜底
        $this->assertSame(100, $byId[$plainUser->id]['quota_mb']);
        $this->assertSame('default', $byId[$plainUser->id]['quota_source']);
    }

    /**
     * 用户维度列表支持关键词、用户组、仅有附件筛选与按占用空间排序
     */
    public function test_用户用量列表支持筛选与排序(): void
    {
        $this->actingAdmin();

        $group = $this->makeGroup();
        $target = $this->createUser(['username' => 'target_'.uniqid(), 'group_id' => $group->id]);
        $emptyUser = $this->createUser(['group_id' => $group->id]);

        $this->makeAttachment($target->id, ['size' => 5 * 1024 * 1024]);

        // 关键词筛选
        $items = $this->getJson('/api/admin/cmspro/myattach/users?keyword='.$target->username)->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame($target->id, $items[0]['id']);

        // 用户组筛选
        $items = $this->getJson('/api/admin/cmspro/myattach/users?group_id='.$group->id.'&per_page=100')->json('data.items');
        $ids = collect($items)->pluck('id')->all();
        $this->assertContains($target->id, $ids);
        $this->assertContains($emptyUser->id, $ids);

        // 仅有附件筛选
        $items = $this->getJson('/api/admin/cmspro/myattach/users?has_attachment=1&per_page=100')->json('data.items');
        $ids = collect($items)->pluck('id')->all();
        $this->assertContains($target->id, $ids);
        $this->assertNotContains($emptyUser->id, $ids);

        // 按占用空间排序：有附件的用户排在最前
        $items = $this->getJson('/api/admin/cmspro/myattach/users?sort=used_desc&per_page=100')->json('data.items');
        $this->assertSame($target->id, $items[0]['id']);
    }

    /**
     * 系统汇总接口返回用户总数、有附件用户数、附件数与占用空间
     */
    public function test_系统用量汇总(): void
    {
        $this->actingAdmin();

        $a = $this->createUser();
        $b = $this->createUser();
        $this->makeAttachment($a->id, ['size' => 2 * 1024 * 1024]);
        $this->makeAttachment($a->id, ['size' => 1024 * 1024]);
        $this->makeAttachment($b->id, ['size' => 1024 * 1024]);
        // 后台附件不参与统计
        $this->makeAttachment(1, ['uploader_type' => 'admin', 'size' => 9 * 1024 * 1024]);

        $data = $this->getJson('/api/admin/cmspro/myattach/summary')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data');

        $this->assertSame(2, $data['users_with_attachment']);
        $this->assertSame(3, $data['attachment_count']);
        $this->assertSame(4 * 1024 * 1024, $data['used_bytes']);
    }

    /**
     * 单用户附件列表仅返回该用户的 user 类型附件，并支持类型筛选
     */
    public function test_单用户附件列表按用户隔离(): void
    {
        $this->actingAdmin();

        $user = $this->createUser();
        $other = $this->createUser();
        $mine = $this->makeAttachment($user->id);
        $zip = $this->makeAttachment($user->id, ['name' => '文档.zip', 'category' => 'file']);
        $this->makeAttachment($other->id);
        $this->makeAttachment(1, ['uploader_type' => 'admin']);

        $items = $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments')->json('data.items');
        $ids = collect($items)->pluck('id')->all();

        $this->assertCount(2, $ids);
        $this->assertContains($mine->id, $ids);
        $this->assertContains($zip->id, $ids);

        $items = $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments?category=file')->json('data.items');
        $this->assertCount(1, $items);
        $this->assertSame($zip->id, $items[0]['id']);
    }

    /**
     * 单用户附件列表对不存在的用户返回业务错误
     */
    public function test_单用户附件列表用户不存在(): void
    {
        $this->actingAdmin();

        $this->getJson('/api/admin/cmspro/myattach/users/999999/attachments')
            ->assertOk()
            ->assertJsonPath('code', 40401);
    }

    /**
     * 用户空间概览接口返回有效配额、来源与各级配额明细
     */
    public function test_用户空间概览返回配额来源(): void
    {
        $this->actingAdmin();

        $group = $this->makeGroup();
        $user = $this->createUser(['group_id' => $group->id]);

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveDefaultQuotaMb(100);
        $service->saveGroupQuotaMb($group->id, 800);
        $service->saveUserQuotaMb($user->id, 300);

        $data = $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/usage')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data');

        $this->assertSame(300, $data['quota_mb']);
        $this->assertSame('user', $data['quota_source']);
        $this->assertSame(300, $data['user_quota_mb']);
        $this->assertSame(800, $data['group_quota_mb']);
        $this->assertSame(100, $data['default_quota_mb']);
    }

    /**
     * 设置用户专属配额后可回读；提交 null 移除专属配额后回落到用户组配额
     */
    public function test_设置与移除用户专属配额(): void
    {
        $this->actingAdmin();

        $group = $this->makeGroup();
        $user = $this->createUser(['group_id' => $group->id]);

        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveGroupQuotaMb($group->id, 600);

        $this->putJson('/api/admin/cmspro/myattach/users/'.$user->id.'/quota', ['quota_mb' => 2048])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.quota_mb', 2048)
            ->assertJsonPath('data.quota_source', 'user');

        $this->assertSame(2048, $service->getUserQuotaMbOverride($user->id));

        // 提交 null 移除专属配额 → 回落到用户组配额
        $this->putJson('/api/admin/cmspro/myattach/users/'.$user->id.'/quota', ['quota_mb' => null])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.quota_mb', 600)
            ->assertJsonPath('data.quota_source', 'group')
            ->assertJsonPath('data.override_mb', null);

        $this->assertNull($service->getUserQuotaMbOverride($user->id));
    }

    /**
     * 用户专属配额填 0 表示不限空间
     */
    public function test_用户专属配额为0表示不限(): void
    {
        $this->actingAdmin();
        $user = $this->createUser();

        $this->putJson('/api/admin/cmspro/myattach/users/'.$user->id.'/quota', ['quota_mb' => 0])
            ->assertOk()
            ->assertJsonPath('data.quota_mb', 0)
            ->assertJsonPath('data.quota_source', 'user');

        $usage = $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/usage')->json('data');
        $this->assertTrue($usage['unlimited']);
        $this->assertNull($usage['remaining_bytes']);
    }

    /**
     * 用户专属配额为负数时返回校验错误且不落库
     */
    public function test_用户专属配额验证拦截(): void
    {
        $this->actingAdmin();
        $user = $this->createUser();

        $this->putJson('/api/admin/cmspro/myattach/users/'.$user->id.'/quota', ['quota_mb' => -1])
            ->assertStatus(422);

        $this->assertNull(app(\App\Apps\CmsproMyattach\Services\QuotaService::class)->getUserQuotaMbOverride($user->id));
    }

    /**
     * 系统汇总同时给出「逻辑占用」与「实际磁盘占用」两套口径
     *
     * 两个用户上传同一文件时：逻辑占用算两份（各自消耗配额），
     * 实际磁盘占用只算一份（物理文件共用），差额即共享节省。
     */
    public function test_系统汇总区分逻辑占用与实际磁盘占用(): void
    {
        $this->actingAdmin();

        $a = $this->createUser();
        $b = $this->createUser();

        $path = '2026/11/23/shared_'.uniqid().'.png';
        $shared = [
            'path' => $path,
            'url' => '/uploads/'.$path,
            'size' => 1024 * 1024,
            'hash' => 'summary_hash_'.uniqid(),
        ];

        // A、B 各一条记录，指向同一物理文件
        $this->makeAttachment($a->id, $shared);
        $this->makeAttachment($b->id, $shared);

        $data = $this->getJson('/api/admin/cmspro/myattach/summary')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data');

        $this->assertSame(2, $data['attachment_count']);
        // 逻辑占用：两条记录各算一份
        $this->assertSame(2 * 1024 * 1024, $data['used_bytes']);
        // 实际磁盘占用：同一物理文件只算一份
        $this->assertSame(1024 * 1024, $data['physical_bytes']);
        // 共享节省：差额
        $this->assertSame(1024 * 1024, $data['shared_saved_bytes']);
    }

    /**
     * 存在空路径的历史记录时，实际磁盘占用不得把它们压成一条
     *
     * 空路径无法判定是否同一文件，必须逐条计入，否则统计会严重偏小。
     */
    public function test_汇总时空路径记录各自计入实际占用(): void
    {
        $this->actingAdmin();

        $user = $this->createUser();
        $this->makeAttachment($user->id, ['path' => '', 'url' => '', 'size' => 1024 * 1024]);
        $this->makeAttachment($user->id, ['path' => '', 'url' => '', 'size' => 2 * 1024 * 1024]);

        $data = $this->getJson('/api/admin/cmspro/myattach/summary')->json('data');

        $this->assertSame(3 * 1024 * 1024, $data['used_bytes']);
        $this->assertSame(3 * 1024 * 1024, $data['physical_bytes']);
        $this->assertSame(0, $data['shared_saved_bytes']);
    }

    /**
     * 管理员删除某用户附件时，若文件与其他用户共用，只删记录不删文件
     */
    public function test_管理员删除共用附件时保留物理文件(): void
    {
        Storage::fake('public_uploads');

        $this->actingAdmin();
        $userA = $this->createUser();
        $userB = $this->createUser();

        $path = '2026/11/23/admin_shared_'.uniqid().'.png';
        Storage::disk('public_uploads')->put($path, 'admin-shared-content');

        $shared = [
            'path' => $path,
            'url' => '/uploads/'.$path,
            'size' => 4096,
            'hash' => 'admin_shared_hash_'.uniqid(),
        ];

        $recordA = $this->makeAttachment($userA->id, $shared);
        $recordB = $this->makeAttachment($userB->id, $shared);

        $this->deleteJson('/api/admin/cmspro/myattach/users/'.$userA->id.'/attachments/destroy', ['ids' => [$recordA->id]])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.deleted', 1);

        $this->assertNull($recordA->fresh());
        $this->assertNotNull($recordB->fresh());
        Storage::disk('public_uploads')->assertExists($path);
    }

    /**
 * disk 为空的历史记录与 disk=public_uploads 的记录指向同一物理文件时，
 * 统计必须视为同一份（不能因 disk 表示不同而重复计数）
 */
public function test_汇总时disk为空与public_uploads视为同一物理文件(): void
{
    $this->actingAdmin();

    $a = $this->createUser();
    $b = $this->createUser();

    $path = '2026/11/25/legacy_'.uniqid().'.png';

    // 历史记录：disk 为空串；新记录：disk=public_uploads，指向同一 path
    $this->makeAttachment($a->id, [
        'path' => $path, 'url' => '/uploads/'.$path,
        'size' => 1024 * 1024, 'disk' => '',
    ]);
    $this->makeAttachment($b->id, [
        'path' => $path, 'url' => '/uploads/'.$path,
        'size' => 1024 * 1024, 'disk' => 'public_uploads',
    ]);

    $data = $this->getJson('/api/admin/cmspro/myattach/summary')->json('data');

    // 逻辑占用两份
    $this->assertSame(2 * 1024 * 1024, $data['used_bytes']);
    // 实际磁盘占用只一份（当前实现按 disk+path 分组，disk 表示不同会被算成两份）
    $this->assertSame(1024 * 1024, $data['physical_bytes']);
}

/**
     * 管理员删除用户附件：记录与物理文件一并删除，用量归零
     */
    public function test_管理员删除用户附件释放空间(): void
    {
        Storage::fake('public_uploads');

        $this->actingAdmin();
        $user = $this->createUser();

        $path = '2026/11/23/'.uniqid().'.png';
        Storage::disk('public_uploads')->put($path, 'demo-content');

        $attachment = $this->makeAttachment($user->id, [
            'path' => $path,
            'url' => '/uploads/'.$path,
            'size' => 2048,
        ]);

        $this->deleteJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments/destroy', ['ids' => [$attachment->id]])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.deleted', 1);

        $this->assertNull($attachment->fresh());
        $this->assertFalse(Storage::disk('public_uploads')->exists($path));

        $usage = $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/usage')->json('data');
        $this->assertSame(0, $usage['used_bytes']);
    }

    /**
     * 删除附件时跨用户越权无效：他人附件返回未找到且记录保留
     */
    public function test_删除仅限目标用户的附件(): void
    {
        $this->actingAdmin();

        $user = $this->createUser();
        $other = $this->createUser();
        $othersAttachment = $this->makeAttachment($other->id);

        $this->deleteJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments/destroy', ['ids' => [$othersAttachment->id]])
            ->assertOk()
            ->assertJsonPath('code', 40302);

        $this->assertNotNull($othersAttachment->fresh());
    }

    /**
     * 删除请求缺少 ids 参数时返回 422 JSON（非 302 重定向）
     */
    public function test_删除缺少参数返回422json(): void
    {
        $this->actingAdmin();
        $user = $this->createUser();

        $response = $this->delete('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments/destroy', []);

        $response->assertStatus(422);
        $this->assertNotNull(json_decode($response->getContent()));
    }

    /**
     * 无 cmspro.myattach.user_manage 权限的管理员访问用户附件接口返回 403
     * （后端权限校验兜底，前端按钮隐藏仅为 UX 优化）
     */
    public function test_无权限管理员访问用户附件接口返回403(): void
    {
        $this->actingAdminNoPermission();
        $user = $this->createUser();

        $this->getJson('/api/admin/cmspro/myattach/users')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/myattach/summary')->assertStatus(403);
        $this->getJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments')->assertStatus(403);
        $this->putJson('/api/admin/cmspro/myattach/users/'.$user->id.'/quota', ['quota_mb' => 100])->assertStatus(403);
        $this->deleteJson('/api/admin/cmspro/myattach/users/'.$user->id.'/attachments/destroy', ['ids' => [1]])->assertStatus(403);
    }

    /**
     * 用户附件接口与配额接口权限互相独立：仅有 user_manage 权限不能访问配额接口
     */
    public function test_用户附件权限与配额权限相互独立(): void
    {
        $user = $this->createUser();
        $admin = AdminUser::create([
            'username' => 'admin_um_'.uniqid(),
            'password' => bcrypt('123456'),
            'name' => '用户附件管理员',
            'status' => 1,
        ]);
        $role = AdminRole::create([
            'name' => '用户附件角色_'.uniqid(),
            'code' => 'role_um_'.uniqid(),
            'parent_id' => 0,
            'sort' => 0,
            'status' => Status::ENABLED,
        ]);
        $role->permissions()->create([
            'name' => '用户附件管理',
            'code' => 'cmspro.myattach.user_manage',
            'module' => 'cmspro.myattach',
            'app_id' => 'cmspro.myattach',
            'status' => Status::ENABLED,
        ]);
        $admin->roles()->attach($role->id);
        $this->actingAs($admin, 'admin');

        // 有 user_manage 权限
        $this->getJson('/api/admin/cmspro/myattach/users')->assertOk();
        // 无 manage 权限
        $this->getJson('/api/admin/cmspro/myattach/quotas')->assertStatus(403);

        $this->assertNotNull($user);
    }
}