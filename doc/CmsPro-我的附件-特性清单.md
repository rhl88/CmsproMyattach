# 我的附件 · 特性清单

> 版本：1.1.0 | 更新日期：2026-11-09
> 应用版本：1.0.0 | 应用 ID：`cmspro.myattach`

> 本文档系统整理「我的附件」应用覆盖的框架特性，并标注对应实现位置，作为应用开发参考。

---

## 一、应用体系架构

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 目录隔离 | 应用代码统一存放在 `app/Apps/CmsproMyattach/` 下 | `app/Apps/CmsproMyattach/` |
| 2 | 命名空间隔离 | 命名空间为 `App\Apps\CmsproMyattach` | `App\Apps\CmsproMyattach\*` |
| 3 | 数据库隔离 | 应用表以 `app_cmspro_myattach_` 为前缀 | `Migrations/2026_11_09_000001_create_app_cmspro_myattach_quotas_table.php` |
| 4 | 视图隔离 | 视图命名空间为 `cmspro.myattach::` | `ServiceProvider.php`（`loadViewsFrom`） |
| 5 | manifest.json | 应用元数据唯一声明源 | `manifest.json` |

## 二、三终端覆盖

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 后台管理端（admin） | 中间件 `['web','auth:admin']`，附件空间配额设置页 | `Routes/admin.php` / `Controllers/Admin/SettingController.php` |
| 2 | 后台 API（admin） | 中间件 `['web','auth:admin']`，配额读取/保存 | `Routes/admin-api.php` |
| 3 | 用户中心端（user） | 中间件 `['web','auth:web']`，数据按 `uploader_type=user + user_id` 隔离 | `Routes/user.php` / `Controllers/User/AttachmentController.php` |
| 4 | 用户端 API（user） | 中间件 `['web','auth:web']`，附件列表/使用概览/删除 | `Routes/user-api.php` |

> 本应用不涉及前端公开端（home / home-api）。

## 三、复用框架能力（单向依赖：应用 → 框架）

| # | 特性 | 说明 | 实现位置 |
|---|------|------|---------|
| 1 | 统一附件体系 | 前台用量与列表直接查询框架 `attachments` 表（`App\Models\Attachment`），不复制数据 | `Services/QuotaService.php` / `Controllers/User/AttachmentController.php` |
| 2 | 附件删除钩子 | 删除附件时按框架语义触发 `attachment.before_delete` / `attachment.after_delete` 钩子 | `Controllers/User/AttachmentController.php`（`destroy`） |
| 3 | 用户组体系 | 读取框架 `user_groups` 表（`App\Models\UserGroup`）展示组列表 | `Services/QuotaService.php`（`getGroupsWithQuota`） |
| 4 | 统一响应格式 | 全部接口使用 `App\Http\Responses\ApiResponse` | 各控制器 |
| 5 | 日期序列化 | 模型继承 `App\Models\BaseModel`，统一 `Y-m-d H:i:s` 输出 | `Models/AttachmentQuota.php` |

## 四、数据层

| 对象 | 说明 | 实现位置 |
|------|------|---------|
| `app_cmspro_myattach_quotas` | 用户组附件空间配额表：`group_id`（0=默认配额）+ `quota_mb`（0=不限）+ `status`（预留状态字段），`group_id` 唯一索引 | `Migrations/2026_11_09_000001_*.php` |
| `AttachmentQuota` 模型 | 配额表模型，`group_id=0` 常量 `GROUP_DEFAULT` 表示默认配额 | `Models/AttachmentQuota.php` |
| `QuotaService` | 配额读取/保存/用量统计：默认配额回退兜底 100MB、组覆盖优先、0=不限、用量口径 `uploader_type=user AND user_id` | `Services/QuotaService.php` |
| `ForceJsonResponse` 中间件 | API 路由组强制 `Accept: application/json`，校验失败恒返回 422 JSON 而非 302 | `Http/Middleware/ForceJsonResponse.php` |
| `CheckManagePermission` 中间件 | 后台 API 后端权限校验：复用框架 `AdminUser::hasPermission()`（含超管放行），无权限返回 403 JSON | `Http/Middleware/CheckManagePermission.php` |

## 五、菜单系统

| 类型 | 菜单 | code | path |
|------|------|------|------|
| 后台菜单（menus） | 我的附件 → 附件空间配额 | `admin_cmspro_myattach` / `admin_cmspro_myattach_settings` | `/admin/cmspro/myattach/settings` |
| 用户端菜单（user_menus） | 我的附件 → 附件管理 | `user_cmspro_myattach` / `user_cmspro_myattach_attachments` | `/user/cmspro/myattach` |

