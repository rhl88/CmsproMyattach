# 我的附件 · 特性清单

> 版本：1.2.0 | 更新日期：2026-11-23
> 应用版本：1.1.0 | 应用 ID：`cmspro.myattach`

> 本文档系统整理「我的附件」应用覆盖的框架特性，并标注对应实现位置，作为应用开发参考。

---

## 一、应用体系架构

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 目录隔离 | 应用代码统一存放在 `app/Apps/CmsproMyattach/` 下 | `app/Apps/CmsproMyattach/` |
| 2 | 命名空间隔离 | 命名空间为 `App\Apps\CmsproMyattach` | `App\Apps\CmsproMyattach\*` |
| 3 | 数据库隔离 | 应用表以 `app_cmspro_myattach_` 为前缀 | `Migrations/*.php` |
| 4 | 视图隔离 | 视图命名空间为 `cmspro.myattach::` | `ServiceProvider.php`（`loadViewsFrom`） |
| 5 | manifest.json | 应用元数据唯一声明源 | `manifest.json` |

## 二、三终端覆盖

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 后台管理端（admin） | 中间件 `['web','auth:admin']`：附件配额页、用户附件页、单用户附件明细页 | `Routes/admin.php` / `Controllers/Admin/*` |
| 2 | 后台 API（admin） | 中间件 `['web','auth:admin']`：配额读取/保存、用户用量/明细/删除/专属配额 | `Routes/admin-api.php` |
| 3 | 用户中心端（user） | 中间件 `['web','auth:web']`，数据按 `uploader_type=user + user_id` 隔离 | `Routes/user.php` / `Controllers/User/AttachmentController.php` |
| 4 | 用户端 API（user） | 中间件 `['web','auth:web']`，附件列表/使用概览/删除 | `Routes/user-api.php` |

> 本应用不涉及前端公开端（home / home-api）。

## 三、复用框架能力（单向依赖：应用 → 框架）

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 统一附件体系 | 前台用量与列表、后台用户附件统计均直接查询框架 `attachments` 表（`App\Models\Attachment`），不复制数据 | `Services/QuotaService.php` / 两个控制器 |
| 2 | 附件删除钩子 | 删除附件时按框架语义触发 `attachment.before_delete` / `attachment.after_delete` 钩子（由框架 `AttachmentService::destroy()` 内部触发） | 委托 `App\Services\AttachmentService::destroy()`，两个控制器的 `destroy` 先做归属过滤 |
| 2.1 | 共享文件引用计数 | 不同用户上传同一内容时各留一条记录、共用一份物理文件；删除只在最后一个引用消失时清理文件，避免删掉他人文件 | `App\Services\AttachmentService::destroy()`（本应用只传过滤后的 ID） |
| 2.2 | 双空间口径统计 | 「实际占用空间」按 `disk + path` 去重（磁盘真实占用），「配额占用合计」按记录叠加（配额消耗），差额为「共享节省」 | `Services/QuotaService::getSystemUsageSummary()` / `getPhysicalUsedBytes()` |
| 3 | 用户组体系 | 读取框架 `user_groups` 表（`App\Models\UserGroup`）展示组列表与用户组名 | `Services/QuotaService.php` |
| 4 | 前台用户体系 | 读取框架 `users` 表（`App\Models\User`），`group_id` 用于配额层级解析 | `Services/QuotaService.php` |
| 5 | 统一响应格式 | 全部接口使用 `App\Http\Responses\ApiResponse` | 各控制器 |
| 6 | 日期序列化 | 模型继承 `App\Models\BaseModel`，统一 `Y-m-d H:i:s` 输出；聚合出的 `last_upload_time` 为原始字段值，同为该格式 | `Models/*` |
| 7 | 权限脚本 | 后台页 `@include('admin.partials.permission-script')` 拿到 `window.hasPermission` | 三个后台视图 |

## 四、数据层

