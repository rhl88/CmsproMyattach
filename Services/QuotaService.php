<?php

namespace App\Apps\CmsproMyattach\Services;

use App\Apps\CmsproMyattach\Models\AttachmentQuota;
use App\Apps\CmsproMyattach\Models\UserQuota;
use App\Models\Attachment;
use App\Models\User;
use App\Models\UserGroup;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * 附件空间配额服务
 *
 * 配额语义（优先级由高到低）：
 * - 用户专属配额：配额表 app_cmspro_myattach_user_quotas 中该用户记录（后台「用户附件」页单独设置）
 * - 用户组覆盖：配额表 app_cmspro_myattach_quotas 中 group_id=用户组ID 的记录
 * - 默认配额：配额表 group_id=0 的记录
 * - 兜底值：FALLBACK_DEFAULT_QUOTA_MB（100MB）
 * - quota_mb = 0 表示不限空间
 *
 * 用量口径：attachments 表中 uploader_type=user 且 user_id=本人 的记录 size 求和
 */
class QuotaService
{
    /** 应用默认配额（MB），未配置任何配额记录时兜底 */
    public const FALLBACK_DEFAULT_QUOTA_MB = 100;

    /**
     * 获取默认配额（MB），返回 null 表示未配置
     */
    public function getDefaultQuotaMb(): ?int
    {
        $row = AttachmentQuota::where('group_id', AttachmentQuota::GROUP_DEFAULT)->first();

        return $row ? (int) $row->quota_mb : null;
    }

    /**
     * 获取用户组配额（MB）覆盖值，返回 null 表示该组未单独设置（跟随默认配额）
     */
    public function getGroupQuotaMb(int $groupId): ?int
    {
        if ($groupId <= 0) {
            return null;
        }

        $row = AttachmentQuota::where('group_id', $groupId)->first();

        return $row ? (int) $row->quota_mb : null;
    }

    /**
     * 获取用户专属配额（MB）覆盖值，返回 null 表示该用户未单独设置（跟随用户组配额）
     */
    public function getUserQuotaMbOverride(int $userId): ?int
    {
        if ($userId <= 0) {
            return null;
        }

        $row = UserQuota::where('user_id', $userId)->first();

        return $row ? (int) $row->quota_mb : null;
    }

    /**
     * 解析指定前台用户的有效配额，同时返回配额来源
     *
     * 来源取值：user（用户专属）/ group（用户组覆盖）/ default（默认配额，含兜底值）
     *
     * @return array{quota_mb: int, source: string}
     */
    public function getQuotaResolution(User $user): array
    {
        $userOverride = $this->getUserQuotaMbOverride((int) $user->id);
        if ($userOverride !== null) {
            return ['quota_mb' => $userOverride, 'source' => 'user'];
        }

        $groupOverride = $this->getGroupQuotaMb((int) ($user->group_id ?? 0));
        if ($groupOverride !== null) {
            return ['quota_mb' => $groupOverride, 'source' => 'group'];
        }

        return [
            'quota_mb' => $this->getDefaultQuotaMb() ?? self::FALLBACK_DEFAULT_QUOTA_MB,
            'source' => 'default',
        ];
    }

    /**
     * 获取指定前台用户的有效配额（MB），0 表示不限
     */
    public function getUserQuotaMb(User $user): int
    {
        return $this->getQuotaResolution($user)['quota_mb'];
    }

    /**
     * 获取前台用户已用空间（字节），口径：uploader_type=user 且 user_id=本人
     */
    public function getUsedBytes(int $userId): int
    {
        return (int) Attachment::where('uploader_type', 'user')
            ->where('user_id', $userId)
            ->sum('size');
    }

    /**
     * 获取前台用户空间使用概览
     */
    public function getUserUsage(User $user): array
    {
        $resolution = $this->getQuotaResolution($user);
        $quotaMb = $resolution['quota_mb'];
        $usedBytes = $this->getUsedBytes((int) $user->id);

        return [
            'used_bytes' => $usedBytes,
            'used_mb' => round($usedBytes / 1024 / 1024, 2),
            'quota_mb' => $quotaMb,
            'quota_source' => $resolution['source'],
            'unlimited' => $quotaMb === 0,
            'remaining_bytes' => $quotaMb === 0 ? null : max(0, $quotaMb * 1024 * 1024 - $usedBytes),
            'used_percent' => $quotaMb === 0 ? null : ($quotaMb > 0 ? min(100, round($usedBytes / ($quotaMb * 1024 * 1024) * 100, 1)) : 0),
        ];
    }

