<?php

namespace App\Apps\CmsproMyattach\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * 强制 JSON 响应中间件
 *
 * 应用 API 路由组统一挂载：将请求 Accept 头置为 application/json，
 * 保证 validate() 校验失败时恒走 JSON 分支返回 422，而非 302 重定向
 * （验收条目 F61 / 常见问题第 1 章）。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next)
    {
        $request->headers->set('Accept', 'application/json');

        return $next($request);
    }
}
