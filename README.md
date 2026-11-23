# 我的附件 · 应用说明

> 应用ID：`cmspro.myattach` | 应用版本：1.1.0 | 依赖：PHP ≥ 8.3，CmsPro ≥ 5.0.0

- 官方地址：https://www.cmspro.cn
- 本应用基于 CMSPRO 运行，请先安装 [CMSPRO](https://www.cmspro.cn/help/2)

## 1. 应用概述

「我的附件」围绕系统统一附件体系，提供前台用户自助管理 + 后台配额治理的完整闭环：

- **前台用户附件管理**：用户中心「我的附件 → 附件管理」，用户查看/预览/下载/复制链接/删除自己上传的附件，删除即释放空间，携带配额进度条。
- **后台附件配额**：后台「我的附件 → 附件配额」，按用户组配置附件空间上限（默认配额 + 用户组覆盖，`0` 表示不限）。
- **后台用户附件**：后台「我的附件 → 用户附件」，以用户维度总览全系统前台用户的附件用量（已用空间、有效配额及来源、使用率、附件数、最近上传时间），可下钻查看单个用户的附件明细、删除附件、设置该用户的专属配额。

### 1.1 配额优先级

```
用户专属配额  →  用户组配额  →  默认配额  →  内置兜底 100MB
```

任一层级 `quota_mb = 0` 均表示**不限空间**；留空（移除记录）表示向下回落。

## 2. 特性速览

| 维度 | 内容 |
|------|------|
| 三终端 | 后台管理端、后台 API、用户中心端、用户端 API（不含前端公开端） |
| 数据表 | `app_cmspro_myattach_quotas`（用户组配额）、`app_cmspro_myattach_user_quotas`（用户专属配额） |
| 权限 | `cmspro.myattach.manage`（配额管理）、`cmspro.myattach.user_manage`（用户附件管理），相互独立 |
| 复用框架 | 统一附件表 `attachments`、`attachment.before_delete` / `attachment.after_delete` 钩子、用户组与前台用户体系、`ApiResponse` 统一响应 |
| 测试 | `Tests/` 下 45 个用例，`php artisan test app/Apps/CmsproMyattach/Tests` |

## 3. 目录结构

```
CmsproMyattach/
├── manifest.json                 # 应用声明（菜单/权限/依赖）
├── ServiceProvider.php           # 路由与视图注册
├── Install.php                   # 安装/卸载/升级（迁移兜底）
├── Routes/
│   ├── admin.php                 # 后台视图路由
│   ├── admin-api.php             # 后台 API 路由
│   ├── user.php                  # 用户端视图路由
│   └── user-api.php              # 用户端 API 路由
├── Http/Middleware/
│   ├── CheckManagePermission.php # 后台权限校验（支持按路由传入权限码）
│   └── ForceJsonResponse.php     # 强制 JSON 响应
├── Controllers/
│   ├── Admin/SettingController.php        # 附件配额页 + 配额 API
│   ├── Admin/UserAttachmentController.php # 用户附件页 + 用户用量/明细/删除/专属配额 API
│   └── User/AttachmentController.php      # 我的附件页 + 附件 API
├── Models/
│   ├── AttachmentQuota.php       # 用户组配额模型
│   └── UserQuota.php             # 用户专属配额模型
├── Services/QuotaService.php     # 三级配额解析、用量统计、系统汇总、用户维度分页
├── Migrations/                   # 建表迁移（幂等）
├── Views/
│   ├── Admin/settings/index.blade.php      # 附件配额页
│   ├── Admin/users/index.blade.php         # 用户附件（用户维度列表）
│   ├── Admin/users/attachments.blade.php   # 单用户附件明细
│   └── User/attachments/index.blade.php    # 用户端我的附件
├── Tests/                        # 应用测试
└── doc/                          # 特性清单 / 使用指南 / 扩展指南
```

## 4. 安装与验证

1. 后台「应用 → 应用市场」上传安装包并安装；
2. 安装自动创建两张配额表、注册后台与用户端菜单、注册两项权限；
3. 验证：`SHOW TABLES LIKE 'app_cmspro_myattach%'` 应返回两张表；左侧导航应出现「我的附件 → 附件配额」「我的附件 → 用户附件」。

## 5. 文档索引

| 文档 | 内容 |
|------|------|
| [doc/CmsPro-我的附件-使用指南.md](doc/CmsPro-我的附件-使用指南.md) | 安装、功能操作、配额逻辑、常见问题 |
| [doc/CmsPro-我的附件-特性清单.md](doc/CmsPro-我的附件-特性清单.md) | 框架特性覆盖与实现位置、接口清单、测试清单 |
| [doc/CmsPro-我的附件-扩展指南.md](doc/CmsPro-我的附件-扩展指南.md) | QuotaService 调用、上传前配额校验、钩子扩展 |

## 6. 版本历史

| 版本 | 日期 | 说明 |
|------|------|------|
| 1.0.0 | 2026-11-09 | 初始版本：用户端我的附件管理 + 后台用户组空间配额 |
| 1.1.0 | 2026-11-23 | 「附件空间配额」更名「附件配额」；新增「用户附件」菜单与用户维度治理页（用量总览、单用户附件明细与删除、用户专属配额）；新增用户专属配额表与 `cmspro.myattach.user_manage` 权限 |