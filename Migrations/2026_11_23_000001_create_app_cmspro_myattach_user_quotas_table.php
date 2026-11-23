<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('app_cmspro_myattach_user_quotas')) {
            return;
        }

        Schema::create('app_cmspro_myattach_user_quotas', function (Blueprint $table) {
            $table->bigIncrements('id')->comment('主键ID');
            $table->unsignedBigInteger('user_id')->default(0)->comment('前台用户ID，关联users表');
            $table->unsignedInteger('quota_mb')->default(0)->comment('该用户的专属附件空间配额（MB），0表示不限空间');
            $table->unsignedTinyInteger('status')->default(1)->comment('状态：0-禁用 1-启用（预留扩展，当前记录始终生效）');
            $table->timestamp('create_time')->nullable()->comment('创建时间');
            $table->timestamp('update_time')->nullable()->comment('更新时间');

            $table->unique('user_id', 'uk_user_id');
        });

        DB::statement("ALTER TABLE `app_cmspro_myattach_user_quotas` COMMENT '我的附件应用-用户专属附件空间配额表'");
    }

    public function down(): void
    {
        Schema::dropIfExists('app_cmspro_myattach_user_quotas');
    }
};