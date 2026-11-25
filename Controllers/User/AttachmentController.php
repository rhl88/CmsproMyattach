<?php

namespace App\Apps\CmsproMyattach\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Services\AttachmentService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class AttachmentController extends Controller
{
    public function __construct(
        protected \App\Apps\CmsproMyattach\Services\QuotaService $quotaService,
        protected AttachmentService $attachmentService
    ) {
    }

    /**
     * 渲染用户端「我的附件」页面（独立完整 HTML，由用户端菜单 iframe 加载）
     */
    public function index()
    {
        return view('cmspro.myattach::User.attachments.index');
    }

    /**
     * API：当前用户自己的附件列表（严格按 uploader_type=user + user_id 隔离）
     */
    public function list(Request $request)
    {
        $user = auth('web')->user();

        // 预加载前台用户关联：Attachment 的 $appends 访问器会访问 frontUser，
        // 不预加载时每行触发一次额外查询（N+1，验收条目 P4）
        $query = Attachment::with(['frontUser:id,username,nickname'])
            ->where('uploader_type', 'user')
            ->where('user_id', $user->id);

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
     * API：当前用户空间使用概览
     */
    public function usage()
    {
        $user = auth('web')->user();

        return ApiResponse::success($this->quotaService->getUserUsage($user));
    }

    /**
     * API：删除自己的附件
     *
     * 权限边界：查询已按 uploader_type=user + user_id=本人 过滤，删除执行只传
     * **过滤后的 ID 列表**，绝不能把请求原始 ids 交给框架——那会绕过归属校验，
     * 让用户删掉别人的附件。
     *
     * 删除动作委托框架 AttachmentService::destroy()：那里统一实现「同一物理文件被
     * 多条记录共享时，只在最后一个引用消失后才删文件」。若在此处自行删文件，
     * 用户 A 删除自己记录会连带删掉用户 B 的同内容文件（同内容文件共用一份物理文件）。
     */
    public function destroy(Request $request)
    {
        $validated = $request->validate([
            'ids' => 'required|array|min:1',
            'ids.*' => 'integer|min:1',
        ], [
            'ids.required' => '请选择要删除的附件',
            'ids.array' => '附件标识格式错误',
            'ids.min' => '请选择要删除的附件',
        ]);

        $user = auth('web')->user();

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

        // 操作日志：记录删除人与附件（验收条目 S24，日志不含敏感信息）
        Log::info('用户删除附件', [
            'user_id' => $user->id,
            'attachment_ids' => $attachments->pluck('id')->all(),
            'deleted' => $attachments->count(),
        ]);

        return ApiResponse::success(
            ['deleted' => $attachments->count()],
            $this->buildDeletedMessage($attachments)
        );
    }

    /**
     * 生成删除结果文案
     *
     * 共享文件仍被其他记录引用时框架会保留文件，此时如实说明「空间释放」的边界：
     * 用户自己的配额按记录计算，记录删掉即已释放，但磁盘文件因他人也在用而保留。
     *
     * 统计方式：记录已删除，按本次涉及的 disk + path 查库中是否还有记录。
     * disk 归一化交给框架 countOtherFileReferences 同源的判定口径——直接用
     * `where('disk', $disk)` 会漏掉 disk 为空的历史记录（NULL 比较恒为假），
     * 把「文件其实被保留」误报成「已清理」。
     */
    protected function buildDeletedMessage(\Illuminate\Support\Collection $attachments): string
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
            ? "删除成功，空间已释放；{$keptFiles} 个文件与其他用户共用，物理文件已保留"
            : '删除成功';
    }
}
