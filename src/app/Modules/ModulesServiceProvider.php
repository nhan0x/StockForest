<?php

namespace App\Modules;

use Illuminate\Support\ServiceProvider;

final class ModulesServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $registry = new ModuleRegistry;
        $this->app->instance(ModuleRegistry::class, $registry);

        foreach ($registry->all() as $descriptor) {
            $this->app->register($descriptor->serviceProvider());
        }
    }
}
