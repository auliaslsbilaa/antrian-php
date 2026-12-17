<?php
class IncompleteProfile extends RuntimeException {
    public function __construct(public readonly array $validation) {
        parent::__construct('Lengkapi atau perbaiki data profil yang ditandai.');
    }
}

// $saved hanya diisi saat mengolah formulir. Kode identitas dan jenis akun berasal dari DB.
function validateCustomerProfile(array $customer, ?array $saved = null): array {
    $type = ($saved ?? $customer)['customer_type'] ?? '';
    if (!in_array($type,['perorangan','pegawai'],true)) throw new RuntimeException('Jenis akun tidak valid. Hubungi petugas.');
    $employee = $type === 'pegawai';
    $labels = [
        'name'=>$employee ? 'Nama lengkap pegawai (PIC)' : 'Nama lengkap',
        'nik_npwp'=>$employee ? 'NPWP perusahaan' : 'NIK/NPWP',
        'gender'=>'Jenis kelamin',
    ];
    if ($employee) $labels += [
        'company_name'=>'Nama perusahaan atau instansi', 'company_established_date'=>'Tanggal berdiri perusahaan',
        'job_title'=>'Jabatan / Bagian',
    ];
    $labels += ['phone'=>$employee ? 'Nomor HP / WhatsApp' : 'Nomor kontak','email'=>'Email'];
    foreach (REGION_LABELS as $key=>$label) $labels[$key.'_name'] = $label;
    $labels['address_detail'] = $employee ? 'Detail alamat perusahaan' : 'Detail alamat domisili';

    $data = [];
    foreach ($labels as $field=>$label) $data[$field] = profileText($customer[$field] ?? null);
    $data['nik_npwp'] = ($saved ?? $customer)['nik_npwp'] ?? '';
    $errors = [];
    if (!is_string($data['nik_npwp']) || !isValidNikNpwp($data['nik_npwp'])) {
        $errors['nik_npwp'] = 'Hubungi petugas untuk memperbaiki '.$labels['nik_npwp'].'.';
    }
    foreach (['name'=>150,'company_name'=>150,'job_title'=>100] as $field=>$limit) {
        if (!isset($labels[$field])) continue;
        $value = $data[$field];
        if ($value === '') {
            $errors[$field] = ($field === 'job_title' ? 'Jabatan atau bagian' : $labels[$field]).' wajib diisi.';
        } elseif (!preg_match('/\p{L}/u',$value) || mb_strlen($value)>$limit) {
            $errors[$field] = "Gunakan huruf, maksimal $limit karakter.";
        }
    }
    $phone = $data['phone'];
    if (!preg_match('/^\+?[0-9 ()-]+$/D',$phone) || !isValidPhone(normalizePhone($phone)) || !preg_match('/[1-9]/',$phone)) {
        $errors['phone'] = $phone === '' ? 'Nomor kontak wajib diisi.' : 'Masukkan nomor kontak yang valid (8–15 digit).';
    }
    if ($data['email'] === '') $errors['email'] = 'Email wajib diisi.';
    elseif (mb_strlen($data['email'])>150 || !filter_var($data['email'],FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Masukkan alamat email yang valid.';
    }
    $details = validateProfileDetails($customer,$employee,$saved,$errors);
    $data = $details + $data;
    $missing = $invalid = [];
    $ordered = [];
    foreach ($labels as $field=>$label) {
        if (!isset($errors[$field])) continue;
        $ordered[$field] = $errors[$field];
        if ($data[$field] === '') $missing[] = $label;
        else $invalid[] = $label;
    }
    $total = count($labels);
    $completed = $total-count($ordered);
    $data['phone'] = normalizePhone($phone);
    return [
        'is_complete'=>!$ordered, 'missing_fields'=>$missing, 'invalid_fields'=>$invalid,
        'total_fields'=>$total, 'completed_fields'=>$completed,
        'completion_percentage'=>(int)round(100*$completed/$total),
        'errors'=>$ordered, 'data'=>$data,
    ];
}

function isCustomerProfileComplete(array $customer): bool {
    return validateCustomerProfile($customer)['is_complete'];
}

function missingCustomerProfileDetails(array $customer): array {
    $result = validateCustomerProfile($customer);
    return array_merge($result['missing_fields'],$result['invalid_fields']);
}
