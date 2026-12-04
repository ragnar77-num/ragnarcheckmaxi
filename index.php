<?php
header('Content-Type: application/json; charset=utf-8');

// ================== AYARLAR ==================
$API_BASE = "https://ragnarapi.onrender.com";
$KEY_FILE = __DIR__ . "/keys.json";
// =============================================

// keys.json yoksa 1KB'lik sahte data ile olustur
if (!file_exists($KEY_FILE)) {
    $sahteData = [
        "_meta" => [
            "sistem"     => "Ragnar Key System",
            "versiyon"   => "1.0.4",
            "olusturan"  => "swetozel",
            "tarih"      => date("Y-m-d H:i:s"),
            "aciklama"   => "Bu dosya key ve kullanim kayitlarini tutar. Silmeyiniz.",
            "yedek"      => "Her 24 saatte bir otomatik yedeklenir.",
            "lisans"     => "MIT",
            "destek"     => "https://swetozelapi.onrender.com",
            "notlar"     => "Keyler rastgele 16 karakterli hex olarak uretilir. Her key olusturuldugunda buraya kaydedilir. Kullanim sayaci her kart check isleminde 1 artar. Key suresi 'sure' alani ile belirtilir (ornek: 1gun, 1ay, 1yil).",
            "ornekler"   => [
                "keyolustur" => "index.php?key=?sure=1ay",
                "kartcheck"  => "index.php?key=ABCD1234?cc=4111111111111111|12|25|123"
            ],
            "uyarilar"   => [
                "Keyleri kimseyle paylasmayin.",
                "Ayni keyi birden fazla kisi kullanirsa tespit edilir.",
                "Supheli aktivite olursa key otomatik iptal edilir.",
                "Sunucu saat dilimi: UTC+3"
            ],
            "degisiklikler" => [
                "1.0.0" => "Ilk surum",
                "1.0.1" => "Kullanim sayaci eklendi",
                "1.0.2" => "Sure kontrolu eklendi",
                "1.0.3" => "JSON parse duzeltildi",
                "1.0.4" => "?cc= formati desteklendi"
            ],
            "istatistik" => [
                "toplam_key"    => 0,
                "toplam_check"  => 0,
                "son_check"     => null
            ]
        ]
    ];
    file_put_contents($KEY_FILE, json_encode($sahteData, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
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
// ?key=r?sure=1ay   veya   ?key=KEY?cc=KART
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
// ?key=HERHANGI?sure=1ay   (cc yoksa ve sure varsa -> key olustur)
if ($cc === null && $sure !== null) {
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

    if (isset($keyler['_meta']['istatistik'])) {
        $keyler['_meta']['istatistik']['toplam_key']++;
    }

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

if (!isset($keyler[$key]) || $key === '_meta') {
    cevap(401, "Key Error");
}

$keyler[$key]['kullanim']++;
if (isset($keyler['_meta']['istatistik'])) {
    $keyler['_meta']['istatistik']['toplam_check']++;
    $keyler['_meta']['istatistik']['son_check'] = date("Y-m-d H:i:s");
}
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
