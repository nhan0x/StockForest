<?php

namespace App\Modules\SharedKernel\Contracts;

interface ModuleDescriptor
{
    public function key(): string;

    /** @return list<string> */
    public function dependsOn(): array;

    /** @return class-string */
    public function serviceProvider(): string;

    /** @return class-string|null */
    public function filamentPlugin(): ?string;

    public function navigationGroup(): ?string;
}
