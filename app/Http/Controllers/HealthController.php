<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Bank\HealthCheck;
use Illuminate\Cache\RateLimiter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

final class HealthController extends Controller
{
    private const int PER_MINUTE = 30;

    /**
     * O limite conta em arquivo: o cache do sistema mora no banco de dados, que é justamente o que pode ter caído.
     */
    public function __invoke(Request $request, HealthCheck $health): JsonResponse
    {
        $limiter = new RateLimiter(Cache::store('file'));
        $key = "health:{$request->ip()}";

        if ($limiter->tooManyAttempts($key, self::PER_MINUTE)) {
            return response()->json(['status' => 'limite'], 429);
        }

        $limiter->hit($key);

        return $health->isHealthy()
            ? response()->json(['status' => 'ok'])
            : response()->json(['status' => 'falha'], 503);
    }
}
