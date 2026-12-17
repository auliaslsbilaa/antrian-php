<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/wilayah-v2.php';

const STAGE = REGION_CACHE.'/staging';
const JSON_FLAGS = JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR;

function verifyRegions(array $meta): void {
    if (($meta['complete'] ?? false) !== true || !preg_match('/^\d{4}-\d\d-\d\d$/D',$meta['version'] ?? '')
        || !preg_match('/^[a-f0-9]{40}$/D',$meta['commit'] ?? '') || !strtotime($meta['synced_at'] ?? '')) {
        throw new RuntimeException('Metadata belum lengkap');
    }
    $provinces = regionRows(regionBlock(REGION_CACHE,$meta,'provinces'),'provinces','');
    $counts = ['provinces'=>count($provinces),'regencies'=>0,'districts'=>0,'villages'=>0];
    $failed = 0;
    foreach ($provinces as ['id'=>$id]) {
        try {
            $block = regionBlock(REGION_CACHE,$meta,$id);
            $parents = [$id];
            foreach (['regencies','districts','villages'] as $level) {
                $next = [];
                foreach ($parents as $parent) {
                    $rows = regionRows($block[$parent] ?? null,$level,$parent);
                    unset($block[$parent]);
                    $counts[$level] += count($rows);
                    if ($level !== 'villages') foreach ($rows as $row) $next[] = $row['id'];
                }
                $parents = $next;
            }
            if ($block) throw new RuntimeException('Ada induk tanpa hubungan');
        } catch (Throwable $e) {
            $failed++;
            fwrite(STDERR,"$id: ".$e->getMessage().PHP_EOL);
        }
    }
    echo "Versi {$meta['version']} | ".json_encode($counts)." | provinsi gagal=$failed\n";
    if ($failed || $counts !== ($meta['counts'] ?? null) || count($meta['files']) !== count($provinces)+1) {
        throw new RuntimeException('Tidak cocok dengan statistik snapshot Emsifa');
    }
}

function storeBlock(string $key, array $block): string {
    $bytes = json_encode($block,JSON_FLAGS);
    $hash = hash('sha256',$bytes);
    $file = REGION_CACHE."/$key-$hash.json";
    if (!is_file($file) || @hash_file('sha256',$file) !== $hash) regionWrite($file,$bytes);
    return $hash;
}

