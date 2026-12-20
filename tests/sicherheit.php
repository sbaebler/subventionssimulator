<?php
// Prüft die Sicherheits-Helfer aus includes/auth.php und das Verhalten der
// Drosselung ohne DB (fail open):
//   php tests/sicherheit.php

// Ausgabe puffern, sonst gelten die Header als gesendet und die Session startet nicht.
ob_start();

$configPath = __DIR__ . '/../config/config.php';
if (!file_exists($configPath)) {
    file_put_contents($configPath, "<?php\ndefine('DB_HOST','127.0.0.1:1');define('DB_NAME','x');define('DB_USER','x');"
        . "define('DB_PASS','x');define('DB_CHARSET','utf8mb4');define('APP_NAME','Testlauf');"
        . "define('APP_BASE_URL','http://localhost');define('APP_ENV','development');\n");
    register_shutdown_function(static fn() => @unlink(__DIR__ . '/../config/config.php'));
}

require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/drosselung.php';

$fehler = 0;
function pruefe(string $name, $ist, $soll): void {
    global $fehler;
    if ($ist === $soll) { echo "ok     $name\n"; return; }
    $fehler++;
    echo "FEHLER $name: " . var_export($ist, true) . ' statt ' . var_export($soll, true) . "\n";
}

// Ziel nach dem Login: erlaubte Pfade bleiben, alles andere wird «/».
$erlaubt = ['/', '/index.php', '/erfassen.php?id=3', '/simulieren.php?ansicht=jahr&x=%2F%2Fa', '/a/b#c'];
foreach ($erlaubt as $z) pruefe("Ziel erlaubt $z", auth_sicheres_ziel($z), $z);

$abgelehnt = [
    '//evil.example', '/\\evil.example', '/\\/evil.example', '\\\\evil.example',
    'https://evil.example', 'evil.example', '', "/\tevil", "/\n//evil", "/a\n", "/a\r\nSet-Cookie: x",
    '/ /evil', "/\x00", null,
];
foreach ($abgelehnt as $z) pruefe('Ziel abgelehnt ' . json_encode($z), auth_sicheres_ziel($z), '/');

// CSRF: Session ohne Cookie im CLI.
ini_set('session.save_path', sys_get_temp_dir());
$token = csrf_token();
pruefe('Token 64 Hex-Zeichen', (bool)preg_match('/^[0-9a-f]{64}$/', $token), true);
pruefe('Token stabil', csrf_token(), $token);
pruefe('Token gültig', csrf_gueltig($token), true);
pruefe('Token falsch', csrf_gueltig(str_repeat('0', 64)), false);
pruefe('Token leer', csrf_gueltig(''), false);
pruefe('Token fehlt', csrf_gueltig(null), false);
pruefe('Token als Array', csrf_gueltig([$token]), false);
pruefe('Feld enthält Token', str_contains(csrf_feld(), 'name="csrf" value="' . $token . '"'), true);
session_destroy();

// Drosselung ohne erreichbare DB: nie sperren, keine Exception.
pruefe('Drosselung fail open', drosselung_gesperrt('login', ['benutzer:x' => 1]), false);
drosselung_vermerken('login', ['benutzer:x']);
pruefe('Hash unabhängig von Gross/Klein', drosselung_hash('login', 'Benutzer:Dev '), drosselung_hash('login', 'benutzer:dev'));
pruefe('Hash je Art verschieden', drosselung_hash('login', 'a') !== drosselung_hash('reset', 'a'), true);

echo $fehler ? "\n$fehler Fehler\n" : "\nAlle Prüfungen bestanden\n";
exit($fehler ? 1 : 0);
