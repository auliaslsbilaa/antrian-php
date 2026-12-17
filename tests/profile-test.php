<?php
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
require_once __DIR__.'/../includes/db.php';
$db = getConnection();
if (!str_starts_with(DB_NAME,'antrian_qa_') || $db->query('SELECT DATABASE()')->fetchColumn() !== DB_NAME) {
    fwrite(STDERR,"Gunakan database antrian_qa_ terpisah.\n");
    exit(2);
}

function must(bool $ok,string $case): void {
    if (!$ok) throw new Exception("FAIL $case");
}
function queueState(): array {
    $db = getConnection();
    return [
        $db->query('SELECT COUNT(*) FROM tickets')->fetchColumn(),
        $db->query('SELECT * FROM queue_counters ORDER BY queue_date,channel')->fetchAll(),
        $db->query('SELECT id,cs_status FROM users ORDER BY id')->fetchAll(),
    ];
}
function rejectTicket(int $id,string $method,int $service,array $keys,int $percent): void {
    $state = queueState();
    try {
        ambilNomor($id,$method,$service);
        throw new Exception("Tiket tidak semestinya terbit $service $method");
    } catch (IncompleteProfile $e) {
        $result = $e->validation;
        must(!$result['is_complete'] && $result['completion_percentage']===$percent
            && array_keys($result['errors'])===$keys, json_encode([$keys,$percent,$result['errors']]));
    }
    must(!getConnection()->inTransaction() && queueState()===$state,'rollback tiket, counter, CS');
}
function changeFixture(int $id,array $values): void {
    $sql = 'UPDATE customers SET '.implode('=?, ',array_keys($values)).'=? WHERE id=?';
    getConnection()->prepare($sql)->execute([...array_values($values),$id]);
}

$services = getServiceTypes();
must((bool)$services && isWithinOperatingHours(),'layanan aktif dan jam operasional');
$first = $services[0]['id'];
$base = $extra = 0;
foreach ([false,true] as $employee) {
    $password = 'Qa1'.bin2hex(random_bytes(10));
    $identity = '0'.random_int(100000000000000,999999999999999);
    $company = $employee ? ['company_name'=>'PT Uji','job_title'=>'','password_confirm'=>$password] : null;
    $person = registerCustomer('Éka',$identity,$password,'08123456789',null,$company);
    $id = $person['id'];
    $type = $person['customer_type'];
    must(!isCustomerProfileComplete($person) && verifyCustomerCredentials($identity,$password,$type)['id']===$id,'registrasi + login');
    $details = ['gender'=>'P','address_detail'=>'Dusun Melati','company_established_date'=>'2000-02-29',
        'province_id'=>'12','regency_id'=>'12.71','district_id'=>'12.71.01','village_id'=>'12.71.01.1001','manual_region'=>'0'];
    $save = fn($email,$job)=>updateCustomerProfile($id,' Éka ','0812 3456 789',$email,$person['company_name'],$job,$details);
    $save(' qa@example.test ',' IT ');
    $full = getCustomerById($id);
    $result = validateCustomerProfile($full);
    must($result['is_complete'] && $result['completion_percentage']===100 && $result['total_fields']===($employee?13:10)
        && $full['email']==='qa@example.test' && (!$employee || $full['job_title']==='IT'),'normalisasi, simpan, baca');
    foreach ([['','IT'],['bad','IT'],[str_repeat('a',55).'@'.str_repeat('b',55).'.'.str_repeat('c',42).'.test','IT'],...($employee?[['qa@example.test',' - '],['qa@example.test','']]:[])] as [$email,$job]) {
        try { $save($email,$job); throw new Exception('Profil tidak valid tersimpan'); }
        catch (IncompleteProfile $e) { must(isset($e->validation['errors'][$job==='IT'?'email':'job_title']),'pesan field'); }
        must(getCustomerById($id)===$full,'profil lama tetap');
    }

    $cases = ['email'=>[null,'','  ','salah@','a@b'],'name'=>['','123','---'],
        'gender'=>[null], 'phone'=>['123','abc0812345678','0000000000'],'nik_npwp'=>['123'],
        'province_name'=>[null],'regency_name'=>[''],'district_name'=>[' '],'village_name'=>[null,'Tidak cocok'],
        'address_detail'=>['','-','...']];
    if ($employee) $cases += ['company_name'=>['','!!'],'job_title'=>[null,'','  ','-', '...'],
        'company_established_date'=>[null,date('Y-m-d',strtotime('+1 day')),'1899-12-31']];
    foreach ($cases as $field=>$values) {
        foreach ($values as $value) {
            changeFixture($id,[$field=>$value]);
            rejectTicket($id,'offline',$first,[$field],$employee?92:90);
        }
        changeFixture($id,[$field=>$full[$field]]);
    }
    if ($employee) {
        must(isCustomerProfileComplete(['job_title'=>'HRD']+$full),'HRD');
        must(!isCustomerProfileComplete(['company_established_date'=>'2025-02-29']+$full),'tanggal kalender');
    }
    must(!isCustomerProfileComplete(['district_id'=>'11.01.01']+$full),'lintas wilayah');
    must(!isCustomerProfileComplete(['village_id'=>null]+$full),'ID hilang');
    echo "PASS $type registrasi, login, simpan, field kosong/tidak valid, data terbaru, rollback\n";

    foreach ($services as $service) foreach (['online','offline'] as $method) {
        $sid = $service['id'];
        changeFixture($id,['email'=>null]);
        rejectTicket($id,$method,$sid,['email'],$employee?92:90);
        $base++;
        changeFixture($id,['email'=>$full['email']]);
        if ($employee) {
            changeFixture($id,['job_title'=>null]);
            rejectTicket($id,$method,$sid,['job_title'],92);
            changeFixture($id,['email'=>null]);
            rejectTicket($id,$method,$sid,['job_title','email'],85);
            changeFixture($id,['email'=>$full['email'],'job_title'=>'HRD']);
            $extra+=2;
        }
        $ticket = ambilNomor($id,$method,$sid);
        must($ticket['channel']===$method && $ticket['service_type_id']===$sid,'layanan/metode');
        $base++;
        $state = queueState();
        try { ambilNomor($id,$method,$sid); throw new Exception('Tiket ganda'); }
        catch (RuntimeException $e) { must(str_contains($e->getMessage(),'antrean aktif'),'penolakan tiket ganda'); }
        must(queueState()===$state && !$db->inTransaction(),'counter tetap saat klik ganda');
        batalkanTiket($ticket['id'],$id);
    }
    $manual = ['manual_region'=>'1','province_name'=>'Sumatera Utara','regency_name'=>'Kota Medan',
        'district_name'=>'Medan Kota','village_name'=>'Pasar Baru'] + $details;
    updateCustomerProfile($id,$full['name'],$full['phone'],$full['email'],$full['company_name'],'Staf Pajak',$manual);
    must(getCustomerById($id)['village_id']===null,'manual');
    $ticket = ambilNomor($id,'offline',$first);
    changeFixture($id,['email'=>null]);
    must(getActiveTicketForCustomer($id)['id']===$ticket['id'],'antrean aktif tetap ada');
    batalkanTiket($ticket['id'],$id);
    echo "PASS $type manual, antrean aktif, duplikat, semua layanan\n";
}
echo 'PASS '.count($services)." layanan, $base kombinasi dasar, $extra tambahan, total ".($base+$extra)."\n";
