<?php

namespace App\Modules\SharedKernel\Infrastructure;

use Illuminate\Support\ServiceProvider;

abstract class ModuleServiceProvider extends ServiceProvider
{
    abstract protected function moduleDir(): string;

    abstract protected function moduleKey(): string;

    public function boot(): void
    {
        $migrations = $this->moduleDir().'/Database/Migrations';
        if (is_dir($migrations)) {
            $this->loadMigrationsFrom($migrations);
        }

        $views = $this->moduleDir().'/Resources/views';
        if (is_dir($views)) {
            $this->loadViewsFrom($views, $this->moduleKey());
        }

        $lang = $this->moduleDir().'/Resources/lang';
        if (is_dir($lang)) {
            $this->loadTranslationsFrom($lang, $this->moduleKey());
        }
    }
}
