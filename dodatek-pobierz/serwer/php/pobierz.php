<?php
// Browser download of a torrent's finished files, used by "Download" in the Flood panel.
// The login is checked by Transmission itself, and only files Transmission lists are served.
declare(strict_types=1);
set_time_limit(0);

$rpc = getenv('POBIERZ_RPC') ?: 'http://127.0.0.1:9091/transmission/rpc';
const ROOT = '/mnt/hdd/torrent/';
const INTERNAL = '/pobierz-pliki/';

function fail(int $code, string $text): never {
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><meta charset="utf-8"><title>Download</title><p>', htmlspecialchars($text),
         '</p><p><a href="javascript:history.back()">Back to the panel</a></p>';
    exit;
}
function askLogin(): never {
    header('WWW-Authenticate: Basic realm="Transmission"');
    fail(401, 'Log in with the same details as for the Transmission panel.');
}
function disposition(string $name): void {
    $ascii = preg_replace('/[^A-Za-z0-9 ._()\[\]-]/', '_', $name);
    header("Content-Disposition: attachment; filename=\"$ascii\"; filename*=UTF-8''" . rawurlencode($name));
}

$auth = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
if (!preg_match('~^Basic [A-Za-z0-9+/=]+$~i', $auth)) askLogin();
if (!preg_match('~^/pobierz/([0-9a-f]{40})(/folder)?$~i', strtok($_SERVER['REQUEST_URI'], '?'), $m)) fail(404, 'Invalid address.');

$body = json_encode(['method' => 'torrent-get', 'arguments' => [
    'ids' => [strtolower($m[1])], 'fields' => ['name', 'downloadDir', 'files']]]);
$session = '';
for ($try = 0; ; $try++) {
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'content' => $body, 'timeout' => 20,
        'ignore_errors' => true, 'follow_location' => 0,
        'header' => "Authorization: $auth\r\nContent-Type: application/json\r\nX-Transmission-Session-Id: $session\r\n"]]);
    $fh = @fopen($rpc, 'r', false, $ctx);
    if (!$fh) fail(502, 'Transmission is not responding.');
    $headers = stream_get_meta_data($fh)['wrapper_data'];
    $answer = stream_get_contents($fh);
    $status = (int) substr($headers[0], 9, 3);
    if ($status === 409 && $try === 0) {
        foreach ($headers as $h) if (preg_match('/^X-Transmission-Session-Id:\s*(\S+)/i', $h, $s)) $session = $s[1];
        continue;
    }
    break;
}
if ($status === 401) askLogin();
$t = json_decode((string) $answer, true)['arguments']['torrents'][0] ?? null;
if ($status !== 200 || !$t) fail(404, 'Torrent not found.');

$files = [];
$skipped = false;
$unfinished = [];
foreach ($t['files'] as $f) {
    $p = realpath($t['downloadDir'] . '/' . $f['name']);
    if ($f['bytesCompleted'] < $f['length']) { $unfinished[(string) $p] = $skipped = true; continue; }
    if ($p === false || !str_starts_with($p, ROOT) || !is_file($p) || !is_readable($p) || filesize($p) !== $f['length']) { $skipped = true; continue; }
    $files[] = [$p, $f['name'], $f['length'], filemtime($p)];
}
$top = realpath($t['downloadDir'] . '/' . $t['name']);
$folder = isset($m[2]) && $top !== false && is_dir($top) && $top !== realpath($t['downloadDir']) && str_starts_with($top, ROOT);
if ($folder) {
    // Everything in the torrent's folder, also files that are not part of the torrent. Links are not followed.
    $files = [];
    $walk = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($top, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD);
    foreach ($walk as $p => $info) {
        if ($info->isLink()) continue;
        if (!$info->isFile() || !$info->isReadable() || isset($unfinished[$p]) || str_ends_with($p, '.part')) { $skipped = true; continue; }
        $files[] = [$p, $t['name'] . substr($p, strlen($top)), $info->getSize(), $info->getMTime()];
    }
    sort($files);
}
if (!$files) fail(409, 'This torrent has no fully downloaded files on the disk yet.');
header('Cache-Control: no-store');

if (!$folder && count($t['files']) === 1) {
    disposition(basename($files[0][1]));
    header('Content-Type: application/octet-stream');
    header('X-Accel-Redirect: ' . INTERNAL . implode('/', array_map('rawurlencode', explode('/', substr($files[0][0], strlen(ROOT))))));
    exit;
}

// Several files: one uncompressed ZIP64 archive, streamed without a temporary file.
$total = 98;
foreach ($files as [$p, $n, $size]) $total += $size + 50 + strlen($n) + 24 + 74 + strlen($n);
$partial = $skipped ? ' (incomplete)' : '';
disposition($t['name'] . $partial . '.zip');
header('Content-Type: application/zip');
header("Content-Length: $total");
header('X-Accel-Buffering: no');
while (ob_get_level()) ob_end_clean();
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;

$offset = 0;
$out = function (string $s) use (&$offset): void { echo $s; $offset += strlen($s); };
$central = '';
foreach ($files as [$p, $n, $size, $time]) {
    $d = getdate(max($time, 315619200));
    $dos = pack('vv', $d['hours'] << 11 | $d['minutes'] << 5 | $d['seconds'] >> 1, ($d['year'] - 1980) << 9 | $d['mon'] << 5 | $d['mday']);
    $start = $offset;
    $out("PK\3\4" . pack('vvv', 45, 0x0808, 0) . $dos . pack('VVVvv', 0, 0xffffffff, 0xffffffff, strlen($n), 20) . $n . pack('vvPP', 1, 16, $size, $size));
    $in = fopen($p, 'rb') ?: exit;
    $crc = hash_init('crc32b');
    for ($left = $size; $left > 0; $left -= strlen($chunk)) {
        $chunk = fread($in, min($left, 1 << 18));
        if ($chunk === false || $chunk === '') exit; // file changed: the browser reports a failed download
        hash_update($crc, $chunk);
        $out($chunk);
    }
    fclose($in);
    $crc = strrev(hash_final($crc, true));
    $out("PK\7\x08" . $crc . pack('PP', $size, $size));
    $central .= "PK\1\2" . pack('vvvv', 45, 45, 0x0808, 0) . $dos . $crc . pack('VVvvvvvVV', 0xffffffff, 0xffffffff, strlen($n), 28, 0, 0, 0, 0, 0xffffffff)
        . $n . pack('vvPPP', 1, 24, $size, $size, $start);
}
$cd = $offset;
$out($central);
$end = $offset;
$c = count($files);
$out("PK\6\6" . pack('PvvVVPPPP', 44, 45, 45, 0, 0, $c, $c, $end - $cd, $cd)
    . "PK\6\7" . pack('VPV', 0, $end, 1)
    . "PK\5\6" . pack('vvvvVVv', 0, 0, min($c, 0xffff), min($c, 0xffff), 0xffffffff, 0xffffffff, 0));
