<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/wilayah.php';

function expectRegion(bool $condition, string $case): void {
    if (!$condition) throw new Exception("FAIL $case");
    echo "PASS $case\n";
}
function rejectsRegion(callable $action, string $case): void {
    try { $action(); }
    catch (Exception $e) { expectRegion(true,$case); return; }
    throw new Exception("FAIL $case");
}

$cache = REGION_CACHE.'/staging/test-'.bin2hex(random_bytes(6));
$offline = static fn()=>throw new RuntimeException('simulasi offline');
$timeout = static fn()=>throw new RuntimeException('simulasi timeout');
$meta = regionRead(REGION_CACHE.'/metadata.json');
$rows = regionLookup('regencies','12',REGION_CACHE,$offline);
$body = ['data'=>$rows,'meta'=>['level'=>2,'updated_at'=>$meta['version']]];
$json = json_encode($body,JSON_THROW_ON_ERROR);
expectRegion(regionParse($json,'regencies','12')===$rows,'parser data + meta');
expectRegion(regionCode('12.01.01.1001',4) && !regionCode('1201011001',4) && !regionCode('12.1.01',3),'format ID');
rejectsRegion(fn()=>regionParse('{','regencies','12'),'JSON rusak');
rejectsRegion(fn()=>regionParse($json,'regencies','11'),'induk salah');
rejectsRegion(fn()=>regionParse($json,'districts','12.01'),'level salah');
rejectsRegion(fn()=>regionParse($json,'regencies','12','2000-01-01'),'versi campur');
rejectsRegion(fn()=>regionRows([], 'regencies','12'),'kosong');
rejectsRegion(fn()=>regionRows([$rows[0],$rows[0]],'regencies','12'),'duplikat');
rejectsRegion(fn()=>regionDepth('districts','1201'),'kode V1');

$provinceFile = "$cache/12-{$meta['files'][12]}.json";
$fallback = "$cache/fallback/{$meta['commit']}-regencies-12.json";
$log = ini_get('error_log');
try {
    regionWrite("$cache/metadata.json",json_encode($meta,JSON_THROW_ON_ERROR));
    ini_set('error_log',"$cache/test.log");
    rejectsRegion(fn()=>regionLookup('regencies','12',$cache,$timeout),'hilang + timeout');
    regionWrite($provinceFile,'{}');
    rejectsRegion(fn()=>regionLookup('regencies','12',$cache,$offline),'checksum salah + offline');
    rejectsRegion(fn()=>regionLookup('regencies','12',$cache,fn()=>'{'),'respons rusak');
    expectRegion(regionLookup('regencies','12',$cache,fn()=>$json)===$rows,'pemulihan lewat API');
    expectRegion(regionLookup('regencies','12',$cache,$offline)===$rows,'fallback lokal');
    expectRegion(str_contains(file_get_contents("$cache/test.log"),'simulasi timeout'),'log internal');
} finally {
    ini_set('error_log',$log);
    foreach ([$provinceFile,$fallback,"$cache/test.log","$cache/metadata.json"] as $path) if (is_file($path)) unlink($path);
    if (is_dir("$cache/fallback")) rmdir("$cache/fallback");
    if (is_dir($cache)) rmdir($cache);
}

$input = ['gender'=>'P','address_detail'=>'Jalan Uji','company_established_date'=>'2000-01-15',
    'province_id'=>'12','regency_id'=>'12.71','district_id'=>'12.71.01','village_id'=>'12.71.01.1001'];
foreach ([true,false] as $employee) {
    $profile = profileDetails($input,$employee);
    expectRegion(fullAddress($profile)==='Jalan Uji, Pasar Baru, Kec. Medan Kota, Kota Medan, Sumatera Utara'
        && (bool)$profile['company_established_date']===$employee, $employee?'pegawai':'perorangan');
}
rejectsRegion(fn()=>profileDetails(['province_id'=>'11']+$input,false),'tolak lintas provinsi');
$old = ['province_id'=>'32','regency_id'=>'3273','district_id'=>'3273010','village_id'=>'3273010001',
    'province_name'=>'JAWA BARAT','regency_name'=>'KOTA BANDUNG','district_name'=>'BANDUNG KULON','village_name'=>'GEMPOL SARI'];
$manual = ['manual_region'=>'1']+$old+$input;
expectRegion(profileDetails($manual,false,$old)['village_id']==='3273010001','ID lama dipertahankan');
expectRegion(profileDetails($manual,false)['village_id']===null,'manual tanpa ID');

if (in_array('--db',$argv,true)) {
    require_once __DIR__.'/../includes/db.php';
    if (!str_starts_with(DB_NAME,'antrian_qa_')) throw new RuntimeException('Gunakan salinan dengan database antrian_qa_*');
    $pdo = getConnection();
    $pdo->beginTransaction();
    try {
        foreach ([true,false] as $employee) {
            $key = 'Qa'.bin2hex(random_bytes(10)).'1';
            $company = $employee ? ['company_name'=>'PT Uji','job_title'=>'Staf','password_confirm'=>$key] : null;
            $account = registerCustomer('QA Profil',(string)random_int(1000000000000000,9999999999999999),$key,'08123456789',null,$company);
            $details = profileDetails($input,$employee);
            updateCustomerProfile($account['id'],$account['name'],$account['phone'],'qa@example.test',$account['company_name'],'Staf',$details);
            $saved = getCustomerById($account['id']);
            expectRegion(profileValues($saved)===profileValues($details) && $saved['company_name']===$account['company_name'],
                'simpan/baca '.$account['customer_type']);
        }
    } finally { $pdo->rollBack(); }
}
