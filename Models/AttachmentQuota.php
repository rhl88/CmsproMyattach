<?php

namespace App\Apps\CmsproMyattach\Models;

use App\Models\BaseModel;

class AttachmentQuota extends BaseModel
{
    protected $table = 'app_cmspro_myattach_quotas';

    public const CREATED_AT = 'create_time';

    public const UPDATED_AT = 'update_time';

    /** group_id 为 0 表示「默认配额」记录 */
    public const GROUP_DEFAULT = 0;

    protected $fillable = [
        'group_id',
        'quota_mb',
        'status',
    ];

    protected $casts = [
        'group_id' => 'integer',
        'quota_mb' => 'integer',
        'status' => 'integer',
        'create_time' => 'datetime:Y-m-d H:i:s',
        'update_time' => 'datetime:Y-m-d H:i:s',
    ];
}
