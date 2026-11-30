<?php

namespace App\Modules\SharedKernel\Infrastructure\Bus;

use App\Modules\SharedKernel\Application\Port\Query;
use App\Modules\SharedKernel\Application\Port\QueryBus;
use Illuminate\Contracts\Container\Container;
use RuntimeException;

final class LaravelQueryBus implements QueryBus
{
    public function __construct(private readonly Container $container) {}

    public function ask(Query $query): mixed
    {
        $handlerClass = $query::class.'Handler';
        if (! class_exists($handlerClass)) {
            throw new RuntimeException('Query handler not found for '.$query::class);
        }

        $handler = $this->container->make($handlerClass);

        return $handler($query);
    }
}
