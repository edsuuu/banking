<?php
// Protótipo descartável do motor novo: partida dobrada em centavos, trava por UPDATE condicional,
// chave de idempotência por índice único, lançamentos só acrescentam (gatilho).
//   php race_ledger.php sqlite 40
//   php race_ledger.php pgsql 40      (PostgreSQL em 127.0.0.1:4500, banco/usuário/senha "banking")
declare(strict_types=1);
require __DIR__.'/../app/vendor/autoload.php';

use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Database\Connection;
use Illuminate\Database\UniqueConstraintViolationException;

final class InsufficientFunds extends RuntimeException {}

$driver = $argv[1] ?? 'sqlite';
$processes = (int) ($argv[2] ?? 40);
$file = __DIR__.'/ledger.sqlite';

function connect(string $driver, string $file): Connection
{
    $capsule = new Capsule();
    $capsule->addConnection($driver === 'sqlite'
        ? ['driver' => 'sqlite', 'database' => $file, 'foreign_key_constraints' => true, 'busy_timeout' => 10000, 'journal_mode' => 'WAL', 'synchronous' => 'NORMAL', 'transaction_mode' => 'IMMEDIATE']
        : ['driver' => 'pgsql', 'host' => '127.0.0.1', 'port' => 4500, 'database' => 'banking', 'username' => 'banking', 'password' => 'banking']);
    return $capsule->getConnection();
}

/** @param array<int,int> $legs conta => centavos com sinal (crédito positivo, débito negativo) */
function post(Connection $db, string $key, string $kind, array $legs): string
{
    if (array_sum($legs) !== 0 || in_array(0, $legs, true)) {
        throw new LogicException('lançamento desbalanceado');
    }
    ksort($legs);
    $fingerprint = hash('sha256', $kind.json_encode($legs));
    try {
        $db->transaction(function () use ($db, $key, $kind, $legs, $fingerprint): void {
            $transactionId = $db->table('ledger_transactions')->insertGetId(['idempotency_key' => $key, 'kind' => $kind, 'fingerprint' => $fingerprint]);
            foreach ($legs as $accountId => $cents) {
                $affected = $db->update('UPDATE ledger_accounts SET balance_cents = balance_cents + ? WHERE id = ? AND (allow_negative = 1 OR balance_cents + ? >= 0)', [$cents, $accountId, $cents]);
                if ($affected !== 1) {
                    throw new InsufficientFunds();
                }
                $balance = (int) $db->table('ledger_accounts')->where('id', $accountId)->value('balance_cents');
                $db->table('ledger_entries')->insert(['ledger_transaction_id' => $transactionId, 'ledger_account_id' => $accountId, 'amount_cents' => $cents, 'balance_after_cents' => $balance]);
            }
        }, 5);
    } catch (UniqueConstraintViolationException) {
        $existing = $db->table('ledger_transactions')->where('idempotency_key', $key)->value('fingerprint');
        return $existing === $fingerprint ? 'repetida' : 'chave-com-outro-pedido';
    }
    return 'ok';
}

