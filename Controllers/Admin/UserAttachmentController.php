<?php

namespace App\Apps\CmsproMyattach\Controllers\Admin;

use App\Apps\CmsproMyattach\Services\QuotaService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\HookManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * 后台「用户附件」控制器
 *
 * 面向全系统前台用户（uploader_type=user）的附件治理：
 * 用户维度用量总览、单用户附件明细、附件删除、单用户配额设置。
 */
class UserAttachmentController extends Controller
{
    public function __construct(
        protected QuotaService $quotaService,
        protected HookManager $hookManager
    ) {
    }

    /**
     * 渲染后台「用户附件」用户维度列表页
     */
    public function index()
    {
        return view('cmspro.myattach::Admin.users.index', [
            'groups' => UserGroup::orderBy('sort')->orderBy('id')->get(['id', 'name']),
            'summary' => $this->quotaService->getSystemUsageSummary(),
        ]);
    }

    /**
     * 渲染指定用户的附件明细页
     */
    public function attachments(int $userId)
    {
        $user = User::with('group:id,name')->find($userId);

        if (! $user) {
            abort(404, '用户不存在');
        }

        return view('cmspro.myattach::Admin.users.attachments', [
            'userId' => (int) $user->id,
            'user' => $user,
            'usage' => $this->quotaService->getUserUsage($user),
            'quotaOverride' => $this->quotaService->getUserQuotaMbOverride((int) $user->id),
        ]);
    }

    /**
     * API：全系统前台用户用量列表（分页，用户维度）
     */
    public function users(Request $request)
    {
        $perPage = (int) $request->input('per_page', 15);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 15;
        }

        $paginator = $this->quotaService->getUsersWithUsage([
            'keyword' => $request->input('keyword'),
            'group_id' => $request->input('group_id'),
            'status' => $request->input('status'),
            'has_attachment' => $request->input('has_attachment'),
            'sort' => $request->input('sort'),
        ], $perPage);

