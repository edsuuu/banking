<?php

declare(strict_types=1);

namespace Tests\Corrida\Scenarios\Auth;

use App\Models\User;
use Illuminate\Cache\RateLimiter as DatabaseRateLimiter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Corrida\Scenario;

/**
 * O cache da suíte mora na memória de cada processo; aqui contador e trava vão para o banco, como na aplicação.
 */
final class ConfirmIdentity implements Scenario
{
    /**
     * @param  array{user_id: int}  $arguments
     * @return array{outcome: string}
     */
    public function run(int $index, array $arguments): array
    {
        $limit = RateLimiter::limiter('identity') ?? throw new HttpException(500);
        Cache::setDefaultDriver('database');
        RateLimiter::swap(new DatabaseRateLimiter(Cache::store()));
        $request = new Request;
        $request->setUserResolver(fn (): User => User::query()->findOrFail($arguments['user_id']));

        try {
            $limit($request);
        } catch (HttpException $exception) {
            return ['outcome' => (string) $exception->getStatusCode()];
        }

        return ['outcome' => 'passou'];
    }
}
