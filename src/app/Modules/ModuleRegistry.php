<?php

namespace App\Modules;

use App\Modules\SharedKernel\Contracts\ModuleDescriptor;
use RuntimeException;

final class ModuleRegistry
{
    /** @var list<ModuleDescriptor>|null */
    private ?array $descriptors = null;

    /** @return list<ModuleDescriptor> */
    public function all(): array
    {
        if ($this->descriptors !== null) {
            return $this->descriptors;
        }

        /** @var list<class-string<ModuleDescriptor>> $classes */
        $classes = config('modules', []);
        $descriptors = [];
        $loaded = [];

        foreach ($classes as $class) {
            $descriptor = new $class;

            if (! $descriptor instanceof ModuleDescriptor) {
                throw new RuntimeException("{$class} must implement ".ModuleDescriptor::class);
            }

            foreach ($descriptor->dependsOn() as $dep) {
                if (! isset($loaded[$dep])) {
                    throw new RuntimeException("Module [{$descriptor->key()}] depends on [{$dep}] which is not registered before it.");
                }
            }

            $loaded[$descriptor->key()] = true;
            $descriptors[] = $descriptor;
        }

        return $this->descriptors = $descriptors;
    }

    /** @return list<string> */
    public function keys(): array
    {
        return array_map(static fn (ModuleDescriptor $d): string => $d->key(), $this->all());
    }
}
