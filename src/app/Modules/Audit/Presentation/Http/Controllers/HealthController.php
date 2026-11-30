<?php

namespace App\Modules\Audit\Presentation\Http\Controllers;

use App\Modules\SharedKernel\Application\Port\CacheStore;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

final class HealthController
{
    public function live(): JsonResponse
    {
        return response()->json(['status' => 'ok']);
    }

    public function ready(CacheStore $cacheStore): JsonResponse
    {
        $checks = [];
        $allOk = true;

        try {
            DB::select('SELECT 1');
            $checks['database'] = ['status' => 'ok', 'driver' => DB::getDriverName()];
        } catch (Throwable) {
            $checks['database'] = ['status' => 'fail'];
            $allOk = false;
        }

        try {
            $probeKey = 'sf:health:probe';
            Cache::put($probeKey, 'ok', 10);
            $val = Cache::get($probeKey);
            $checks['cache'] = ['status' => $val === 'ok' ? 'ok' : 'fail', 'driver' => $cacheStore->driverName()];
            if ($val !== 'ok') {
                $allOk = false;
            }
        } catch (Throwable) {
            $checks['cache'] = ['status' => 'fail', 'driver' => $cacheStore->driverName()];
            $allOk = false;
        }

        return response()->json([
            'status' => $allOk ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $allOk ? 200 : 503);
    }
}