| 对象 | 说明 | 实现位置 |
|------|------|---------|
| `app_cmspro_myattach_quotas` | 用户组附件空间配额表：`group_id`（0=默认配额）+ `quota_mb`（0=不限）+ `status`（预留），`group_id` 唯一索引 | `Migrations/2026_11_09_000001_*.php` |
| `app_cmspro_myattach_user_quotas` | 用户专属附件空间配额表：`user_id` + `quota_mb`（0=不限）+ `status`（预留），`user_id` 唯一索引 | `Migrations/2026_11_23_000001_*.php` |
| `AttachmentQuota` 模型 | 组配额模型，`group_id=0` 常量 `GROUP_DEFAULT` 表示默认配额 | `Models/AttachmentQuota.php` |
| `UserQuota` 模型 | 用户专属配额模型 | `Models/UserQuota.php` |
| `QuotaService` | 三级配额解析（用户 > 用户组 > 默认 > 兜底 100MB）、配额读写、用量统计、系统汇总、用户维度分页列表 | `Services/QuotaService.php` |
| `ForceJsonResponse` 中间件 | API 路由组强制 `Accept: application/json`，校验失败恒返回 422 JSON 而非 302 | `Http/Middleware/ForceJsonResponse.php` |
| `CheckManagePermission` 中间件 | 后台 API 后端权限校验：复用框架 `AdminUser::hasPermission()`（含超管放行），支持路由传入权限码，无权限返回 403 JSON | `Http/Middleware/CheckManagePermission.php` |

### 4.1 用户维度列表的查询策略（防 N+1）

`getUsersWithUsage()` 的做法：

1. 用 `leftJoinSub` 把 `attachments` 聚合子查询（`SUM(size)`、`COUNT(*)`、`MAX(create_time)`，按 `user_id` 分组、`uploader_type=user`）挂在 `users` 上，一次查询拿到分页数据与用量；
2. 配额在内存中解析：一次性读取用户专属配额映射、用户组配额映射、默认配额，逐行按优先级取值，**不逐行查库**；
3. 用户组名一次性 `pluck` 成映射表；
4. `has_attachment` 筛选用 `COALESCE(att_usage.attachment_count, 0) > 0`，兼容左连接未命中的 NULL。

## 五、菜单系统

| 类型 | 菜单 | code | path |
|------|------|------|------|
| 后台菜单（menus） | 我的附件 → 附件配额 | `admin_cmspro_myattach` / `admin_cmspro_myattach_settings` | `/admin/cmspro/myattach/settings` |
| 后台菜单（menus） | 我的附件 → 用户附件 | `admin_cmspro_myattach` / `admin_cmspro_myattach_users` | `/admin/cmspro/myattach/users` |
| 用户端菜单（user_menus） | 我的附件 → 附件管理 | `user_cmspro_myattach` / `user_cmspro_myattach_attachments` | `/user/cmspro/myattach` |

> 所有菜单声明 `code` 字段（升级幂等匹配）；目录不声明 `path`，`path` 仅由叶子菜单声明。
> 菜单名由「附件空间配额」变更为「附件配额」时，因 `code` 未变，升级按 `(app_id, code, terminal_type)` 命中旧记录原地改名，**菜单 ID 与角色关联完整保留**。

## 六、权限系统

| code | name | 说明 |
|------|------|------|
| `cmspro.myattach.manage` | 我的附件配额管理 | 「附件配额」页配额管理权限 |
| `cmspro.myattach.user_manage` | 用户附件管理 | 「用户附件」页查看/删除附件/设置专属配额权限 |

> 两个权限相互独立，可按角色分别授权（有「用户附件」权限不代表能改组配额，反之亦然）。
> 用户端无 RBAC（所有启用前台用户可见「我的附件」菜单）；数据安全由接口内 `uploader_type=user + user_id` 强隔离兜底。
> **后端校验兜底**：后台 API 路由组挂载应用内 `CheckManagePermission` 中间件（通过 `中间件:权限码` 语法传入不同权限码），复用框架 `AdminUser::hasPermission()`（含 super_admin 放行），无权限返回 403 JSON（错误码 40101，与框架 CheckPermission 一致）；页面按钮以 `data-permission` 隐藏为 UX 优化。

