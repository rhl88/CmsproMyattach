<?php

namespace App\Apps\CmsproMyattach\Controllers\Admin;

use App\Apps\CmsproMyattach\Services\QuotaService;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\User;
use App\Models\UserGroup;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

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
        protected AttachmentService $attachmentService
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
     * API：删除指定用户的附件
     *
     * 权限边界：仅允许删除 uploader_type=user 且 user_id=目标用户 的记录。
     * 删除执行只传**过滤后的 ID 列表**，不能把请求原始 ids 交给框架，否则会绕过归属校验。
     *
     * 删除动作委托框架 AttachmentService::destroy()：同一物理文件可能被多个用户的记录
     * 共享（内容相同的文件），框架统一在「最后一个引用消失」时才删文件；此处自行删文件
     * 会把其他用户的同内容附件一起弄丢。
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

        // 只传已通过归属校验的 ID；框架负责引用计数、物理文件清理与删除钩子
        $result = $this->attachmentService->destroy($attachments->pluck('id')->all());

        if ((int) ($result['code'] ?? 0) !== 0) {
            return $result;
        }

        Log::info('管理员删除用户附件', [
            'admin_id' => auth('admin')->id(),
            'user_id' => $user->id,
            'attachment_ids' => $attachments->pluck('id')->all(),
            'deleted' => $attachments->count(),
        ]);

        return ApiResponse::success(
            ['deleted' => $attachments->count()],
            $this->buildAdminDeletedMessage($attachments)
        );
    }

    /**
     * 生成后台删除结果文案（说明共享文件被保留的原因）
     *
     * 记录已删除，按本次涉及的 disk + path 查库中是否仍有记录：有则说明磁盘文件
     * 与其他用户的附件共用，仅该用户的记录与配额被释放。
     *
     * disk 归一化交给框架 countOtherFileReferences 同源的判定口径——直接用
     * `where('disk', $disk)` 会漏掉 disk 为空的历史记录（NULL 比较恒为假），
     * 把「文件其实被保留」误报成「已清理」。
     */
    protected function buildAdminDeletedMessage(\Illuminate\Support\Collection $attachments): string
    {
        $keptFiles = 0;
        $counted = [];

        foreach ($attachments as $item) {
            $path = (string) $item->path;
            if ($path === '') {
                continue;
            }

            // 同一物理文件只判定一次，避免批量删除同内容记录时重复计数
            $key = ($item->disk ?: 'public_uploads').'|'.$path;
            if (isset($counted[$key])) {
                continue;
            }
            $counted[$key] = true;

            if ($this->attachmentService->countOtherFileReferences($item) > 0) {
                $keptFiles++;
            }
        }

        return $keptFiles > 0
            ? "删除成功，该用户空间已释放；{$keptFiles} 个文件与其他用户共用，物理文件已保留"
            : '删除成功';
    }
}