    /**
     * 保存默认配额（MB）
     */
    public function saveDefaultQuotaMb(int $quotaMb): void
    {
        AttachmentQuota::updateOrCreate(
            ['group_id' => AttachmentQuota::GROUP_DEFAULT],
            ['quota_mb' => $quotaMb]
        );
    }

    /**
     * 保存用户组配额覆盖；quotaMb 传 null 表示移除覆盖（跟随默认配额）
     */
    public function saveGroupQuotaMb(int $groupId, ?int $quotaMb): void
    {
        if ($groupId <= 0) {
            return;
        }

        if ($quotaMb === null) {
            AttachmentQuota::where('group_id', $groupId)->delete();

            return;
        }

        AttachmentQuota::updateOrCreate(
            ['group_id' => $groupId],
            ['quota_mb' => $quotaMb]
        );
    }

    /**
     * 保存用户专属配额；quotaMb 传 null 表示移除专属配额（回落到用户组配额）
     */
    public function saveUserQuotaMb(int $userId, ?int $quotaMb): void
    {
        if ($userId <= 0) {
            return;
        }

        if ($quotaMb === null) {
            UserQuota::where('user_id', $userId)->delete();

            return;
        }

        UserQuota::updateOrCreate(
            ['user_id' => $userId],
            ['quota_mb' => $quotaMb]
        );
    }

