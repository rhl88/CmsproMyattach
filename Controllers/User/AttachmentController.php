<?php

namespace App\Apps\CmsproMyattach\Controllers\User;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Services\HookManager;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class AttachmentController extends Controller
{
    public function __construct(
        protected \App\Apps\CmsproMyattach\Services\QuotaService $quotaService,
        protected HookManager $hookManager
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
     * API：删除自己的附件（仅允许操作 uploader_type=user 且 user_id=本人 的记录，
     * 物理文件与记录一并删除，空间即释放）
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

        // 操作日志：记录删除人与附件（验收条目 S24，日志不含敏感信息）
        Log::info('用户删除附件', [
            'user_id' => $user->id,
            'attachment_ids' => $attachments->pluck('id')->all(),
            'deleted' => $deletedCount,
        ]);

        return ApiResponse::success(['deleted' => $deletedCount], '删除成功');
    }
}
