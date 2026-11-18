<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_myattach_quotas')) {
            return;
        }

        Schema::create('app_cmspro_myattach_quotas', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('group_id')->default(0)->comment('用户组ID，关联user_groups表；0表示默认配额（未单独设置配额的用户组使用）');
            $table->unsignedInteger('quota_mb')->default(0)->comment('附件空间配额（MB），0表示不限空间');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用（预留扩展，当前配额记录始终生效）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('group_id', 'uk_group_id');
        });

        DB::statement("ALTER TABLE `app_cmspro_myattach_quotas` COMMENT '我的附件应用-用户组附件空间配额表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_myattach_quotas');
    }
};
