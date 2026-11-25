# CmsPro 我的附件扩展指南

> 版本：1.2.0 | 更新日期：2026-11-23
> 适用应用：CmsproMyattach v1.1.0+

---

## 一、概述

「我的附件」应用对外提供两类扩展接口：

1. **Service 层调用**：`QuotaService` 封装配额语义（用户专属 > 用户组 > 默认 > 兜底）与用量统计，其他应用可直接调用实现「上传前校验配额」「展示用户空间」等能力；
2. **系统钩子监听**：应用删除附件时按框架语义触发 `attachment.before_delete` / `attachment.after_delete` 钩子，其他应用可监听做级联清理。

## 二、前置检查

调用前确认应用已安装并启用：

```php
// 检查配额表是否存在（未安装时 QuotaService 依赖的表不存在）
use Illuminate\Support\Facades\Schema;
$installed = Schema::hasTable('app_cmspro_myattach_quotas')
    && Schema::hasTable('app_cmspro_myattach_user_quotas');
```

> 更稳妥的方式：将 `cmspro.myattach` 声明在你应用 `manifest.json` 的 `dependencies.app_ids` 中，由框架保证安装顺序。

## 三、Service 层调用

### 3.1 服务类

```php
use App\Apps\CmsproMyattach\Services\QuotaService;

$quotaService = app(QuotaService::class);
// 或构造注入
public function __construct(protected QuotaService $quotaService) {}
```

### 3.2 公开方法

| 方法 | 签名 | 返回 | 说明 |
|------|------|------|------|
| `getDefaultQuotaMb` | `(): ?int` | `int\|null` | 默认配额（MB）；未配置时返回 `null` |
| `getGroupQuotaMb` | `(int $groupId): ?int` | `int\|null` | 用户组覆盖配额（MB）；未覆盖返回 `null` |
| `getUserQuotaMbOverride` | `(int $userId): ?int` | `int\|null` | 用户专属配额（MB）；未设置返回 `null` |
| `getQuotaResolution` | `(User $user): array` | `[quota_mb, source]` | 有效配额 + 配额来源（`user`/`group`/`default`） |
| `getUserQuotaMb` | `(User $user): int` | `int` | 用户有效配额（MB），`0` 表示不限；全未配置时回退 100 |
| `getUsedBytes` | `(int $userId): int` | `int` | 用户已用空间（字节），口径：`uploader_type=user AND user_id` 的 `size` 求和 |
| `getUserUsage` | `(User $user): array` | `array` | 使用概览，结构见下 |
| `saveDefaultQuotaMb` | `(int $quotaMb): void` | — | 保存默认配额 |
| `saveGroupQuotaMb` | `(int $groupId, ?int $quotaMb): void` | — | 保存组覆盖；传 `null` 移除覆盖 |
| `saveUserQuotaMb` | `(int $userId, ?int $quotaMb): void` | — | 保存用户专属配额；传 `null` 移除（回落用户组配额） |
| `getGroupsWithQuota` | `(): array` | `array[]` | 全部用户组及配额（`quota_mb` 为 `null` 表示未覆盖） |
| `getUsersWithUsage` | `(array $filters, int $perPage = 15)` | `LengthAwarePaginator` | 全系统前台用户用量分页列表（含配额解析） |
| `getSystemUsageSummary` | `(): array` | `array` | 系统用量汇总（用户总数/有附件用户/附件数/逻辑占用 `used_bytes`/实际磁盘占用 `physical_bytes`/共享节省 `shared_saved_bytes`） |
| `getPhysicalUsedBytes` | `(): int` | `int` | 前台用户附件的实际磁盘占用（字节），按 `disk + path` 去重 |

`getUserUsage` 返回结构：

```php
[
    'used_bytes'      => int,        // 已用字节
    'used_mb'         => float,      // 已用 MB（保留两位）
    'quota_mb'        => int,        // 有效配额（MB），0=不限
    'quota_source'    => string,     // 配额来源：user / group / default
    'unlimited'       => bool,       // 是否不限
    'remaining_bytes' => ?int,       // 剩余字节，不限时为 null
    'used_percent'    => ?float,     // 使用百分比（0-100），不限时为 null
]
```

### 3.3 调用示例：上传前校验配额

其他应用为前台用户提供上传能力时，可在上传前调用本服务校验：

```php
use App\Apps\CmsproMyattach\Services\QuotaService;
use App\Services\AttachmentService;

class MyUploadService
{
    public function __construct(
        protected QuotaService $quotaService,
        protected AttachmentService $attachmentService
    ) {}

    /**
     * 为前台用户上传文件（含配额校验）
     */
    public function uploadWithQuota($file, $user): array
    {
        $usage = $this->quotaService->getUserUsage($user);

        // 不限空间时跳过校验
        if (! $usage['unlimited']) {
            $fileBytes = $file->getSize();
            if ($fileBytes > $usage['remaining_bytes']) {
                return [
                    'ok' => false,
                    'message' => sprintf(
                        '空间不足：已用 %.1fMB / 配额 %dMB，本次文件 %.1fMB',
                        $usage['used_mb'],
                        $usage['quota_mb'],
                        $fileBytes / 1024 / 1024
                    ),
                ];
            }
        }

        // 复用框架统一上传（前台登录态下自动记录 uploader_type=user + user_id）
        return $this->attachmentService->upload($file);
    }
}
```