## 七、安装/卸载/升级

| 特性 | 说明 | 实现位置 |
|------|------|---------|
| 迁移兜底 | `install()` 内 `runMigrations()` 直接 require 迁移调用 `up()` 并写 `migrations` 表记录 | `Install.php` |
| 卸载回滚兜底 | `uninstall()` 内 `rollbackMigrations()` 逆序调用 `down()` 并删除 `migrations` 表记录；不在 `uninstall()` 中手动删表 | `Install.php` |
| 升级 | `upgrade()` 重跑迁移兜底（迁移幂等），新版本自动补建 `app_cmspro_myattach_user_quotas` | `Install.php` |

## 八、视图规范

| 特性 | 说明 | 实现位置 |
|------|------|---------|
| 独立完整 HTML | 后台/用户端视图均为独立完整页面，不继承 `layouts.admin` / `layouts.user` | 四个视图 |
| 公共资源本地引用 | `{{ asset() }}` 引用 pear / font-awesome / admin.css 等，无 CDN | 四个视图 |
| CSRF 与 401 处理 | `$.ajaxSetup` 注入 `X-CSRF-TOKEN`，401 跳转对应端登录页（后台 `/admin/login`，用户端 `/user/login`） | 四个视图 |
| @verbatim | 含 Layui `{{# }}` 语法的模板块全部用 `@verbatim` 包裹 | 用户端视图、用户附件两个视图 |
| 权限脚本注入 | 后台页 `@include('admin.partials.permission-script')` | 三个后台视图 |
| 搜索区规范 | 控件平铺（`layui-inline > layui-input-inline`），无 `layui-form-label`；日期用范围单框 `laydate range: '~'` | 用户附件两个视图 |
| 行内无感知更新 | 设置专属配额成功后用 `table.updateRow` 只更新当前行，不整表刷新（保持滚动与筛选状态）；删除等影响行数的操作用整表 `reload` | `Views/Admin/users/index.blade.php` |
| 防重复提交 | 删除进行中拦截再次点击；保存配额按钮进行中禁用 | 用户端视图、用户附件明细视图 |

## 九、接口清单

### 9.1 附件配额（权限 `cmspro.myattach.manage`）

| 方法 | URL | 说明 |
|------|-----|------|
| GET | `/admin/cmspro/myattach/settings` | 后台附件配额设置页（视图） |
| GET | `/api/admin/cmspro/myattach/quotas` | 读取默认配额与各用户组配额 |
| PUT | `/api/admin/cmspro/myattach/quotas` | 保存默认配额与组覆盖（null 移除覆盖） |

### 9.2 用户附件（权限 `cmspro.myattach.user_manage`）

| 方法 | URL | 说明 |
|------|-----|------|
| GET | `/admin/cmspro/myattach/users` | 后台用户附件页（视图，用户维度列表） |
| GET | `/admin/cmspro/myattach/users/{userId}/attachments` | 单用户附件明细页（视图） |
| GET | `/api/admin/cmspro/myattach/users` | 全系统前台用户用量列表（keyword/group_id/status/has_attachment/sort 筛选，分页） |
| GET | `/api/admin/cmspro/myattach/summary` | 系统用量汇总（用户总数/有附件用户/附件数/逻辑占用 `used_bytes`/实际磁盘占用 `physical_bytes`/共享节省 `shared_saved_bytes`） |
| GET | `/api/admin/cmspro/myattach/users/{userId}/attachments` | 指定用户附件列表（keyword/category/start_date/end_date 分页） |
| GET | `/api/admin/cmspro/myattach/users/{userId}/usage` | 指定用户空间概览（有效配额、配额来源、三级配额明细） |
| PUT | `/api/admin/cmspro/myattach/users/{userId}/quota` | 设置用户专属配额（`quota_mb=null` 移除专属配额） |
| DELETE | `/api/admin/cmspro/myattach/users/{userId}/attachments/destroy` | 删除指定用户的附件（限定目标用户范围） |