> 所有菜单声明 `code` 字段（升级幂等匹配）；目录不声明 `path`，`path` 仅由叶子菜单声明。

## 六、权限系统

| code | name | 说明 |
|------|------|------|
| `cmspro.myattach.manage` | 我的附件配额管理 | 后台配额管理权限，可在角色管理中分配 |

> 用户端无 RBAC（所有启用前台用户可见「我的附件」菜单）；数据安全由接口内 `uploader_type=user + user_id` 强隔离兜底。
> **后端校验兜底**：后台 API 路由组挂载应用内 `CheckManagePermission` 中间件，复用框架 `AdminUser::hasPermission()`（含 super_admin 放行），无权限返回 403 JSON（错误码 40101，与框架 CheckPermission 一致）；后台设置页保存按钮以 `data-permission` 隐藏为 UX 优化。

## 七、安装/卸载/升级

| 特性 | 说明 | 实现位置 |
|------|------|---------|
| 迁移兜底 | `install()` 内 `runMigrations()` 直接 require 迁移调用 `up()` 并写 `migrations` 表记录 | `Install.php` |
| 卸载回滚兜底 | `uninstall()` 内 `rollbackMigrations()` 逆序调用 `down()` 并删除 `migrations` 表记录；不在 `uninstall()` 中手动删表 | `Install.php` |
| 升级 | `upgrade()` 重跑迁移兜底（迁移幂等） | `Install.php` |

## 八、视图规范

| 特性 | 说明 | 实现位置 |
|------|------|---------|
| 独立完整 HTML | 后台/用户端视图均为独立完整页面，不继承 `layouts.admin` / `layouts.user` | `Views/Admin/settings/index.blade.php` / `Views/User/attachments/index.blade.php` |
| 公共资源本地引用 | `{{ asset() }}` 引用 pear / font-awesome / admin.css 等，无 CDN | 两个视图 |
| CSRF 与 401 处理 | `$.ajaxSetup` 注入 `X-CSRF-TOKEN`，401 跳转对应端登录页（后台 `/admin/login`，用户端 `/user/login`） | 两个视图 |
| @verbatim | 含 Layui `{{# }}` 语法的模板块全部用 `@verbatim` 包裹 | 用户端视图三个模板 |
| 权限脚本注入 | 后台设置页 `@include('admin.partials.permission-script')` | 后台设置页 |

## 九、接口清单

| 方法 | URL | 说明 |
|------|-----|------|
| GET | `/admin/cmspro/myattach/settings` | 后台配额设置页（视图） |
| GET | `/api/admin/cmspro/myattach/quotas` | 读取默认配额与各用户组配额（需 `cmspro.myattach.manage` 权限） |
| PUT | `/api/admin/cmspro/myattach/quotas` | 保存默认配额与组覆盖（null 移除覆盖；需权限） |
| GET | `/user/cmspro/myattach` | 用户端「我的附件」页面（视图） |
| GET | `/api/user/cmspro/myattach/attachments` | 本人附件列表（keyword/category/start_date/end_date 筛选，分页；预加载 frontUser 防 N+1） |
| GET | `/api/user/cmspro/myattach/usage` | 本人空间使用概览（已用/配额/剩余/不限） |
| DELETE | `/api/user/cmspro/myattach/attachments/destroy` | 删除本人附件（物理文件 + 记录，释放空间，记录操作日志） |

> 全部 API 路由组挂载 `ForceJsonResponse` 中间件，`validate()` 校验失败恒返回 422 JSON。

## 十、测试

| 文件 | 覆盖 |
|------|------|
| `Tests/MyattachTestCase.php` | 测试基类（SQLite 兼容建表、ServiceProvider 手动注册、前台用户工厂） |
| `Tests/Unit/QuotaServiceTest.php` | 配额语义 8 用例（默认/覆盖/不限/回退/用量口径） |
| `Tests/Feature/UserAttachmentApiTest.php` | 用户端接口 10 用例（隔离/筛选/删除权限/释放空间/401/验证/非 JSON 形态） |
| `Tests/Feature/AdminQuotaApiTest.php` | 后台接口 10 用例（读取/保存/置空移除/验证拦截/权限 403/非 JSON 形态） |

## 十一、版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-11-09 | 初始版本：用户端我的附件管理 + 后台用户组空间配额 |
| 1.0.0（修复） | 2026-11-09 | 验收整改：后台 API 补后端权限校验（CheckManagePermission）、强制 JSON 中间件（ForceJsonResponse）、列表预加载防 N+1、防重复提交与 401 去重弹窗、配额表补 status 基础字段、新增 .exportignore、删除操作补日志；测试扩充至 26 用例 |
