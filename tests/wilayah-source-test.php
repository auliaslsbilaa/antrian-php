<?php
// Bandingkan seluruh pasangan ID dan nama dengan ZIP gh-pages dari commit yang sama.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/wilayah-v2.php';
if (!class_exists(ZipArchive::class) || $argc !== 2) {
    fwrite(STDERR, "php -d extension=zip tests/wilayah-source-test.php arsip-emsifa.zip\n");
    exit(2);
}
$meta = regionRead(REGION_CACHE.'/metadata.json');
$zip = new ZipArchive();
if ($zip->open($argv[1], ZipArchive::RDONLY) !== true) throw new RuntimeException('Arsip tidak dapat dibaca');
$prefix = "api-wilayah-indonesia-{$meta['commit']}/v2/";
$stats = regionParse($zip->getFromName($prefix.'stats.json'),'stats');
if ($stats['counts'] !== $meta['counts'] || $stats['version'] !== $meta['version']) throw new Exception('Statistik berbeda');
$lists = $sum = 0;
function compareSource(string $path, array $local): void {
    global $zip,$prefix,$lists,$sum,$meta;
    $raw = $zip->getFromName($prefix.$path.'.json');
    if (!$raw) throw new Exception("Hilang $path");
    $source = json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    $expected = array_map(fn($row)=>['id'=>$row['id'],'name'=>$row['name']],$source['data']);
    if ($expected !== $local || $source['meta']['updated_at'] !== $meta['version']) throw new Exception("Berbeda $path");
    $lists++;
    $sum += count($expected);
}
$provinces = regionBlock(REGION_CACHE,$meta,'provinces');
compareSource('provinces',$provinces);
foreach ($provinces as ['id'=>$id]) {
    $block = regionBlock(REGION_CACHE,$meta,$id);
    foreach ($block as $parent=>$children) {
        $type = ['regencies','districts','villages'][substr_count((string)$parent,'.')];
        compareSource("$type/$parent",$children);
    }
}
if ($lists !== 1+array_sum($meta['counts'])-$meta['counts']['villages'] || $sum !== array_sum($meta['counts'])) {
    throw new Exception('Jumlah berbeda');
}
echo "PASS $lists daftar, $sum pasangan ID/nama identik dengan Emsifa {$meta['version']}\n";