        return ApiResponse::paginate($paginator);
    }

    /**
     * API：系统用量汇总（顶部统计条刷新用）
     */
    public function summary()
    {
        return ApiResponse::success($this->quotaService->getSystemUsageSummary());
    }

    /**
     * API：指定用户的附件列表（uploader_type=user + user_id 强制过滤）
     */
    public function listByUser(Request $request, int $userId)
    {
        $user = User::find($userId);
        if (! $user) {
            return ApiResponse::error(40401, '用户不存在');
        }

        $query = Attachment::with(['frontUser:id,username,nickname'])
            ->where('uploader_type', 'user')
            ->where('user_id', $userId);

        if ($request->filled('keyword')) {
            $query->where('name', 'like', '%'.trim((string) $request->input('keyword')).'%');
        }

        if ($request->filled('category')) {
            $query->where('category', $request->input('category'));
        }

        if ($request->filled('start_date')) {
            $query->where('create_time', '>=', $request->input('start_date').' 00:00:00');
        }

        if ($request->filled('end_date')) {
            $query->where('create_time', '<=', $request->input('end_date').' 23:59:59');
        }

        $perPage = (int) $request->input('per_page', 15);
        if ($perPage < 1 || $perPage > 100) {
            $perPage = 15;
        }

        $paginator = $query->orderBy('id', 'desc')->paginate($perPage);

        return ApiResponse::paginate($paginator);
    }

    /**
     * API：读取指定用户的空间使用概览与配额（含组配额与专用配额来源）
     */
    public function userUsage(int $userId)
    {
        $user = User::find($userId);
        if (! $user) {
            return ApiResponse::error(40401, '用户不存在');
        }

        $groupId = (int) ($user->group_id ?? 0);
        $resolution = $this->quotaService->getQuotaResolution($user);

        return ApiResponse::success(array_merge($this->quotaService->getUserUsage($user), [
            'user_id' => (int) $user->id,
            'username' => $user->username,
            'nickname' => $user->nickname,
            'group_id' => $groupId,
            'quota_source' => $resolution['source'],
            'group_quota_mb' => $this->quotaService->getGroupQuotaMb($groupId),
            'user_quota_mb' => $this->quotaService->getUserQuotaMbOverride((int) $user->id),
            'default_quota_mb' => $this->quotaService->getDefaultQuotaMb() ?? QuotaService::FALLBACK_DEFAULT_QUOTA_MB,
        ]));
    }

    /**
     * API：保存指定用户的专属配额
     *
     * 请求体：quota_mb 为整数（0 表示不限）；传 null 或空字符串表示移除专属配额（回落到用户组配额）
     */
    public function saveUserQuota(Request $request, int $userId)
    {
        $user = User::find($userId);
        if (! $user) {
            return ApiResponse::error(40401, '用户不存在');
        }

        $validated = $request->validate([
            'quota_mb' => 'present|nullable|integer|min:0',
        ], [
            'quota_mb.present' => '缺少配额参数',
            'quota_mb.integer' => '专属配额必须为整数',
            'quota_mb.min' => '专属配额不能小于 0',
        ]);

        // 显式传 null（或前端留空提交的 null）= 移除专属配额；否则写入指定值（0 表示不限）
        $quotaMb = $validated['quota_mb'] !== null ? (int) $validated['quota_mb'] : null;

        $this->quotaService->saveUserQuotaMb((int) $user->id, $quotaMb);

        Log::info('管理员设置用户专属附件配额', [
            'admin_id' => auth('admin')->id(),
            'user_id' => $user->id,
            'quota_mb' => $quotaMb,
        ]);

        // 用户组未变更，直接复用当前实例解析即可
        $resolution = $this->quotaService->getQuotaResolution($user);

        return ApiResponse::success([
            'user_id' => (int) $user->id,
            'quota_mb' => $resolution['quota_mb'],
            'quota_source' => $resolution['source'],
            'override_mb' => $this->quotaService->getUserQuotaMbOverride((int) $user->id),
        ], $quotaMb === null ? '已恢复为跟随用户组配额' : '配额保存成功');
    }

    /**
     * API：删除指定用户的附件（物理文件与记录一并删除，空间即释放）
     *
     * 权限边界：仅允许删除 uploader_type=user 且 user_id=目标用户 的记录。
     */
    public function destroy(Request $request, int $userId)
    {
        $user = User::find($userId);
        if (! $user) {
            return ApiResponse::error(40401, '用户不存在');
        }

        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|min:1',
        ], [
            'ids.required' => '请选择要删除的附件',
            'ids.array' => '附件标识格式错误',
            'ids.min' => '请选择要删除的附件',
        ]);

        $attachments = Attachment::where('uploader_type', 'user')
            ->where('user_id', $user->id)
            ->whereIn('id', $validated['ids'])
            ->get();

        if ($attachments->isEmpty()) {
            return ApiResponse::error(40302, '未找到指定附件');
        }

        $deletedCount = DB::transaction(function () use ($attachments) {
            $count = 0;
            foreach ($attachments as $attachment) {
                // 附件删除前钩子：允许其他应用做关联校验或备份（与框架删除流程一致）
                $this->hookManager->doAction('attachment.before_delete', $attachment);

                if (Storage::disk($attachment->disk)->exists($attachment->path)) {
                    Storage::disk($attachment->disk)->delete($attachment->path);
                }
                $attachment->delete();
                $count++;
            }

            return $count;
        });

        // 附件删除后钩子：事务提交后触发，用于级联清理（与框架删除流程一致）
        foreach ($attachments as $attachment) {
            $this->hookManager->doAction('attachment.after_delete', $attachment);
        }

        Log::info('管理员删除用户附件', [
            'admin_id' => auth('admin')->id(),
            'user_id' => $user->id,
            'attachment_ids' => $attachments->pluck('id')->all(),
            'deleted' => $deletedCount,
        ]);

        return ApiResponse::success(['deleted' => $deletedCount], '删除成功');
    }
}