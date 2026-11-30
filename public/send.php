<?php
// Odeslání poptávky z kontaktního formuláře (úvodní stránka, sekce Kontakt).
//
// Formulář pošle data sem (POST), skript je ověří a odešle e-mail přes SMTP
// serveru Forpsi. Odpovídá JSONem {"ok": true|false}.
//
// Přístup k e-mailové schránce NENÍ v Gitu (repozitář je veřejný): je v souboru
// data/kontakt-config.php na Forpsi, vedle složky www/, z webu nedostupný.
// Vzor souboru: server/kontakt-config.example.php v repozitáři.
//
// Ochrana proti spamu: skryté pole "website" (vyplní ho jen robot), minimální
// doba vyplnění formuláře a nejvýš 5 poptávek za hodinu z jedné IP adresy.

declare(strict_types=1);

date_default_timezone_set('Europe/Prague');
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

const DATA_DIR = __DIR__ . '/../data';
const MAX_PER_HOUR = 5;
const MIN_FILL_MS = 3000;

function respond(int $status, bool $ok, string $error = ''): never
{
    http_response_code($status);
    echo json_encode($error === '' ? ['ok' => $ok] : ['ok' => $ok, 'error' => $error]);
    exit;
}

/** Text z formuláře: oříznutý, s omezenou délkou (v bajtech); jednořádkový bez zalomení. */
function field(string $name, int $maxBytes, bool $singleLine = true): ?string
{
    $value = trim((string) ($_POST[$name] ?? ''));
    $value = str_replace("\r\n", "\n", $value);
    if ($singleLine) {
        $value = str_replace(["\r", "\n"], ' ', $value);
    }
    return strlen($value) <= $maxBytes ? $value : null;
}

/** Odeslání zprávy přes SMTP s přihlášením (SSL na portu 465). */
function smtpSend(array $config, string $from, string $to, string $message): void
{
    $context = stream_context_create(['ssl' => [
        'verify_peer' => $config['smtp_verify_peer'] ?? true,
        'verify_peer_name' => $config['smtp_verify_peer'] ?? true,
    ]]);
    $address = 'ssl://' . $config['smtp_host'] . ':' . ($config['smtp_port'] ?? 465);
    $socket = @stream_socket_client($address, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $context);
    if (!$socket) {
        throw new RuntimeException("připojení k $address: $errstr ($errno)");
    }
    stream_set_timeout($socket, 15);

    $expect = function (array $codes, string $step) use ($socket): void {
        $response = '';
        while (($line = fgets($socket, 515)) !== false) {
            $response .= $line;
            if (strlen($line) < 4 || $line[3] !== '-') {
                break;
            }
        }
        if (!in_array((int) substr($response, 0, 3), $codes, true)) {
            throw new RuntimeException("SMTP $step: " . trim($response));
        }
    };
    $send = function (string $line, array $codes, string $step) use ($socket, $expect): void {
        fwrite($socket, $line . "\r\n");
        $expect($codes, $step);
    };

    try {
        $expect([220], 'pozdrav');
        $send('EHLO tri-grid.cz', [250], 'EHLO');
        $send('AUTH LOGIN', [334], 'AUTH');
        $send(base64_encode($config['smtp_user']), [334], 'jméno');
        $send(base64_encode($config['smtp_pass']), [235], 'heslo');
        $send("MAIL FROM:<$from>", [250], 'MAIL FROM');
        $send("RCPT TO:<$to>", [250, 251], 'RCPT TO');
        $send('DATA', [354], 'DATA');
        $send($message . "\r\n.", [250], 'odeslání');
        fwrite($socket, "QUIT\r\n");
    } finally {
        fclose($socket);
    }
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, false, 'method');
}

// Robot vyplnil skryté pole: tváříme se, že je odesláno, ale nic neposíláme.
if (trim((string) ($_POST['website'] ?? '')) !== '') {
    respond(200, true);
}
if ((int) ($_POST['elapsed'] ?? 0) < MIN_FILL_MS) {
    respond(400, false, 'too-fast');
}

$name = field('name', 200);
$email = field('email', 254);
$phone = field('phone', 60);
$division = field('division', 200);
$message = field('message', 10000, false);
$lang = field('lang', 5) === 'en' ? 'angličtina' : 'čeština';

if (!$name || !$message || $email === null || $phone === null || $division === null
    || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    respond(400, false, 'invalid');
}

$configFile = DATA_DIR . '/kontakt-config.php';
if (!is_file($configFile)) {
    error_log("send.php: chybí $configFile");
    respond(500, false, 'config');
}
$config = require $configFile;

// Limit poptávek z jedné IP (ukládá se jen otisk adresy, ne adresa sama).
$limitFile = DATA_DIR . '/kontakt-limit.json';
$ipHash = hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '') . '|tri-grid');
$now = time();
$log = is_file($limitFile) ? json_decode((string) @file_get_contents($limitFile), true) : [];
$log = array_values(array_filter(is_array($log) ? $log : [], fn ($e) => is_array($e) && $now - (int) ($e[1] ?? 0) < 3600));
$recent = count(array_filter($log, fn ($e) => ($e[0] ?? '') === $ipHash));
if ($recent >= MAX_PER_HOUR) {
    respond(429, false, 'rate-limit');
}

// Sestavení e-mailu (UTF-8, tělo v base64 kvůli češtině).
$encode = fn (string $text): string => '=?UTF-8?B?' . base64_encode($text) . '?=';
$from = $config['smtp_user'];
$to = $config['to'];
$subject = 'Nová poptávka z webu — ' . ($division !== '' ? $division : 'bez oblasti');
$body = implode("\n", [
    'Nová poptávka z webu tri-grid.cz',
    '',
    "Jméno: $name",
    "E-mail: $email",
    'Telefon: ' . ($phone !== '' ? $phone : '—'),
    'Oblast: ' . ($division !== '' ? $division : '—'),
    "Jazyk webu: $lang",
    '',
    'Zpráva:',
    $message,
    '',
    '—',
    'Odpovědí na tento e-mail napíšete přímo odesílateli.',
]);
$headers = [
    'Date: ' . date(DATE_RFC2822),
    'From: ' . $encode('Web Tri-Grid') . " <$from>",
    "To: <$to>",
    'Reply-To: ' . $encode($name) . " <$email>",
    'Subject: ' . $encode($subject),
    'Message-ID: <' . bin2hex(random_bytes(12)) . '@tri-grid.cz>',
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: base64',
];
$mail = implode("\r\n", $headers) . "\r\n\r\n" . rtrim(chunk_split(base64_encode(str_replace("\n", "\r\n", $body)), 76, "\r\n"));

try {
    smtpSend($config, $from, $to, $mail);
} catch (Throwable $e) {
    error_log('send.php: ' . $e->getMessage());
    respond(502, false, 'send');
}

$log[] = [$ipHash, $now];
@file_put_contents($limitFile, json_encode($log), LOCK_EX);

respond(200, true);
