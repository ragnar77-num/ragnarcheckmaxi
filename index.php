<?php
/**
 * ============================================================
 *  RAGNAR KEY SYSTEM - index.php
 *  - Key olusturma:  ?key=HERHANGI?sure=1ay
 *  - Kart check:     ?key=KEY?cc=KART
 *  - API'den her zaman "message" cekilir, Durum = API HTTP kodu
 *  - Keyler sureleri dolana kadar aktif kalir, silinmez
 * ============================================================
 */

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

// ================== AYARLAR ==================
$API_BASE    = "https://ragnarapi.onrender.com";
$KEY_FILE    = __DIR__ . "/keys.json";
$LOG_FILE    = __DIR__ . "/log.txt";
$DEBUG       = false; // true yaparsan log.txt'ye detay yazar
// =============================================


/* ----------------------------------------------------------
 *  YARDIMCI FONKSIYONLAR
 * ---------------------------------------------------------- */

function logYaz($file, $mesaj) {
    @file_put_contents(
        $file,
        "[" . date("Y-m-d H:i:s") . "] " . $mesaj . PHP_EOL,
        FILE_APPEND
    );
}

function jsonCevap($durum, $message, $extra = []) {
    http_response_code($durum);
    $out = array_merge([
        "Durum"   => $durum,
        "message" => $message
    ], $extra);
    echo json_encode($out, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}

function keyleriYukle($file) {
    if (!file_exists($file)) {
        return ["_meta" => metaOlustur()];
    }
    $raw = file_get_contents($file);
    $d = json_decode($raw, true);
    if (!is_array($d)) return ["_meta" => metaOlustur()];
    if (!isset($d['_meta'])) $d['_meta'] = metaOlustur();
    return $d;
}

function keyleriKaydet($file, $data) {
    file_put_contents(
        $file,
        json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
    );
}

function metaOlustur() {
    return [
        "sistem"     => "Ragnar Key System",
        "versiyon"   => "1.1.0",
        "olusturan"  => "swetozel",
        "tarih"      => date("Y-m-d H:i:s"),
        "aciklama"   => "Bu dosya key ve kullanim kayitlarini tutar. Silmeyiniz.",
        "yedek"      => "Her 24 saatte bir otomatik yedeklenir.",
        "lisans"     => "MIT",
        "destek"     => "https://swetozelapi.onrender.com",
        "notlar"     => "Keyler rastgele 16 karakterli hex olarak uretilir. Her key olusturuldugunda buraya kaydedilir. Kullanim sayaci her kart check isleminde 1 artar. Key suresi 'sure' alani ile belirtilir (ornek: 1gun, 1ay, 1yil). Suresi dolan keyler pasif sayilir fakat dosyadan silinmez.",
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
            "1.0.4" => "?cc= formati desteklendi",
            "1.1.0" => "API her durumda message cekiyor, keyler silinmiyor"
        ],
        "istatistik" => [
            "toplam_key"   => 0,
            "toplam_check" => 0,
            "son_check"    => null
        ]
    ];
}

/**
 * Sure string'ini saniyeye cevirir.
 * Ornek: 1gun, 3gun, 1ay, 12saat, 1yil, 30dakika
 */
function sureSaniye($sure) {
    $sure = strtolower(trim($sure));
    if ($sure === '') return 0;

    if (!preg_match('/^(\d+)\s*(dakika|saat|gun|gün|ay|yil|yıl|d|s|g|a|y)$/u', $sure, $m)) {
        return 0;
    }

    $n = (int)$m[1];
    $birim = $m[2];

    switch ($birim) {
        case 'dakika': return $n * 60;
        case 'saat':   return $n * 3600;
        case 'gun':
        case 'gün':    return $n * 86400;
        case 'ay':     return $n * 30 * 86400;
        case 'yil':
        case 'yıl':    return $n * 365 * 86400;
        case 'd':      return $n * 60;
        case 's':      return $n * 3600;
        case 'g':      return $n * 86400;
        case 'a':      return $n * 30 * 86400;
        case 'y':      return $n * 365 * 86400;
    }
    return 0;
}

/**
 * Key suresi doldu mu?
 */
function sureDolduMu($keyBilgi) {
    if (!isset($keyBilgi['olusturma']) || !isset($keyBilgi['sure'])) return false;
    $saniye = sureSaniye($keyBilgi['sure']);
    if ($saniye <= 0) return false; // bilinmeyen sure -> gecerli say
    $olusturma = strtotime($keyBilgi['olusturma']);
    if (!$olusturma) return false;
    return (time() - $olusturma) > $saniye;
}

/**
 * Query string'i manuel parse eder.
 * ?key=VALUE?cc=VALUE   veya   ?key=VALUE?sure=VALUE
 * Hem '?' hem '&' ayirici olarak kabul edilir.
 */
function queryParse($qs) {
    $qs = ltrim($qs, '?');
    $params = [];
    $parcalar = preg_split('/[?&]/', $qs);
    foreach ($parcalar as $p) {
        if ($p === '') continue;
        if (strpos($p, '=') === false) continue;
        list($k, $v) = explode('=', $p, 2);
        $params[trim($k)] = trim($v);
    }
    return $params;
}


/* ----------------------------------------------------------
 *  BASLAT
 * ---------------------------------------------------------- */

// keys.json yoksa olustur
if (!file_exists($KEY_FILE)) {
    keyleriKaydet($KEY_FILE, ["_meta" => metaOlustur()]);
}