### 9.3 用户端（登录态 `auth:web`）

| 方法 | URL | 说明 |
|------|-----|------|
| GET | `/user/cmspro/myattach` | 用户端「我的附件」页面（视图） |
| GET | `/api/user/cmspro/myattach/attachments` | 本人附件列表（keyword/category/start_date/end_date 筛选，分页；预加载 frontUser 防 N+1） |
| GET | `/api/user/cmspro/myattach/usage` | 本人空间使用概览（已用/配额/剩余/不限/来源） |
| DELETE | `/api/user/cmspro/myattach/attachments/destroy` | 删除本人附件（记录即删、空间释放；物理文件按引用数决定是否清理，记录操作日志） |

> 全部 API 路由组挂载 `ForceJsonResponse` 中间件，`validate()` 校验失败恒返回 422 JSON。
> 用户维度列表的响应行字段：`id`/`username`/`nickname`/`email`/`phone`/`avatar`/`group_id`/`group_name`/`status`/`register_time`/`used_bytes`/`used_mb`/`quota_mb`/`quota_source`/`unlimited`/`used_percent`/`over_quota`/`attachment_count`/`last_upload_time`。

## 十、测试

| 文件 | 覆盖 |
|------|------|
| `Tests/MyattachTestCase.php` | 测试基类（SQLite 兼容建表含用户配额表、ServiceProvider 手动注册、前台用户工厂） |
| `Tests/Unit/QuotaServiceTest.php` | 配额语义 10 用例（默认/组覆盖/用户专属覆盖/不限/回落/用量口径/配额来源） |
| `Tests/Feature/UserAttachmentApiTest.php` | 用户端接口 13 用例（隔离/筛选/删除权限/释放空间/共用文件保留/最后引用清理/文案提示/混合越权/401/验证/非 JSON 形态） |
| `Tests/Feature/AdminQuotaApiTest.php` | 后台配额接口 9 用例（读取/保存/置空移除/验证拦截/权限 403/非 JSON 形态） |
| `Tests/Feature/AdminUserAttachmentApiTest.php` | 后台用户附件接口 21 用例（列表聚合与配额来源/筛选排序/系统汇总/双口径统计/空路径统计/disk 归一化去重/单用户隔离/删除/共用文件保留/专属配额设置与回落/权限隔离/401） |

> 运行方式：`cd code && php artisan test app/Apps/CmsproMyattach/Tests`（当前 53 用例全部通过）。

## 十一、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-11-09 | 初始版本：用户端我的附件管理 + 后台用户组空间配额 |
| 1.0.0（修复） | 2026-11-09 | 验收整改：后台 API 补后端权限校验（CheckManagePermission）、强制 JSON 中间件（ForceJsonResponse）、列表预加载防 N+1、防重复提交与 401 去重弹窗、配额表补 status 基础字段、新增 .exportignore、删除操作补日志 |
| 1.1.0 | 2026-11-23 | 菜单调整：「附件空间配额」更名「附件配额」；新增「用户附件」菜单与后台治理页（用户维度用量总览 + 单用户附件明细/删除 + 用户专属配额）；新增用户专属配额表与 `cmspro.myattach.user_manage` 权限；CheckManagePermission 支持按路由传入权限码 |
| 1.2.0 | 2026-11-25 | 适配框架共享文件语义：删除委托 `AttachmentService::destroy()`（多用户共用同一物理文件时只删记录、按引用数决定文件去留），修复用户删自己附件会连带删掉他人同内容文件的问题；统计条拆分「实际占用空间 / 配额占用合计 / 共享节省」；删除文案如实说明文件保留；新增 8 个测试用例 |