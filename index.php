<?php
header('Content-Type: application/json; charset=utf-8');

// ================== AYARLAR ==================
$API_BASE = "https://ragnarapi.onrender.com";
$KEY_FILE = __DIR__ . "/keys.json";
// =============================================

if (!file_exists($KEY_FILE)) {
    file_put_contents($KEY_FILE, json_encode([], JSON_PRETTY_PRINT));
}

function keyleriYukle($file) {
    $d = json_decode(file_get_contents($file), true);
    return is_array($d) ? $d : [];
}

function keyleriKaydet($file, $data) {
    file_put_contents($file, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function cevap($durum, $message) {
    http_response_code($durum);
    echo json_encode([
        "Durum"   => $durum,
        "message" => $message
    ], JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

// ================== QUERY STRING PARSE ==================
// ?key=VALUE?cc=VALUE  veya  ?key=?sure=VALUE
$qs = $_SERVER['QUERY_STRING'] ?? '';
$qs = ltrim($qs, '?');

$params = [];
$parcalar = explode('?', $qs);
foreach ($parcalar as $p) {
    if (strpos($p, '=') !== false) {
        list($k, $v) = explode('=', $p, 2);
        $params[trim($k)] = trim($v);
    }
}

$key  = $params['key']  ?? null;
$cc   = $params['cc']   ?? null;
$sure = $params['sure'] ?? null;

// ================== KEY OLUSTUR ==================
// ?key=?sure=1ay
if ($key === '' && $sure !== null) {
    if ($sure === '') {
        cevap(400, "Sure bos olamaz");
    }

    $keyler = keyleriYukle($KEY_FILE);
    $yeniKey = strtoupper(bin2hex(random_bytes(8)));

    $keyler[$yeniKey] = [
        "sure"      => $sure,
        "olusturma" => date("Y-m-d H:i:s"),
        "kullanim"  => 0
    ];
    keyleriKaydet($KEY_FILE, $keyler);

    cevap(200, $yeniKey);
}

// ================== KART CHECK ==================
// ?key=KEY?cc=KART
if (!$key) {
    cevap(400, "Key gerekli");
}

if (!$cc) {
    cevap(400, "cc gerekli");
}

$keyler = keyleriYukle($KEY_FILE);

if (!isset($keyler[$key])) {
    cevap(401, "Key Error");
}

// Kullanim arttir
$keyler[$key]['kullanim']++;
keyleriKaydet($KEY_FILE, $keyler);

// API istegi
$url = $API_BASE . "?maxipuan?cc=" . urlencode($cc);

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_HTTPHEADER     => ["Accept: application/json"],
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($curlErr) {
    cevap(502, "API baglanti hatasi: $curlErr");
}

if ($httpCode !== 200) {
    cevap(502, "API yanit kodu: $httpCode");
}

$data = json_decode($response, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    cevap(502, "API gecersiz JSON");
}

$message = $data['message'] ?? ($data['Message'] ?? null);
if ($message === null) {
    cevap(502, "API'de message yok");
}

cevap(200, $message);