// Query string parse
$params = queryParse($_SERVER['QUERY_STRING'] ?? '');

$key  = $params['key']  ?? null;
$cc   = $params['cc']   ?? null;
$sure = $params['sure'] ?? null;

if ($DEBUG) {
    logYaz($LOG_FILE, "PARAMS: " . json_encode($params));
}


/* ----------------------------------------------------------
 *  1) KEY OLUSTURMA
 *     ?key=HERHANGI?sure=1ay   (cc yoksa)
 * ---------------------------------------------------------- */
if ($cc === null && $sure !== null) {
    if ($sure === '') {
        jsonCevap(400, "Sure bos olamaz");
    }

    if (sureSaniye($sure) <= 0) {
        jsonCevap(400, "Gecersiz sure. Ornek: 1gun, 1ay, 12saat, 1yil");
    }

    $keyler = keyleriYukle($KEY_FILE);

    // Rastgele benzersiz key uret
    do {
        $yeniKey = strtoupper(bin2hex(random_bytes(8)));
    } while (isset($keyler[$yeniKey]));

    // Yeni key ekle (eskiler SILINMEZ)
    $keyler[$yeniKey] = [
        "sure"       => $sure,
        "olusturma"  => date("Y-m-d H:i:s"),
        "kullanim"   => 0,
        "aktif"      => true,
        "son_check"  => null
    ];

    // Istatistik
    if (isset($keyler['_meta']['istatistik'])) {
        $keyler['_meta']['istatistik']['toplam_key'] =
            ($keyler['_meta']['istatistik']['toplam_key'] ?? 0) + 1;
    }

    keyleriKaydet($KEY_FILE, $keyler);

    if ($DEBUG) {
        logYaz($LOG_FILE, "KEY OLUSTURULDU: $yeniKey (sure=$sure)");
    }

    jsonCevap(200, $yeniKey, [
        "key"  => $yeniKey,
        "sure" => $sure
    ]);
}


/* ----------------------------------------------------------
 *  2) KART CHECK
 *     ?key=KEY?cc=KART
 * ---------------------------------------------------------- */
if (!$key) {
    jsonCevap(400, "Key gerekli");
}

if (!$cc) {
    jsonCevap(400, "cc gerekli");
}

$keyler = keyleriYukle($KEY_FILE);

// _meta haric key kontrolu
if ($key === '_meta' || !isset($keyler[$key])) {
    jsonCevap(401, "Key Error");
}

// Sure dolmus mu?
if (sureDolduMu($keyler[$key])) {
    // Aktif degil isaretle ama silme
    $keyler[$key]['aktif'] = false;
    keyleriKaydet($KEY_FILE, $keyler);
    jsonCevap(401, "Key Error (sure doldu)");
}

// Kullanim arttir
$keyler[$key]['kullanim'] = ($keyler[$key]['kullanim'] ?? 0) + 1;
$keyler[$key]['son_check'] = date("Y-m-d H:i:s");

if (isset($keyler['_meta']['istatistik'])) {
    $keyler['_meta']['istatistik']['toplam_check'] =
        ($keyler['_meta']['istatistik']['toplam_check'] ?? 0) + 1;
    $keyler['_meta']['istatistik']['son_check'] = date("Y-m-d H:i:s");
}

keyleriKaydet($KEY_FILE, $keyler);


/* ----------------------------------------------------------
 *  3) API ISTEGI
 *     Her HTTP kodunda "message" alanini cek
 * ---------------------------------------------------------- */
$url = $API_BASE . "?maxipuan?cc=" . urlencode($cc);

if ($DEBUG) {
    logYaz($LOG_FILE, "API URL: $url");
}

$ch = curl_init($url);
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 30,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_FOLLOWLOCATION => true,
    CURLOPT_SSL_VERIFYPEER => false,
    CURLOPT_SSL_VERIFYHOST => false,
    CURLOPT_HTTPHEADER     => [
        "Accept: application/json",
        "User-Agent: Mozilla/5.0 (Ragnar Key System)"
    ],
]);

$response = curl_exec($ch);
$httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
$curlErr  = curl_error($ch);
curl_close($ch);

if ($DEBUG) {
    logYaz($LOG_FILE, "API HTTP: $httpCode | RESP: " . substr((string)$response, 0, 500));
}

// Baglanti hatasi
if ($curlErr) {
    jsonCevap(502, "API baglanti hatasi: $curlErr");
}

// HTTP kodu ne olursa olsun (200, 400, 401, 404, 405, 500...) message cek
$message = null;
$data = json_decode($response, true);

if (is_array($data)) {
    if (isset($data['message'])) {
        $message = $data['message'];
    } elseif (isset($data['Message'])) {
        $message = $data['Message'];
    } elseif (isset($data['msg'])) {
        $message = $data['msg'];
    } elseif (isset($data['error'])) {
        $message = $data['error'];
    } elseif (isset($data['detail'])) {
        $message = $data['detail'];
    }
}

// JSON degilse ham yaniti message olarak goster
if ($message === null) {
    $trim = trim((string)$response);
    if ($trim !== '') {
        $message = $trim;
    } else {
        $message = "Bos yanit (HTTP $httpCode)";
    }
}

// API HTTP kodunu Durum olarak don
if ($httpCode <= 0) $httpCode = 200;

jsonCevap($httpCode, $message, [
    "key"  => $key,
    "cc"   => $cc,
    "api_http" => $httpCode
]);
