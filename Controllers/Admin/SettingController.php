<?php

namespace App\Apps\CmsproMyattach\Controllers\Admin;

use App\Apps\CmsproMyattach\Services\QuotaService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public function __construct(protected QuotaService $quotaService)
    {
    }

    /**
     * 渲染后台「附件空间配额」设置页（独立完整 HTML，由后台菜单 iframe 加载）
     */
    public function index()
    {
        $groups = $this->quotaService->getGroupsWithQuota();
        $defaultQuotaMb = $this->quotaService->getDefaultQuotaMb();

        return view('cmspro.myattach::Admin.settings.index', [
            'groups' => $groups,
            'defaultQuotaMb' => $defaultQuotaMb,
        ]);
    }

    /**
     * API：读取默认配额与各用户组配额
     */
    public function quotas()
    {
        return ApiResponse::success([
            'default_quota_mb' => $this->quotaService->getDefaultQuotaMb(),
            'groups' => $this->quotaService->getGroupsWithQuota(),
        ]);
    }

    /**
     * API：保存配额（默认配额 + 用户组覆盖）
     *
     * 请求体：
     * - default_quota_mb: int 必须 >= 0（0 表示不限）
     * - quotas: [{group_id: int, quota_mb: int|null}]，quota_mb 为 null 时移除该组覆盖（跟随默认）
     */
    public function saveQuotas(Request $request)
    {
        $validated = $request->validate([
            'default_quota_mb' => 'required|integer|min:0',
            'quotas' => 'nullable|array',
            'quotas.*.group_id' => 'required|integer|min:1',
            'quotas.*.quota_mb' => 'nullable|integer|min:0',
        ], [
            'default_quota_mb.required' => '默认配额不能为空',
            'default_quota_mb.integer' => '默认配额必须为整数',
            'default_quota_mb.min' => '默认配额不能小于 0',
            'quotas.*.group_id.required' => '用户组标识不能为空',
            'quotas.*.quota_mb.integer' => '用户组配额必须为整数',
            'quotas.*.quota_mb.min' => '用户组配额不能小于 0',
        ]);

        $this->quotaService->saveDefaultQuotaMb((int) $validated['default_quota_mb']);

        $savedCount = 0;
        foreach ($validated['quotas'] ?? [] as $item) {
            $this->quotaService->saveGroupQuotaMb(
                (int) $item['group_id'],
                array_key_exists('quota_mb', $item) && $item['quota_mb'] !== null
                    ? (int) $item['quota_mb']
                    : null
            );
            $savedCount++;
        }

        return ApiResponse::success(['saved_groups' => $savedCount], '配额保存成功');
    }
}
