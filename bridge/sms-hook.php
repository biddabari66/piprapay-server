<?php
/*
 * SMS bridge for PipraPay v3.
 * The official PipraPay Companion app is no longer on Google Play. This endpoint lets any
 * "SMS to URL" forwarder app (for example "SMS Forwarder" by bogkonstantin, open source) send
 * bKash / Nagad / Rocket payment SMS to PipraPay, using the same companion protocol.
 *
 * Forwarder settings:
 *   URL:     https://<your-piprapay>/sms-hook
 *   Method:  POST, JSON body {"from":"%from%","text":"%text%","sentStamp":%sentStamp%,"sim":"%sim%"}
 *   Code:    https://<your-piprapay>/sms-hook?code=<one-time code from PipraPay > Devices > Connect Device>
 *            (or header X-PP-Code, or "code" in the JSON body)
 * The code is exchanged for a device token on first use and kept in a private folder.
 */
header('Content-Type: application/json');

function out($code, $arr) { http_response_code($code); echo json_encode($arr); exit; }

if ($_SERVER['REQUEST_METHOD'] !== 'POST') out(405, ['status' => 'false', 'message' => 'POST only']);

// the code may come as a header, as ?code= in the URL (easiest to set in forwarder apps), or as "code" in the JSON body
$codeOk = fn($c) => $c !== '' && strlen($c) <= 128 && preg_match('/^[A-Za-z0-9_-]+$/', $c);
$code = '';
foreach ([$_GET['code'] ?? '', $_SERVER['HTTP_X_PP_CODE'] ?? ''] as $c) { $c = trim((string)$c); if ($codeOk($c)) { $code = $c; break; } }
$raw = file_get_contents('php://input', false, null, 0, 16384);
$in = json_decode($raw, true);
if (!is_array($in)) out(400, ['status' => 'false', 'message' => 'Body must be JSON']);
if ($code === '') $code = trim((string)($in['code'] ?? ''));
if (!$codeOk($code)) {
    out(401, ['status' => 'false', 'message' => 'Missing or invalid code: add ?code=<Devices > Connect Device code> to the URL']);
}

$from = (string)($in['from'] ?? $in['sender'] ?? '');
$text = (string)($in['text'] ?? $in['message'] ?? '');
if ($from === '' || $text === '') out(400, ['status' => 'false', 'message' => 'from and text are required']);

$dir = '/var/www/html/pp-content/sms-bridge';
if (!is_dir($dir)) { @mkdir($dir, 0700, true); }
if (!file_exists("$dir/.htaccess")) { @file_put_contents("$dir/.htaccess", "Require all denied\n"); }
$stateFile = "$dir/state.json";
$key = hash('sha256', $code);

function local_post($fields) {
    $port = getenv('PORT') ?: '80';
    $ch = curl_init("http://127.0.0.1:$port/");
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => ['Host: ' . ($_SERVER['HTTP_HOST'] ?? 'localhost'), 'X-Forwarded-Proto: https'],
    ]);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode((string)$res, true);
}

$fp = fopen($stateFile, 'c+');
flock($fp, LOCK_EX);
$state = json_decode(stream_get_contents($fp) ?: '{}', true) ?: [];
$token = $state[$key] ?? '';

if ($token === '') {
    $login = local_post([
        'action-companion' => 'login',
        'onetimepassword' => $code,
        'name' => 'SMS Forwarder',
        'model' => substr((string)($in['device'] ?? 'Android'), 0, 60),
        'android_level' => '',
        'app_version' => 'sms-bridge-1',
    ]);
    if (($login['status'] ?? '') !== 'true' || empty($login['token'])) {
        flock($fp, LOCK_UN); fclose($fp);
        out(401, ['status' => 'false', 'message' => 'Code not accepted. Make a new one in Devices > Connect Device.']);
    }
    $token = $login['token'];
    $state[$key] = $token;
    ftruncate($fp, 0); rewind($fp); fwrite($fp, json_encode($state));
}
flock($fp, LOCK_UN); fclose($fp);

$stamp = $in['sentStamp'] ?? $in['receivedStamp'] ?? $in['timestamp'] ?? round(microtime(true) * 1000);
$sim = preg_replace('/\D/', '', (string)($in['sim'] ?? $in['simSlot'] ?? '1')) ?: '1';

$res = local_post([
    'action-companion' => 'sms-transmit-bulk',
    'token' => $token,
    'sms_list' => json_encode([[
        'id' => substr(hash('sha1', $from . $text . $stamp), 0, 16),
        'sender' => $from,
        'message' => $text,
        'simSlot' => $sim,
        'timestamp' => (string)$stamp,
    ]]),
]);

out(200, is_array($res) ? $res : ['status' => 'false', 'message' => 'PipraPay did not answer']);
