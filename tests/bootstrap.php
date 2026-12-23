<?php

declare(strict_types=1);

require __DIR__.'/../vendor/autoload.php';

// A chave nasce a cada execução: nenhuma chave de teste vai para arquivo versionado.
$key = 'base64:'.base64_encode(random_bytes(32));

putenv("APP_KEY={$key}");
$_ENV['APP_KEY'] = $key;
$_SERVER['APP_KEY'] = $key;