if ($driver === 'sqlite') { array_map('unlink', glob($file.'*')); touch($file); }
$db = connect($driver, $file);
foreach (['ledger_entries', 'ledger_transactions', 'ledger_accounts'] as $table) { $db->statement("DROP TABLE IF EXISTS $table"); }
$serial = $driver === 'sqlite' ? 'INTEGER PRIMARY KEY AUTOINCREMENT' : 'BIGSERIAL PRIMARY KEY';
$db->statement("CREATE TABLE ledger_accounts (id $serial, code VARCHAR(60) NOT NULL UNIQUE, allow_negative SMALLINT NOT NULL DEFAULT 0, balance_cents BIGINT NOT NULL DEFAULT 0, CHECK (allow_negative = 1 OR balance_cents >= 0))");
$db->statement("CREATE TABLE ledger_transactions (id $serial, idempotency_key VARCHAR(80) NOT NULL UNIQUE, kind VARCHAR(40) NOT NULL, fingerprint CHAR(64) NOT NULL)");
$db->statement("CREATE TABLE ledger_entries (id $serial, ledger_transaction_id BIGINT NOT NULL REFERENCES ledger_transactions(id), ledger_account_id BIGINT NOT NULL REFERENCES ledger_accounts(id), amount_cents BIGINT NOT NULL CHECK (amount_cents <> 0), balance_after_cents BIGINT NOT NULL)");
if ($driver === 'sqlite') {
    $db->statement("CREATE TRIGGER ledger_entries_no_update BEFORE UPDATE ON ledger_entries BEGIN SELECT RAISE(ABORT, 'ledger_entries so acrescenta'); END");
    $db->statement("CREATE TRIGGER ledger_entries_no_delete BEFORE DELETE ON ledger_entries BEGIN SELECT RAISE(ABORT, 'ledger_entries so acrescenta'); END");
} else {
    $db->statement("CREATE OR REPLACE FUNCTION ledger_append_only() RETURNS trigger AS \$\$ BEGIN RAISE EXCEPTION 'ledger_entries so acrescenta'; END; \$\$ LANGUAGE plpgsql");
    $db->statement("CREATE TRIGGER ledger_entries_append_only BEFORE UPDATE OR DELETE ON ledger_entries FOR EACH ROW EXECUTE FUNCTION ledger_append_only()");
}
// 1 = liquidação (pode ficar negativa); 2 = A (100,00); 3 = B; 4 = D (1000,00); 5 = E; 6..10 = anel (500,00 cada)
$db->table('ledger_accounts')->insert(['code' => 'settlement', 'allow_negative' => 1]);
foreach (['A', 'B', 'D', 'E', 'F', 'G', 'H', 'I', 'J'] as $code) { $db->table('ledger_accounts')->insert(['code' => $code]); }
$opening = [2 => 10000, 4 => 100000, 6 => 50000, 7 => 50000, 8 => 50000, 9 => 50000, 10 => 50000];
foreach ($opening as $accountId => $cents) { post($db, "abertura-$accountId", 'deposit', [1 => -$cents, $accountId => $cents]); }
$db->disconnect();

$startAt = microtime(true) + 1.5;
$resultFile = __DIR__."/race_ledger.$driver.result";
@unlink($resultFile);
$children = [];
$began = microtime(true);
for ($index = 0; $index < $processes; $index++) {
    $pid = pcntl_fork();
    if ($pid !== 0) { $children[] = $pid; continue; }
    $db = connect($driver, $file);
    $db->getPdo();
    mt_srand($index + 1);
    time_sleep_until($startAt);
    $lines = [];
    $attempt = function (string $label, callable $operation) use (&$lines): void {
        try { $lines[] = "$label:".$operation(); }
        catch (InsufficientFunds) { $lines[] = "$label:sem-saldo"; }
        catch (Throwable $exception) { $lines[] = "$label:ERRO ".substr(get_class($exception).' '.$exception->getMessage(), 0, 90); }
    };
    // 1) todos disputam os últimos R$ 100,00 de A
    $attempt('ultimo', fn () => post($db, "ultimo-$index", 'transfer', [2 => -10000, 3 => 10000]));
    // 2) metade repete a mesma chave; um quarto usa a mesma chave com outro valor
    $attempt('chave', fn () => $index % 4 === 3
        ? post($db, 'mesma-chave', 'transfer', [4 => -999, 5 => 999])
        : post($db, 'mesma-chave', 'transfer', [4 => -1000, 5 => 1000]));
    // 3) anel: 30 transferências aleatórias, nos dois sentidos, entre 5 contas
    for ($step = 0; $step < 30; $step++) {
        $from = mt_rand(6, 10);
        do { $to = mt_rand(6, 10); } while ($to === $from);
        $cents = mt_rand(1, 30000);
        $attempt('anel', fn () => post($db, "anel-$index-$step", 'transfer', [$from => -$cents, $to => $cents]));
    }
    file_put_contents($resultFile, implode("\n", $lines)."\n", FILE_APPEND | LOCK_EX);
    exit(0);
}
foreach ($children as $pid) { pcntl_waitpid($pid, $status); }
$elapsed = round(microtime(true) - $began - 1.5, 2);

