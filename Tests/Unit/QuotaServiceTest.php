<?php

namespace App\Apps\CmsproMyattach\Tests\Unit;

use App\Apps\CmsproMyattach\Models\AttachmentQuota;
use App\Apps\CmsproMyattach\Services\QuotaService;
use App\Apps\CmsproMyattach\Tests\MyattachTestCase;
use App\Models\Attachment;
use App\Models\User;

/**
 * 配额服务单元测试
 *
 * 覆盖：默认配额读取与兜底、用户组覆盖优先级、0=不限语义、用量统计口径。
 */
class QuotaServiceTest extends MyattachTestCase
{
    /**
     * 未配置任何配额记录时，默认配额回退为内置兜底值（100MB）
     */
    public function test_未配置时默认配额回退兜底值(): void
    {
        $service = app(QuotaService::class);

        $this->assertNull($service->getDefaultQuotaMb());
        $user = $this->createUser();
        $this->assertSame(QuotaService::FALLBACK_DEFAULT_QUOTA_MB, $service->getUserQuotaMb($user));
    }

    /**
     * 保存默认配额后可正确读取，且未覆盖用户组使用默认配额
     */
    public function test_默认配额保存后未覆盖用户组跟随默认(): void
    {
        $service = app(QuotaService::class);
        $service->saveDefaultQuotaMb(200);

        $this->assertSame(200, $service->getDefaultQuotaMb());

        $user = $this->createUser();
        $this->assertSame(200, $service->getUserQuotaMb($user));
    }

    /**
     * 用户组覆盖配额优先于默认配额
     */
    public function test_用户组覆盖优先于默认配额(): void
    {
        $service = app(QuotaService::class);
        $service->saveDefaultQuotaMb(100);
        $service->saveGroupQuotaMb(5, 1024);

        $inGroup = $this->createUser(['group_id' => 5]);
        $outGroup = $this->createUser(['group_id' => 9]);

        $this->assertSame(1024, $service->getUserQuotaMb($inGroup));
        $this->assertSame(100, $service->getUserQuotaMb($outGroup));
    }

    /**
     * 配额为 0 表示不限空间
     */
    public function test_配额为0表示不限(): void
    {
        $service = app(QuotaService::class);
        $service->saveGroupQuotaMb(3, 0);

        $user = $this->createUser(['group_id' => 3]);
        $usage = $service->getUserUsage($user);

        $this->assertTrue($usage['unlimited']);
        $this->assertSame(0, $usage['quota_mb']);
        $this->assertNull($usage['remaining_bytes']);
    }

    /**
     * 移除用户组覆盖后回到默认配额
     */
    public function test_移除用户组覆盖后跟随默认(): void
    {
        $service = app(QuotaService::class);
        $service->saveDefaultQuotaMb(80);
        $service->saveGroupQuotaMb(7, 2048);
        $this->assertSame(2048, $service->getUserQuotaMb($this->createUser(['group_id' => 7])));

        $service->saveGroupQuotaMb(7, null);

        $this->assertNull($service->getGroupQuotaMb(7));
        $this->assertNull(AttachmentQuota::where('group_id', 7)->first());
        $this->assertSame(80, $service->getUserQuotaMb($this->createUser(['group_id' => 7])));
    }

    /**
     * 已用空间按本人（uploader_type=user + user_id）附件 size 求和，不含他人与后台
     */
    public function test_已用空间按本人附件求和(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();

        Attachment::create([
            'user_id' => $user->id,
            'uploader_type' => 'user',
            'name' => 'a.png',
            'path' => '2026/11/09/a.png',
            'url' => '/uploads/2026/11/09/a.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 1024 * 1024,
            'hash' => 'hash_a',
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ]);
        Attachment::create([
            'user_id' => $user->id,
            'uploader_type' => 'user',
            'name' => 'b.zip',
            'path' => '2026/11/09/b.zip',
            'url' => '/uploads/2026/11/09/b.zip',
            'mime_type' => 'application/zip',
            'extension' => 'zip',
            'size' => 2 * 1024 * 1024,
            'hash' => 'hash_b',
            'disk' => 'public_uploads',
            'category' => 'file',
            'status' => 1,
        ]);
        // 他人附件：不计入
        Attachment::create([
            'user_id' => $other->id,
            'uploader_type' => 'user',
            'name' => 'c.png',
            'path' => '2026/11/09/c.png',
            'url' => '/uploads/2026/11/09/c.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 5 * 1024 * 1024,
            'hash' => 'hash_c',
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ]);
        // 后台管理员附件：不计入
        Attachment::create([
            'user_id' => 1,
            'uploader_type' => 'admin',
            'name' => 'd.png',
            'path' => '2026/11/09/d.png',
            'url' => '/uploads/2026/11/09/d.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 9 * 1024 * 1024,
            'hash' => 'hash_d',
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ]);

        $service = app(QuotaService::class);

        $this->assertSame(3 * 1024 * 1024, $service->getUsedBytes($user->id));
    }

