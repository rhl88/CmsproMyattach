<?php

namespace App\Apps\CmsproMyattach\Models;

use App\Models\BaseModel;

/**
 * 用户专属附件空间配额
 *
 * 与用户组配额（AttachmentQuota）共同构成三级配额体系：
 * 用户专属配额 > 用户组配额 > 默认配额 > 兜底值。
 */
class UserQuota extends BaseModel
{
    protected $table = 'app_cmspro_myattach_user_quotas';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    protected $fillable = [
        'user_id',
        'quota_mb',
        'status',
    ];

    protected $casts = [
        'user_id' => 'integer',
        'quota_mb' => 'integer',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}