function syncRegions(bool $resume): void {
    $archive = STAGE.'/emsifa.zip';
    $progress = STAGE.'/progress.json';
    if (!$resume || !is_file($archive) || is_file($archive.'.part')) {
        echo "Mengunduh snapshot resmi gh-pages...\n";
        // Penanda juga membuat --resume mengulang unduhan yang gagal sebelum menerima data.
        regionWrite($archive.'.part','');
        $branch = json_decode(regionFetch('https://api.github.com/repos/emsifa/api-wilayah-indonesia/branches/gh-pages'), true,32,JSON_THROW_ON_ERROR);
        $sha = $branch['commit']['sha'] ?? '';
        if (!is_string($sha) || !preg_match('/^[a-f0-9]{40}$/D',$sha)) throw new RuntimeException('Commit tidak valid');
        regionFetch('https://codeload.github.com/emsifa/api-wilayah-indonesia/zip/'.$sha,$archive.'.part');
        if (!@rename($archive.'.part',$archive)) throw new RuntimeException('Gagal menyimpan arsip');
    }
    $zip = new ZipArchive();
    if ($zip->open($archive, ZipArchive::RDONLY) !== true) {
        regionWrite($archive.'.part','');
        throw new RuntimeException('Arsip rusak. Jalankan --resume untuk mengunduh ulang.');
    }
    $root = explode('/',$zip->getNameIndex(0))[0];
    if (!preg_match('/^api-wilayah-indonesia-([a-f0-9]{40})$/D',$root,$matches)) throw new RuntimeException('Sumber tidak sesuai');
    $read = static function(string $level, string $parent='', ?string $version=null) use ($zip,$root) {
        $path = "$root/v2/$level".($parent === '' ? '' : "/$parent").'.json';
        $json = @$zip->getFromName($path);
        if ($json === false) throw new RuntimeException("Tidak dapat membaca $path");
        return regionParse($json,$level,$parent,$version);
    };
    $meta = $read('stats');
    $meta['commit'] = $matches[1];
    $version = $meta['version'];
    $provinces = $read('provinces','',$version);
    $meta['files'] = ['provinces'=>storeBlock('provinces',$provinces)];
    $previous = [];
    if ($resume && is_file($progress)) {
        try { $previous = regionRead($progress); }
        catch (Throwable $e) { fwrite(STDERR,$e->getMessage().PHP_EOL); }
    }
    $failed = 0;
    foreach ($provinces as $i=>['id'=>$id,'name'=>$name]) {
        echo ($i+1).'/'.count($provinces)." $name ";
        try {
            if (($previous['commit'] ?? null) === $meta['commit'] && isset($previous['files'][$id])) {
                try {
                    regionBlock(REGION_CACHE,$previous,$id);
                    $meta['files'][$id] = $previous['files'][$id];
                    echo "lanjut\n";
                    continue;
                } catch (Throwable $e) { echo "perbaiki "; }
            }
            $block = [$id=>$read('regencies',$id,$version)];
            foreach ($block[$id] as ['id'=>$regency]) {
                $block[$regency] = $read('districts',$regency,$version);
                foreach ($block[$regency] as ['id'=>$district]) {
                    $block[$district] = $read('villages',$district,$version);
                }
            }
            $meta['files'][$id] = storeBlock($id,$block);
            regionWrite($progress,json_encode($meta,JSON_FLAGS));
            echo "OK\n";
        } catch (Throwable $e) {
            $failed++;
            echo "GAGAL ".$e->getMessage().PHP_EOL;
        }
    }
    $zip->close();
    echo 'Provinsi berhasil='.(count($provinces)-$failed)." gagal=$failed\n";
    if ($failed) throw new RuntimeException('Cache aktif dipertahankan. Ulangi dengan --resume atau --refresh.');
    $meta['synced_at'] = gmdate('c');
    $meta['complete'] = true;
    verifyRegions($meta);
    regionWrite(REGION_CACHE.'/metadata.json',json_encode($meta,JSON_FLAGS | JSON_PRETTY_PRINT));
    @unlink($progress);
    @unlink($archive);
}

$mode = $argv[1] ?? '--resume';
if ($argc > 2 || !in_array($mode,['--verify','--resume','--refresh'],true)) {
    fwrite(STDERR,"php scripts/sync_wilayah.php [--resume|--refresh|--verify]\n");
    exit(2);
}
// Laragon menyertakan php_zip.dll tetapi ekstensi belum tentu aktif.
if ($mode !== '--verify' && !class_exists(ZipArchive::class)) {
    if (PHP_OS_FAMILY === 'Windows' && is_file(ini_get('extension_dir').'/php_zip.dll') && !getenv('REGION_ZIP_CHILD')) {
        putenv('REGION_ZIP_CHILD=1');
        $process = proc_open([PHP_BINARY,'-d','extension=zip',__FILE__,$mode],[STDIN,STDOUT,STDERR],$pipes);
        if (is_resource($process)) exit(proc_close($process));
    }
    fwrite(STDERR,"Aktifkan ekstensi PHP zip untuk sinkronisasi.\n");
    exit(2);
}
try {
    if (!is_dir(STAGE) && !@mkdir(STAGE,0755,true) && !is_dir(STAGE)) throw new RuntimeException('Direktori staging tidak tersedia');
    $lock = @fopen(STAGE.'/sync.lock','c');
    if (!$lock || !flock($lock,LOCK_EX | LOCK_NB)) throw new RuntimeException('Tidak dapat mengunci cache atau sinkronisasi sedang berjalan');
    $manifest = REGION_CACHE.'/metadata.json';
    if ($mode === '--verify') {
        verifyRegions(regionRead($manifest));
    } elseif ($mode === '--resume' && is_file($manifest) && !is_file(STAGE.'/emsifa.zip') && !is_file(STAGE.'/emsifa.zip.part')) {
        try { verifyRegions(regionRead($manifest)); }
        catch (Throwable $e) { echo $e->getMessage().PHP_EOL; syncRegions(true); }
    } else {
        syncRegions($mode === '--resume');
    }
    echo "PASS\n";
} catch (Throwable $e) {
    fwrite(STDERR,"FAIL: ".$e->getMessage().PHP_EOL);
    exit(1);
}
