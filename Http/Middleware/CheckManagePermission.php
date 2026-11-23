<?php

namespace App\Apps\CmsproMyattach\Http\Middleware;

use App\Http\Responses\ApiResponse;
use Closure;
use Illuminate\Http\Request;

/**
 * 后台管理权限校验中间件（验收条目 F50）
 *
 * 复用框架 AdminUser::hasPermission()（内置 super_admin 放行），
 * 无权限返回 403 JSON（错误码 40101 与框架 CheckPermission 一致）。
 * 不使用 Laravel can: 中间件——本框架权限体系走自定义 hasPermission，
 * 未注册 Gate，can: 会触发 BadMethodCallException（500）。
 *
 * 用法：路由上挂 `CheckManagePermission::class` 使用默认权限码，
 * 或挂 `CheckManagePermission::class.':cmspro.myattach.user_manage'` 指定权限码。
 */
class CheckManagePermission
{
    private const DEFAULT_PERMISSION_CODE = 'cmspro.myattach.manage';

    public function handle(Request $request, Closure $next, ?string $permissionCode = null)
    {
        $user = $request->user('admin');

        if (! $user) {
            return response()->json(ApiResponse::error(40003, '登录已过期，请重新登录'), 401);
        }

        if ($user->hasPermission($permissionCode ?: self::DEFAULT_PERMISSION_CODE)) {
            return $next($request);
        }

        return response()->json(ApiResponse::error(40101, '无访问权限'), 403);
    }
}