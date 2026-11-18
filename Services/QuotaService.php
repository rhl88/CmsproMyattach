<?php

namespace App\Apps\CmsproMyattach\Services;

use App\Apps\CmsproMyattach\Models\AttachmentQuota;
use App\Models\Attachment;
use App\Models\User;
use App\Models\UserGroup;

/**
 * 附件空间配额服务
 *
 * 配额语义：
 * - 默认配额：存储于配额表 group_id=0 的记录，未单独设置配额的用户组统一使用
 * - 组覆盖：配额表 group_id=用户组ID 的记录优先于默认配额
 * - quota_mb = 0 表示不限空间
 * - 用量口径：attachments 表中 uploader_type=user 且 user_id=本人 的记录 size 求和
 */
class QuotaService
{
    /** manifest.json 中声明的应用默认配额（MB），兜底用 */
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
     * 获取指定前台用户的有效配额（MB），0 表示不限
     */
    public function getUserQuotaMb(User $user): int
    {
        $groupId = (int) ($user->group_id ?? 0);

        $override = $this->getGroupQuotaMb($groupId);
        if ($override !== null) {
            return $override;
        }

        $default = $this->getDefaultQuotaMb();

        return $default ?? self::FALLBACK_DEFAULT_QUOTA_MB;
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
        $quotaMb = $this->getUserQuotaMb($user);
        $usedBytes = $this->getUsedBytes((int) $user->id);

        return [
            'used_bytes' => $usedBytes,
            'used_mb' => round($usedBytes / 1024 / 1024, 2),
            'quota_mb' => $quotaMb,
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
}