$db = connect($driver, $file);
$counts = array_count_values(array_map(fn (string $line): string => preg_replace('/ERRO.*/', 'ERRO', $line), file($resultFile, FILE_IGNORE_NEW_LINES)));
ksort($counts);
foreach ($counts as $line => $count) { echo str_pad((string) $count, 6).$line."\n"; }
foreach (array_unique(preg_grep('/ERRO/', file($resultFile, FILE_IGNORE_NEW_LINES))) as $line) { echo "  $line\n"; }
$balance = fn (string $code): int => (int) $db->table('ledger_accounts')->where('code', $code)->value('balance_cents');
$checks = [
    'A zerou e B recebeu uma vez só' => $balance('A') === 0 && $balance('B') === 10000,
    'mesma chave aplicada uma vez' => $balance('D') === 99000 && $balance('E') === 1000 && $db->table('ledger_transactions')->where('idempotency_key', 'mesma-chave')->count() === 1,
    'anel conserva R$ 2.500,00' => (int) $db->table('ledger_accounts')->whereIn('code', ['F', 'G', 'H', 'I', 'J'])->sum('balance_cents') === 250000,
    'nenhuma conta de cliente negativa' => $db->table('ledger_accounts')->where('allow_negative', 0)->where('balance_cents', '<', 0)->count() === 0,
    'soma de todos os saldos = 0' => (int) $db->table('ledger_accounts')->sum('balance_cents') === 0,
    'todo lançamento fecha em zero' => count($db->select('SELECT ledger_transaction_id FROM ledger_entries GROUP BY ledger_transaction_id HAVING SUM(amount_cents) <> 0')) === 0,
    'saldo em cache = soma dos lançamentos' => count($db->select('SELECT a.id FROM ledger_accounts a LEFT JOIN ledger_entries e ON e.ledger_account_id = a.id GROUP BY a.id, a.balance_cents HAVING a.balance_cents <> COALESCE(SUM(e.amount_cents), 0)')) === 0,
    'saldo corrido da última linha = saldo em cache' => count($db->select('SELECT a.id FROM ledger_accounts a JOIN ledger_entries e ON e.id = (SELECT MAX(id) FROM ledger_entries WHERE ledger_account_id = a.id) WHERE e.balance_after_cents <> a.balance_cents')) === 0,
    'saldo corrido de cada linha = soma até ela' => count($db->select('SELECT e.id FROM ledger_entries e WHERE e.balance_after_cents <> (SELECT SUM(p.amount_cents) FROM ledger_entries p WHERE p.ledger_account_id = e.ledger_account_id AND p.id <= e.id)')) === 0,
];
try { $db->table('ledger_entries')->where('id', 1)->update(['amount_cents' => 1]); $checks['UPDATE em lançamento é recusado'] = false; }
catch (Throwable) { $checks['UPDATE em lançamento é recusado'] = true; }
try { $db->table('ledger_entries')->where('id', 1)->delete(); $checks['DELETE em lançamento é recusado'] = false; }
catch (Throwable) { $checks['DELETE em lançamento é recusado'] = true; }
try { $db->update('UPDATE ledger_accounts SET balance_cents = -1 WHERE code = ?', ['A']); $checks['CHECK recusa saldo negativo'] = false; }
catch (Throwable) { $checks['CHECK recusa saldo negativo'] = true; }
foreach ($checks as $label => $passed) { echo ($passed ? 'PASSOU  ' : 'FALHOU  ').$label."\n"; }
echo "lançamentos: ".$db->table('ledger_transactions')->count()." em {$elapsed}s com $processes processos ($driver)\n";
exit(in_array(false, $checks, true) ? 1 : 0);
