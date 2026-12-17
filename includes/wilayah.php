<?php
require_once __DIR__ . '/wilayah-v2.php';
const REGION_LABELS = ['province'=>'Provinsi','regency'=>'Kota / Kabupaten','district'=>'Kecamatan','village'=>'Kelurahan / Desa'];
const PROFILE_FIELDS = ['gender','company_established_date','address_detail','province_id','province_name','regency_id','regency_name','district_id','district_name','village_id','village_name'];

function profileValues(array $details): array {
    return array_map(fn($key) => $details[$key] ?? null, PROFILE_FIELDS);
}

function profileText(mixed $value): string {
    return is_string($value) ? preg_replace('/^\s+|\s+$/u', '', $value) ?? '' : '';
}

function verifiedLegacyAddress(array $row): bool {
    if (!preg_match('/^\d{10}$/D',$row['village_id'] ?? '')) return false;
    $parent = '';
    foreach (REGION_LEVELS as $key=>$level) {
        $id = $row[$key.'_id'] ?? '';
        if (!ctype_digit($id) || !str_starts_with($id,$parent)) return false;
        try {
            $list = regionRead(__DIR__."/../storage/cache/wilayah/$level-$parent.json");
        } catch (UnexpectedValueException | JsonException $e) {
            return false;
        }
        if ((array_column($list,'name','id')[$id] ?? '') !== ($row[$key.'_name'] ?? null)) return false;
        $parent = $id;
    }
    return true;
}

function validateProfileDetails(array $input, bool $employee, ?array $saved, array &$errors): array {
    $get = static fn($k) => profileText($input[$k] ?? null);
    $gender = $get('gender');
    if (!in_array($gender,['L','P'],true)) $errors['gender'] = 'Jenis kelamin wajib dipilih.';
    $date = $employee ? $get('company_established_date') : null;
    if ($employee && (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$date,$part)
        || $date < '1900-01-01' || $date > date('Y-m-d') || !checkdate((int)$part[2],(int)$part[3],(int)$part[1]))) {
        $errors['company_established_date'] = $date === '' ? 'Tanggal berdiri perusahaan wajib diisi.'
            : 'Isi tanggal berdiri perusahaan yang valid antara tahun 1900 dan hari ini.';
    }
    $address = $get('address_detail');
    if (!preg_match('/[\p{L}\p{N}]/u',$address) || mb_strlen($address)>500) {
        $errors['address_detail'] = $address === '' ? 'Detail alamat wajib diisi.' : 'Masukkan alamat yang jelas, maksimal 500 karakter.';
    }
    $data = ['gender'=>$gender,'company_established_date'=>$date,'address_detail'=>$address];
    $hasIds = false;
    foreach (REGION_LEVELS as $key=>$level) {
        if (($input[$key.'_id'] ?? null) !== null) $hasIds = true;
    }
    $manual = $saved !== null && isset($input['manual_region']) ? $get('manual_region') === '1' : !$hasIds;
    $legacy = verifiedLegacyAddress($saved ?? $input);
    if ($saved === null && $legacy) $manual = true;
    $unchanged = $manual && $legacy;
    foreach (REGION_LEVELS as $key=>$level) {
        if ($get($key.'_name') !== (($saved ?? $input)[$key.'_name'] ?? null)) $unchanged = false;
    }
    // Alamat lama tetap dapat disimpan tanpa menebak kode V2.
    $parent = '';
    foreach (REGION_LEVELS as $key=>$level) {
        $field = $key.'_name';
        $name = $get($field);
        $id = $get($key.'_id');
        $label = strtolower(REGION_LABELS[$key]);
        if ($manual) {
            $id = $unchanged ? ($saved ?? $input)[$key.'_id'] : null;
            if (!preg_match("/^[\\p{L}\\p{N} .,'’()\\/-]{1,150}$/uD",$name) || !preg_match('/\p{L}/u',$name)
                || preg_match('/^(pilih\b|daftar belum tersedia|memuat\b)/iu',$name)) {
                $errors[$field] = 'Masukkan nama '.$label.' yang valid.';
            }
        } elseif ($id === '' || ($saved === null && $name === '')) {
            $errors[$field] = 'Silakan pilih '.$label.'.';
        } else {
            try {
                // Tidak ada panggilan jaringan saat baris pelanggan terkunci.
                $rows = regionLookup($level,$parent,REGION_CACHE,null);
                $canonical = array_column($rows,'name','id')[$id] ?? null;
                if (!regionCode($id,regionDepth($level,$parent)) || $canonical === null || ($saved === null && $name !== $canonical)) {
                    $errors[$field] = 'Pilihan '.$label.' tidak sesuai. Pilih ulang wilayah.';
                } else {
                    $name = $canonical;
                }
            } catch (InvalidArgumentException | OutOfBoundsException $e) {
                $errors[$field] = 'Periksa kembali urutan wilayah.';
            } catch (RuntimeException $e) {
                $errors[$field] = 'Data wilayah belum tersedia. Coba lagi atau isi manual.';
            }
        }
        $data[$key.'_id'] = $id;
        $data[$field] = $name;
        $parent = (string)$id;
    }
    return $data;
}

function profileDetails(array $input, bool $employee, array $saved = []): array {
    $errors = [];
    $data = validateProfileDetails($input,$employee,$saved,$errors);
    if ($errors) throw new RuntimeException(reset($errors));
    return $data;
}

function fullAddress(array $data): string {
    return implode(', ', array_filter([$data['address_detail'] ?? '', $data['village_name'] ?? '',
        empty($data['district_name']) ? '' : 'Kec. '.$data['district_name'], $data['regency_name'] ?? '', $data['province_name'] ?? '']));
}
