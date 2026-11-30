<?php

namespace App\Modules\SharedKernel\Application\Port;

final readonly class AuditChange
{
    public function __construct(
        public string $field,
        public ?string $old,
        public ?string $new,
    ) {}
}