### 3.4 调用示例：给用户设置专属配额

```php
use App\Apps\CmsproMyattach\Services\QuotaService;

$quotaService = app(QuotaService::class);

// 为该用户单独给 2GB
$quotaService->saveUserQuotaMb($user->id, 2048);

// 显式不限空间
$quotaService->saveUserQuotaMb($user->id, 0);

// 移除专属配额，回落到用户组配额
$quotaService->saveUserQuotaMb($user->id, null);
```

> 通常无需其他应用直接调用：后台「用户附件」页已提供可视化配额设置。该方法主要供批量运营脚本或会员等级联动场景使用。

## 四、钩子扩展点

### 4.1 本应用触发的系统钩子

本应用删除附件时（用户端「我的附件」与后台「用户附件」两处删除共用同一套语义）与框架删除流程保持一致，依次触发：

| 钩子 | 时机 | 参数 |
|------|------|------|
| `attachment.before_delete` | 事务内、文件删除前 | `App\Models\Attachment` 实例（抛异常可中断删除） |
| `attachment.after_delete` | 事务提交后 | `App\Models\Attachment` 实例（引用已删除前的快照数据） |

### 4.2 注册 Hook 监听

在你的应用 `Hooks.php` 中注册（第 4 参数必须传你的 app_id）：

```php
// app/Apps/{YourApp}/Hooks.php
public function register($hookManager): void
{
    // 附件删除前：校验业务关联（抛异常可阻止删除）
    $hookManager->registerAction('attachment.before_delete', function ($attachment) {
        // 例：附件被内容引用时阻止删除
    }, 10, 'your.app.id');

    // 附件删除后：级联清理引用
    $hookManager->registerAction('attachment.after_delete', function ($attachment) {
        // 例：清理你应用表中引用该附件 url 的字段
    }, 10, 'your.app.id');
}
```

## 五、模型引用

其他应用如需直接读取配额数据：

```php
use App\Apps\CmsproMyattach\Models\AttachmentQuota;
use App\Apps\CmsproMyattach\Models\UserQuota;

// 默认配额记录（group_id=0）
$default = AttachmentQuota::where('group_id', AttachmentQuota::GROUP_DEFAULT)->first();

// 全部组覆盖
$overrides = AttachmentQuota::where('group_id', '>', 0)->pluck('quota_mb', 'group_id');

// 某用户的专属配额
$userOverride = UserQuota::where('user_id', $userId)->first();
```

> 建议优先走 `QuotaService`，避免依赖表结构细节。

## 六、注意事项

1. **数据隔离**：前台用户数据安全由「接口内 `uploader_type=user AND user_id` 强隔离」保证；不要在前台场景放开 `user_id` 条件。
2. **用量口径**：`uploader_type=user` 的记录包含头像等系统写入，均计入用户已用空间，口径勿自行改动。
3. **配额层级**：`quota_mb = 0` 在用户专属、用户组、默认三层均表示「不限」，不要把它当作「零配额」处理。
4. **钩子归属**：`attachment.*` 是框架系统钩子，本应用只是触发者；请在**你自己的应用**内注册监听，不要修改本应用。
5. **事务边界**：本应用删除已委托框架 `AttachmentService::destroy()`，执行顺序为「事务（before 钩子 + 删记录 + 按引用数删文件）→ 提交 → after 钩子」，你的级联清理逻辑在 after 钩子中执行时事务已提交。
6. **共享文件与引用计数（重要）**：框架去重允许「不同用户上传同一内容」各留一条记录、共用同一份物理文件（`disk + path` 相同）。因此：
   - 删除附件**必须**走框架 `AttachmentService::destroy()`，切勿自行 `Storage::disk(...)->delete($attachment->path)`——那会连带删掉其他用户的同内容文件；
   - 统计磁盘占用时需按 `disk + path` 去重，否则同一文件被 N 个用户上传会重复计 N 次；
   - 用户配额仍按逻辑占用（记录 `size` 求和）计算，删掉自己的记录即完整释放自己的配额。
7. **依赖声明**：跨应用调用本服务时，请在你的 `manifest.json` 中声明依赖 `cmspro.myattach`。

## 七、版本与更新日志

| 版本 | 日期 | 更新人 | 说明 |
|------|------|--------|------|
| 1.0.0 | 2026-11-09 | 开发团队 | 初始版本：QuotaService 8 个公开方法 + attachment 删除钩子触发 |
| 1.2.0 | 2026-11-23 | 开发团队 | 新增用户专属配额能力：`getUserQuotaMbOverride` / `getQuotaResolution` / `saveUserQuotaMb` / `getUsersWithUsage` / `getSystemUsageSummary`；`getUserUsage` 新增 `quota_source` 字段 |
| 1.3.0 | 2026-11-25 | 开发团队 | 适配框架共享文件语义：删除委托 `AttachmentService::destroy()`（引用计数决策）；新增 `getPhysicalUsedBytes()`；`getSystemUsageSummary` 新增 `physical_bytes` / `physical_mb` / `shared_saved_bytes` / `shared_saved_mb`；注意事项补充共享文件三条约束 |