    /**
     * 获取全部启用状态的用户组及各自配额（供后台配额设置页展示）
     */
    public function getGroupsWithQuota(): array
    {
        $groups = UserGroup::query()
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'code', 'is_default', 'status', 'description']);

        $quotas = AttachmentQuota::where('group_id', '>', 0)
            ->pluck('quota_mb', 'group_id');

        return $groups->map(function (UserGroup $group) use ($quotas) {
            $quotaMb = $quotas->get($group->id);

            return [
                'id' => $group->id,
                'name' => $group->name,
                'code' => $group->code,
                'is_default' => (int) $group->is_default,
                'status' => (int) ($group->status->value ?? $group->status),
                'description' => $group->description,
                'quota_mb' => $quotaMb === null ? null : (int) $quotaMb,
            ];
        })->all();
    }

    /**
     * 全系统前台用户的附件使用情况分页列表（后台「用户附件」页）
     *
     * 一次聚合查询取各用户已用空间/附件数/最近上传时间，配额在内存中按
     * 「用户专属 > 用户组 > 默认 > 兜底」解析，避免逐行查询（防 N+1）。
     *
     * @param  array{keyword?: string, group_id?: mixed, status?: mixed, has_attachment?: mixed, sort?: string}  $filters
     */
    public function getUsersWithUsage(array $filters, int $perPage = 15): LengthAwarePaginator
    {
        $usageSub = Attachment::query()
            ->selectRaw('user_id, SUM(size) as used_bytes, COUNT(*) as attachment_count, MAX(create_time) as last_upload_time')
            ->where('uploader_type', 'user')
            ->groupBy('user_id');

        $query = User::query()
            ->leftJoinSub($usageSub, 'att_usage', 'att_usage.user_id', '=', 'users.id')
            ->select([
                'users.id',
                'users.username',
                'users.nickname',
                'users.email',
                'users.phone',
                'users.avatar',
                'users.group_id',
                'users.status',
                // 注册时间起别名：避免命中 User 模型的 $casts（Carbon 序列化会输出
                // ISO 8601，如 2026-10-20T01:50:30.000000Z），保证列表恒为 Y-m-d H:i:s
                'users.create_time as register_time',
                'att_usage.used_bytes',
                'att_usage.attachment_count',
                'att_usage.last_upload_time',
            ]);

        if (! empty($filters['keyword'])) {
            $keyword = trim((string) $filters['keyword']);
            $query->where(function ($q) use ($keyword) {
                $q->where('users.username', 'like', '%'.$keyword.'%')
                    ->orWhere('users.nickname', 'like', '%'.$keyword.'%')
                    ->orWhere('users.email', 'like', '%'.$keyword.'%')
                    ->orWhere('users.phone', 'like', '%'.$keyword.'%');
            });
        }

        if (isset($filters['group_id']) && $filters['group_id'] !== '' && $filters['group_id'] !== null) {
            $query->where('users.group_id', (int) $filters['group_id']);
        }

        if (isset($filters['status']) && $filters['status'] !== '' && $filters['status'] !== null) {
            $query->where('users.status', (int) $filters['status']);
        }

        if (! empty($filters['has_attachment'])) {
            $query->whereRaw('COALESCE(att_usage.attachment_count, 0) > 0');
        }

        if (($filters['sort'] ?? '') === 'used_desc') {
            $query->orderByRaw('COALESCE(att_usage.used_bytes, 0) DESC')->orderBy('users.id', 'desc');
        } else {
            $query->orderBy('users.id', 'desc');
        }

        $paginator = $query->paginate($perPage);

        $context = $this->buildQuotaContext();
        $groupNames = UserGroup::pluck('name', 'id');

        $paginator->getCollection()->transform(function ($row) use ($context, $groupNames) {
            return $this->formatUserUsageRow($row, $context, $groupNames);
        });

        return $paginator;
    }

    /**
     * 全系统附件使用情况汇总（后台「用户附件」页顶部统计条）
     */
    public function getSystemUsageSummary(): array
    {
        $totalUsers = User::count();

        $aggregate = Attachment::query()
            ->where('uploader_type', 'user')
            ->selectRaw('COUNT(*) as attachment_count, COALESCE(SUM(size), 0) as used_bytes, COUNT(DISTINCT user_id) as user_count')
            ->first();

        $usedBytes = (int) ($aggregate->used_bytes ?? 0);

        return [
            'total_users' => $totalUsers,
            'users_with_attachment' => (int) ($aggregate->user_count ?? 0),
            'attachment_count' => (int) ($aggregate->attachment_count ?? 0),
            'used_bytes' => $usedBytes,
            'used_mb' => round($usedBytes / 1024 / 1024, 2),
        ];
    }

    /**
     * 读取配额映射（用户专属 / 用户组 / 默认），供批量解析使用
     *
     * @return array{user: \Illuminate\Support\Collection, group: \Illuminate\Support\Collection, default: ?int}
     */
    protected function buildQuotaContext(): array
    {
        return [
            'user' => UserQuota::pluck('quota_mb', 'user_id'),
            'group' => AttachmentQuota::where('group_id', '>', 0)->pluck('quota_mb', 'group_id'),
            'default' => $this->getDefaultQuotaMb(),
        ];
    }

    /**
     * 按配额上下文解析用户有效配额（MB），0 表示不限
     */
    protected function resolveQuotaMb(int $userId, int $groupId, array $context): int
    {
        $userQuota = $context['user']->get($userId);
        if ($userQuota !== null) {
            return (int) $userQuota;
        }

        $groupQuota = $context['group']->get($groupId);
        if ($groupQuota !== null) {
            return (int) $groupQuota;
        }

        return $context['default'] ?? self::FALLBACK_DEFAULT_QUOTA_MB;
    }

    /**
     * 格式化用户用量行（含配额解析、使用率与配额来源标注）
     */
    protected function formatUserUsageRow(object $row, array $context, \Illuminate\Support\Collection $groupNames): array
    {
        $userId = (int) $row->id;
        $groupId = (int) ($row->group_id ?? 0);
        $usedBytes = (int) ($row->used_bytes ?? 0);
        $quotaMb = $this->resolveQuotaMb($userId, $groupId, $context);
        $quotaBytes = $quotaMb * 1024 * 1024;

        if ($context['user']->get($userId) !== null) {
            $quotaSource = 'user';
        } elseif ($context['group']->get($groupId) !== null) {
            $quotaSource = 'group';
        } else {
            $quotaSource = 'default';
        }

        return [
            'id' => $userId,
            'username' => $row->username,
            'nickname' => $row->nickname,
            'email' => $row->email,
            'phone' => $row->phone,
            'avatar' => $row->avatar,
            'group_id' => $groupId,
            'group_name' => $groupNames->get($groupId),
            'status' => (int) ($row->status->value ?? $row->status),
            'register_time' => $row->register_time,
            'used_bytes' => $usedBytes,
            'used_mb' => round($usedBytes / 1024 / 1024, 2),
            'quota_mb' => $quotaMb,
            'quota_source' => $quotaSource,
            'unlimited' => $quotaMb === 0,
            'used_percent' => $quotaMb === 0 ? null : ($quotaBytes > 0 ? min(100, round($usedBytes / $quotaBytes * 100, 1)) : 0),
            'over_quota' => $quotaMb !== 0 && $usedBytes > $quotaBytes,
            'attachment_count' => (int) ($row->attachment_count ?? 0),
            'last_upload_time' => $row->last_upload_time,
        ];
    }
}