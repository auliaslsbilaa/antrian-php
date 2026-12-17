<?php
const REGION_LEVELS = ['province'=>'provinces','regency'=>'regencies','district'=>'districts','village'=>'villages'];
const REGION_CACHE = __DIR__ . '/../storage/cache/wilayah/v2';
const REGION_URL = 'https://www.emsifa.com/api-wilayah-indonesia/v2/';

function regionCode(string $id, int $depth): bool {
    if (!$depth) return $id === '';
    $parts = explode('.', $id);
    if (count($parts) !== $depth || $depth > 4) return false;
    foreach ($parts as $i=>$part) {
        if (strlen($part) !== ($i === 3 ? 4 : 2) || !ctype_digit($part)) return false;
    }
    return true;
}

function regionDepth(string $level, string $parent): int {
    $index = array_search($level, array_values(REGION_LEVELS), true);
    if ($index === false || !regionCode($parent, $index)) {
        throw new InvalidArgumentException('Parameter wilayah tidak valid.');
    }
    return $index + 1;
}

function regionRows(mixed $rows, string $level, string $parent): array {
    $depth = regionDepth($level, $parent);
    if (!is_array($rows) || !$rows || !array_is_list($rows)) throw new UnexpectedValueException('Daftar kosong/tidak valid');
    $items = [];
    foreach ($rows as $row) {
        $id = $row['id'] ?? null;
        $name = $row['name'] ?? null;
        if (!is_string($id) || !regionCode($id, $depth) || ($parent !== '' && !str_starts_with($id, "$parent."))
            || isset($items[$id]) || !is_string($name) || trim($name) === '' || mb_strlen($name) > 150) {
            throw new UnexpectedValueException("Baris/induk/duplikat tidak valid pada $level/$parent: " . json_encode($id));
        }
        $items[$id] = ['id'=>$id, 'name'=>$name];
    }
    return array_values($items);
}

function regionParse(string $json, string $level, string $parent = '', ?string $version = null): array {
    $body = json_decode($json, true, 32, JSON_THROW_ON_ERROR);
    $depth = $level === 'stats' ? 0 : regionDepth($level, $parent);
    $date = $body['meta']['updated_at'] ?? null;
    if (($body['meta']['level'] ?? null) !== $depth || !is_string($date) || !preg_match('/^\d{4}-\d\d-\d\d$/D', $date)
        || ($version !== null && $version !== $date)) throw new UnexpectedValueException("Meta tidak sesuai $level/$parent");
    if ($depth) return regionRows($body['data'] ?? null, $level, $parent);
    $counts = [];
    foreach (REGION_LEVELS as $key) {
        $n = $body['data']['total_'.$key] ?? null;
        if (!is_int($n) || $n < 1) throw new UnexpectedValueException("Statistik $key tidak valid");
        $counts[$key] = $n;
    }
    return ['version'=>$date, 'counts'=>$counts];
}

// Gunakan CA Laragon hanya saat php.ini menunjuk berkas yang tidak ada.
function regionFetch(string $url, ?string $destination = null): string {
    if (!function_exists('curl_init')) throw new RuntimeException('Ekstensi curl tidak tersedia');
    for ($attempt=1; $attempt<=3; $attempt++) {
        $ch = curl_init($url);
        $options = [CURLOPT_CONNECTTIMEOUT=>($destination ? 10 : 3), CURLOPT_TIMEOUT=>($destination ? 600 : 7),
            CURLOPT_USERAGENT=>'antrian-php-wilayah/2', CURLOPT_SSL_VERIFYPEER=>true, CURLOPT_SSL_VERIFYHOST=>2,
            CURLOPT_MAXFILESIZE=>($destination ? 536870912 : 2097152)];
        $ca = ini_get('curl.cainfo');
        $local = dirname((string)php_ini_loaded_file(), 4) . '/etc/ssl/cacert.pem';
        if ($ca && !is_readable($ca) && is_readable($local)) $options[CURLOPT_CAINFO] = $local;
        if ($destination) {
            $stream = @fopen($destination, 'wb');
            if (!$stream) throw new RuntimeException("Gagal menulis $destination");
            $options[CURLOPT_FILE] = $stream;
        } else {
            $options[CURLOPT_RETURNTRANSFER] = true;
        }
        curl_setopt_array($ch, $options);
        $result = curl_exec($ch);
        $http = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $errno = curl_errno($ch);
        $error = curl_error($ch);
        if ($destination) fclose($stream);
        if ($result !== false && $http === 200) return (string)$result;
        error_log("Wilayah $url percobaan $attempt HTTP $http curl $errno $error");
        if ($http === 404) throw new OutOfBoundsException('Wilayah tidak ditemukan.');
        if ($attempt === 3 || (!in_array($errno,[6,7,18,28,52,55,56],true) && $http < 500 && !in_array($http,[429,408],true))) break;
        usleep(250000 * (2 ** ($attempt - 1)));
    }
    throw new RuntimeException('Unduhan wilayah gagal.');
}

