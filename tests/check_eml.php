<?php
declare(strict_types=1);

/** Mostra o que o CredX extrai de um .eml, sem gravar nada: php tests/check_eml.php arquivo.eml */
require __DIR__ . '/pagbank_bootstrap.php';

use App\Services\PagBank\PagBankEmailParser;
use App\Services\PagBank\PaymentNotificationValidator;

$file = $argv[1] ?? '';
if (!is_file($file)) {
    exit("Uso: php tests/check_eml.php arquivo.eml\n");
}
$message = EmlReader::read($file);
foreach (['completo' => $message, 'só texto' => ['html' => ''] + $message, 'só HTML' => ['text' => ''] + $message] as $name => $m) {
    echo "== {$name}\n", json_encode(PagBankEmailParser::parse($m), JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES), "\n";
}
$p = PagBankEmailParser::parse($message);
foreach (PaymentNotificationValidator::validate($p + ['auth_results' => $message['auth_results']], null, false)['checks'] as $c) {
    echo ($c['ok'] ? '[ok]    ' : '[falha] ') . $c['label'] . ': ' . $c['detail'] . "\n";
}
