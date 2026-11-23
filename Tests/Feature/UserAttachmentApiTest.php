<?php

namespace App\Apps\CmsproMyattach\Tests\Feature;

use App\Apps\CmsproMyattach\Tests\MyattachTestCase;
use App\Models\Attachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * 用户端「我的附件」接口功能测试
 *
 * 覆盖：页面可访问、列表按本人隔离、筛选、删除仅限本人附件、删除释放物理文件与空间、使用概览。
 */
class UserAttachmentApiTest extends MyattachTestCase
{
    protected function makeAttachment(int $userId, array $overrides = []): Attachment
    {
        return Attachment::create(array_merge([
            'user_id' => $userId,
            'uploader_type' => 'user',
            'name' => 'demo.png',
            'path' => '2026/11/09/'.uniqid().'.png',
            'url' => '/uploads/2026/11/09/demo.png',
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => 12345,
            'hash' => 'hash_'.uniqid(),
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ], $overrides));
    }

    /**
     * 未登录访问用户端接口应被拦截（401）
     */
    public function test_未登录访问接口返回401(): void
    {
        $this->getJson('/api/user/cmspro/myattach/attachments')->assertStatus(401);
    }

    /**
     * 已登录用户可访问我的附件页面
     */
    public function test_用户端页面可访问(): void
    {
        $user = $this->createUser();
        $this->actingAs($user, 'web');

        $response = $this->get('/user/cmspro/myattach');
        $response->assertStatus(200);
        $response->assertSee('我的附件', false);
    }

    /**
     * 附件列表仅返回本人上传的附件（uploader_type=user + user_id 隔离）
     */
    public function test_列表仅返回本人附件(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $mine = $this->makeAttachment($user->id);
        $this->makeAttachment($other->id);
        // 后台附件：不应出现在前台列表
        $this->makeAttachment(1, ['uploader_type' => 'admin']);

        $this->actingAs($user, 'web')
            ->getJson('/api/user/cmspro/myattach/attachments')
            ->assertOk()
            ->assertJsonPath('code', 0);

        $items = $this->getJson('/api/user/cmspro/myattach/attachments')->json('data.items');
        $ids = collect($items)->pluck('id')->all();

        $this->assertContains($mine->id, $ids);
        $this->assertCount(1, $ids);
    }

    /**
     * 列表支持文件名关键词与类型筛选、日期范围筛选
     */
    public function test_列表支持筛选(): void
    {
        $user = $this->createUser();
        $img = $this->makeAttachment($user->id, ['name' => '风景.png']);
        $zip = $this->makeAttachment($user->id, ['name' => '文档.zip', 'category' => 'file', 'extension' => 'zip']);

        $this->actingAs($user, 'web');

        $items = $this->getJson('/api/user/cmspro/myattach/attachments?keyword=风景')->json('data.items');
        $this->assertCount(1, $items);
        $this->assertEquals($img->id, $items[0]['id']);

        $items = $this->getJson('/api/user/cmspro/myattach/attachments?category=file')->json('data.items');
        $this->assertCount(1, $items);
        $this->assertEquals($zip->id, $items[0]['id']);

        // 日期范围：用当天日期，避免硬编码日期随系统时间失效
        $today = now()->format('Y-m-d');
        $items = $this->getJson('/api/user/cmspro/myattach/attachments?start_date='.$today.'&end_date='.$today)->json('data.items');
        $this->assertCount(2, $items);

        // 未来日期范围无数据
        $items = $this->getJson('/api/user/cmspro/myattach/attachments?start_date=2099-01-01&end_date=2099-01-02')->json('data.items');
        $this->assertCount(0, $items);
    }

    /**
     * 删除附件仅允许操作本人文件：他人附件返回未找到错误且记录保留
     */
    public function test_删除仅限本人附件(): void
    {
        $user = $this->createUser();
        $other = $this->createUser();
        $others = $this->makeAttachment($other->id);

        $this->actingAs($user, 'web')
            ->deleteJson('/api/user/cmspro/myattach/attachments/destroy', ['ids' => [$others->id]])
            ->assertOk()
            ->assertJsonPath('code', 40302);

        $this->assertNotNull($others->fresh());
    }

    /**
     * 删除本人附件：记录与物理文件一并删除，空间占用同步减少
     */
    public function test_删除本人附件释放空间(): void
    {
        Storage::fake('public_uploads');

        $user = $this->createUser();
        $this->actingAs($user, 'web');

        // 构造带真实物理文件的附件记录
        $file = UploadedFile::fake()->create('demo.png', 1);
        $path = '2026/11/09/'.uniqid().'.png';
        Storage::disk('public_uploads')->put($path, $file->getContent());

        $attachment = Attachment::create([
            'user_id' => $user->id,
            'uploader_type' => 'user',
            'name' => 'demo.png',
            'path' => $path,
            'url' => '/uploads/'.$path,
            'mime_type' => 'image/png',
            'extension' => 'png',
            'size' => $file->getSize(),
            'hash' => 'hash_'.uniqid(),
            'disk' => 'public_uploads',
            'category' => 'image',
            'status' => 1,
        ]);

        $this->assertTrue(Storage::disk('public_uploads')->exists($path));

        $this->deleteJson('/api/user/cmspro/myattach/attachments/destroy', ['ids' => [$attachment->id]])
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->assertJsonPath('data.deleted', 1);

        $this->assertNull($attachment->fresh());
        $this->assertFalse(Storage::disk('public_uploads')->exists($path));

        $usage = $this->getJson('/api/user/cmspro/myattach/usage')->json('data');
        $this->assertSame(0, $usage['used_bytes']);
    }

    /**
     * 使用概览返回配额与用量信息
     */
    public function test_使用概览返回配额信息(): void
    {
        $service = app(\App\Apps\CmsproMyattach\Services\QuotaService::class);
        $service->saveGroupQuotaMb(6, 50);

        $user = $this->createUser(['group_id' => 6]);
        $this->makeAttachment($user->id);

        $data = $this->actingAs($user, 'web')
            ->getJson('/api/user/cmspro/myattach/usage')
            ->assertOk()
            ->assertJsonPath('code', 0)
            ->json('data');

        $this->assertSame(50, $data['quota_mb']);
        $this->assertFalse($data['unlimited']);
        $this->assertGreaterThan(0, $data['used_bytes']);
    }

    /**
     * 删除请求缺少 ids 参数时返回验证错误
     */
    public function test_删除缺少参数返回验证错误(): void
    {
        $user = $this->createUser();
        $this->actingAs($user, 'web');

        $response = $this->deleteJson('/api/user/cmspro/myattach/attachments/destroy', []);

        $this->assertTrue(in_array($response->status(), [400, 422]));
    }

    /**
     * 普通 delete()（form 形态、无 JSON Accept 头）校验失败应返回 422 JSON 而非 302 重定向
     * （验收条目 F62 / 常见问题第1章：验证 ForceJsonResponse 中间件生效）
     */
    public function test_普通form删除校验失败返回422json(): void
    {
        $user = $this->createUser();
        $this->actingAs($user, 'web');

        $response = $this->delete('/api/user/cmspro/myattach/attachments/destroy', []);

        $response->assertStatus(422);
        $this->assertNotNull(json_decode($response->getContent()), '响应体应为可解析 JSON');
    }
}