function regionWrite(string $path, string $bytes): void {
    $dir = dirname($path);
    if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) throw new RuntimeException("Tidak dapat membuat $dir");
    $temp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
    if (@file_put_contents($temp, $bytes) !== strlen($bytes) || !@rename($temp, $path)) {
        @unlink($temp);
        throw new RuntimeException("Gagal menulis cache $path");
    }
}

function regionRead(string $file, ?string $digest = null): array {
    $bytes = @file_get_contents($file);
    if ($bytes === false || ($digest !== null && hash('sha256',$bytes) !== $digest)) {
        throw new UnexpectedValueException("Cache hilang/rusak $file");
    }
    $data = json_decode($bytes, true, 32, JSON_THROW_ON_ERROR);
    if (!is_array($data)) throw new UnexpectedValueException("Isi cache tidak valid $file");
    return $data;
}

function regionBlock(string $dir, array $meta, string $key): array {
    $sha = $meta['files'][$key] ?? null;
    if (!is_string($sha) || !preg_match('/^[a-f0-9]{64}$/D',$sha)) throw new UnexpectedValueException("Indeks tidak valid $key");
    return regionRead("$dir/$key-$sha.json", $sha);
}

function regionLookup(string $level, string $parent, string $dir, ?callable $fetch): array {
    regionDepth($level, $parent);
    try {
        $meta = regionRead("$dir/metadata.json");
        $key = $parent === '' ? 'provinces' : substr($parent,0,2);
        if ($key !== 'provinces' && !isset($meta['files'][$key]) && isset($meta['files']['provinces'])) {
            $provinces = regionRows(regionBlock($dir,$meta,'provinces'), 'provinces','');
            if (!in_array($key,array_column($provinces,'id'),true)) throw new OutOfBoundsException();
        }
        $block = regionBlock($dir,$meta,$key);
        if ($parent !== '' && !isset($block[$parent])) throw new OutOfBoundsException();
        return regionRows($parent === '' ? $block : $block[$parent], $level, $parent);
    } catch (OutOfBoundsException $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log("Wilayah cache $level/$parent: ".$e->getMessage());
    }
    // Jangan pakai hasil perbaikan dari snapshot yang lain.
    $revision = $meta['commit'] ?? '';
    $revision = is_string($revision) && preg_match('/^[a-f0-9]{40}$/D',$revision) ? $revision : 'unversioned';
    $file = "$dir/fallback/$revision-$level-$parent.json";
    try {
        if (is_file($file)) return regionParse((string)@file_get_contents($file), $level, $parent);
    } catch (Throwable $e) {
        error_log("Wilayah fallback $level/$parent: ".$e->getMessage());
    }
    if ($fetch === null) throw new RuntimeException('Data wilayah lokal belum tersedia.');
    try {
        $path = $level . ($parent === '' ? '' : "/$parent") . '.json';
        $json = $fetch(REGION_URL.$path);
        $items = regionParse($json, $level, $parent);
    } catch (OutOfBoundsException $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log("Wilayah API $level/$parent: ".$e->getMessage());
        throw new RuntimeException('Daftar wilayah belum tersedia. Coba lagi atau isi manual.');
    }
    try {
        $body = json_decode($json,true,32,JSON_THROW_ON_ERROR);
        regionWrite($file,json_encode(['data'=>$items,'meta'=>$body['meta']],JSON_THROW_ON_ERROR));
    } catch (Throwable $e) {
        error_log("Wilayah $level/$parent: ".$e->getMessage());
    }
    return $items;
}

function wilayahList(string $level, string $parent): array {
    return regionLookup($level, $parent, REGION_CACHE, 'regionFetch');
}