    /**
     * 用量概览返回已用、剩余与使用百分比
     */
    public function test_用量概览返回剩余与百分比(): void
    {
        $service = app(QuotaService::class);
        $service->saveGroupQuotaMb(4, 10);

        $user = $this->createUser(['group_id' => 4]);
        Attachment::create([
            'user_id' => $user->id,
            'uploader_type' => 'user',
            'name' => 'a.png',
            'path' => '2026/11/09/a.png',
            'url' => '/uploads/2026/11/09/a.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 1024 * 1024,
            'hash' => 'hash_a2',
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ]);

        $usage = $service->getUserUsage($user);

        $this->assertFalse($usage['unlimited']);
        $this->assertSame(10, $usage['quota_mb']);
        $this->assertSame(1.0, $usage['used_mb']);
        $this->assertSame(9 * 1024 * 1024, $usage['remaining_bytes']);
        $this->assertSame(10.0, $usage['used_percent']);
    }

    /**
     * 组配额列表按配置返回覆盖值，未覆盖组返回 null
     */
    public function test_组配额列表覆盖与未覆盖区分(): void
    {
        $service = app(QuotaService::class);

        $covered = \App\Models\UserGroup::create([
            'name' => '覆盖组_'.uniqid(),
            'code' => 'grp_'.uniqid(),
            'sort' => 0,
            'status' => 1,
        ]);
        $service->saveGroupQuotaMb($covered->id, 500);

        $groups = $service->getGroupsWithQuota();
        $byId = collect($groups)->keyBy('id');

        $this->assertSame(500, $byId->get($covered->id)['quota_mb']);
        $this->assertNull($byId->get($covered->id + 1000)['quota_mb'] ?? null);
    }

    /**
     * 用户专属配额优先级高于用户组配额与默认配额，且来源可解析
     */
    public function test_用户专属配额优先于用户组与默认(): void
    {
        $service = app(QuotaService::class);
        $service->saveDefaultQuotaMb(100);
        $service->saveGroupQuotaMb(11, 500);

        $user = $this->createUser(['group_id' => 11]);

        // 未设置专属配额：来源为用户组
        $this->assertSame(['quota_mb' => 500, 'source' => 'group'], $service->getQuotaResolution($user));

        // 设置专属配额后：来源为用户
        $service->saveUserQuotaMb($user->id, 2048);
        $this->assertSame(2048, $service->getUserQuotaMb($user));
        $this->assertSame(['quota_mb' => 2048, 'source' => 'user'], $service->getQuotaResolution($user));

        // 移除专属配额：回落用户组
        $service->saveUserQuotaMb($user->id, null);
        $this->assertNull($service->getUserQuotaMbOverride($user->id));
        $this->assertSame(500, $service->getUserQuotaMb($user));
    }

    /**
     * 用户专属配额为 0 时表示不限，且用量概览不返回剩余与百分比
     */
    public function test_用户专属配额为0表示不限(): void
    {
        $service = app(QuotaService::class);
        $service->saveGroupQuotaMb(12, 300);

        $user = $this->createUser(['group_id' => 12]);
        $service->saveUserQuotaMb($user->id, 0);

        $usage = $service->getUserUsage($user);

        $this->assertSame(0, $usage['quota_mb']);
        $this->assertSame('user', $usage['quota_source']);
        $this->assertTrue($usage['unlimited']);
        $this->assertNull($usage['remaining_bytes']);
        $this->assertNull($usage['used_percent']);
    }
}
