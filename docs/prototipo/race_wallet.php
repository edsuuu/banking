<?php
// Protótipo descartável: o WalletService atual aguenta N processes transferindo o mesmo saldo?
// php race_wallet.php <processos>
declare(strict_types=1);

$appPath = __DIR__.'/../app';
$processes = (int) ($argv[1] ?? 20);

function boot(string $appPath): void
{
    require_once $appPath.'/vendor/autoload.php';
    $app = require $appPath.'/bootstrap/app.php';
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
}

boot($appPath);
Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--seed' => true, '--force' => true]);
$service = app(App\Services\Wallet\WalletService::class);
$business = App\Models\Business::query()->firstOrFail();
$other = App\Models\Business::query()->create(['trading_name' => 'Outra']);
$from = $service->getWallet($business);
$to = $service->getWallet($other);
$service->deposit($from, '100.00');
[$fromId, $toId] = [$from->id, $to->id];
Illuminate\Support\Facades\DB::disconnect();

$startAt = microtime(true) + 1.5;
$resultFile = __DIR__.'/race_wallet.result';
@unlink($resultFile);
$children = [];
for ($index = 0; $index < $processes; $index++) {
    $pid = pcntl_fork();
    if ($pid !== 0) { $children[] = $pid; continue; }
    Illuminate\Support\Facades\DB::reconnect();
    $service = app(App\Services\Wallet\WalletService::class);
    $from = App\Models\Wallet::query()->findOrFail($fromId);
    $to = App\Models\Wallet::query()->findOrFail($toId);
    time_sleep_until($startAt);
    try {
        $service->transfer($from, $to, '100.00');
        $line = 'ok';
    } catch (Throwable $exception) {
        $line = 'falhou: '.substr(class_basename($exception).' '.$exception->getMessage(), 0, 70);
    }
    file_put_contents($resultFile, $line."\n", FILE_APPEND | LOCK_EX);
    exit(0);
}
foreach ($children as $pid) { pcntl_waitpid($pid, $status); }

Illuminate\Support\Facades\DB::reconnect();
$from = App\Models\Wallet::query()->findOrFail($fromId);
$to = App\Models\Wallet::query()->findOrFail($toId);
$results = array_count_values(file($resultFile, FILE_IGNORE_NEW_LINES));
arsort($results);
foreach ($results as $line => $count) { echo str_pad((string) $count, 4).$line."\n"; }
echo 'saldo origem:  '.$from->calculateAvailableBalance()."\n";
echo 'saldo destino: '.$to->calculateAvailableBalance()."\n";
