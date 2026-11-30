<?php

namespace App\Modules\Fulfillment\Presentation\Http\Controllers;

use App\Modules\Fulfillment\Application\PrintSession\SubmitPrintSessionCommand;
use App\Modules\SharedKernel\Application\Port\CommandBus;
use App\Modules\SharedKernel\Domain\Exception\DomainException;
use App\Modules\SharedKernel\Domain\Exception\SharedError;
use App\Modules\SharedKernel\Domain\Time\BusinessDate;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class SkillSessionController
{
    private const IDEMPOTENCY_TTL_SECONDS = 86400;

    public function store(Request $request, CommandBus $bus): JsonResponse
    {
        $expectedToken = (string) config('sf.security.skill_api_token', '');
        $provided = (string) $request->bearerToken();

        if ($expectedToken === '' || ! hash_equals($expectedToken, $provided)) {
            return response()->json(['error' => 'unauthorized', 'message' => 'Invalid API token.'], 401);
        }

        $validated = $request->validate([
            'business_date' => ['required', 'date_format:Y-m-d'],
            'total_orders' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'lines' => ['required', 'array', 'min:1', 'max:500'],
            'lines.*.channel' => ['required', 'in:Shopee,TikTok,OffPlatform'],
            'lines.*.product_key' => ['required', 'string', 'regex:/^[a-z][a-z0-9_]{0,23}$/'],
            'lines.*.units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'lines.*.slip_code' => ['nullable', 'string', 'max:40'],
        ]);

        $idempotencyKey = trim((string) $request->header('Idempotency-Key', ''));
        $payloadHash = hash('sha256', (string) json_encode($validated, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        $cacheKey = $idempotencyKey !== '' ? 'sf:idempotency:skill:'.hash('sha256', $idempotencyKey) : null;

        if ($cacheKey !== null) {
            /** @var array{hash: string, data: array<string, mixed>}|null $existing */
            $existing = Cache::get($cacheKey);
            if ($existing !== null) {
                if ($existing['hash'] !== $payloadHash) {
                    return response()->json([
                        'error' => SharedError::IdempotencyConflict->value(),
                        'message' => 'Idempotency-Key đã được dùng cho một payload khác.',
                    ], 422);
                }

                return response()->json(['data' => $existing['data'], 'replayed' => true], 200);
            }
        }

        try {
            $result = $bus->dispatch(new SubmitPrintSessionCommand(
                businessDate: BusinessDate::fromString($validated['business_date']),
                lines: $validated['lines'],
                totalOrders: (int) ($validated['total_orders'] ?? 0),
                source: 'skill',
                actorName: 'Skill API',
            ));

            if ($cacheKey !== null) {
                Cache::put($cacheKey, ['hash' => $payloadHash, 'data' => $result], self::IDEMPOTENCY_TTL_SECONDS);
            }

            return response()->json(['data' => $result], 201);
        } catch (DomainException $e) {
            return response()->json([
                'error' => $e->errorCode->value(),
                'message' => $e->getMessage(),
            ], 422);
        }
    }
}
