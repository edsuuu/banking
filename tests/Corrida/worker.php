<?php

declare(strict_types=1);

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';

$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $scenario, $index, $arguments] = $argv;

DB::connection()->getPdo();
echo "pronto\n";

// Se quem lançou morrer, a entrada fecha e este processo sai sozinho.
$startsAt = fgets(STDIN);

if ($startsAt === false) {
    exit(1);
}

usleep(max(0, (int) (((float) $startsAt - microtime(true)) * 1_000_000)));

echo json_encode($app->make($scenario)->run((int) $index, json_decode($arguments, true, flags: JSON_THROW_ON_ERROR)), JSON_THROW_ON_ERROR);
