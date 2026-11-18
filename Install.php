<?php

namespace App\Apps\CmsproMyattach;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class Install
{
    public function install(): void
    {
        $this->runMigrations();
    }

    public function uninstall(): void
    {
        $this->rollbackMigrations();
    }

    public function upgrade(string $fromVersion, string $toVersion): void
    {
        $this->runMigrations();
    }

    /**
     * 迁移兜底：Windows 等环境下系统自动迁移可能因路径解析失败未执行，
     * 直接 require 迁移文件调用 up() 确保表一定创建，并写入 migrations 表记录防止重复执行。
     */
    protected function runMigrations(): void
    {
        $migrationsPath = __DIR__.'/Migrations';
        $migrationFiles = glob($migrationsPath.'/*.php');

        foreach ($migrationFiles as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (method_exists($migration, 'up')) {
                try {
                    $migration->up();

                    DB::table('migrations')->insert([
                        'migration' => $migrationName,
                        'batch' => DB::table('migrations')->max('batch') + 1,
                    ]);
                } catch (\Throwable $e) {
                    Log::error('应用迁移执行失败', [
                        'app' => 'cmspro.myattach',
                        'file' => basename($file),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }

    /**
     * 卸载迁移回滚兜底：直接调用 down() 删除表并清理 migrations 表记录，
     * 避免系统 rollbackMigrations() 在 Windows 等环境下路径解析失败导致表残留。
     */
    protected function rollbackMigrations(): void
    {
        $migrationsPath = __DIR__.'/Migrations';
        $migrationFiles = glob($migrationsPath.'/*.php');

        foreach (array_reverse($migrationFiles) as $file) {
            $migrationName = pathinfo($file, PATHINFO_FILENAME);

            if (! DB::table('migrations')->where('migration', $migrationName)->exists()) {
                continue;
            }

            $migration = require $file;
            if (method_exists($migration, 'down')) {
                try {
                    $migration->down();

                    DB::table('migrations')->where('migration', $migrationName)->delete();
                } catch (\Throwable $e) {
                    Log::error('应用迁移回滚失败', [
                        'app' => 'cmspro.myattach',
                        'file' => basename($file),
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }
    }
}
