<?php
require_once __DIR__ . '/db.php';

// Kunci juga menjadi nama dasar berkas. Hanya entri di sini yang dapat diunduh.
const SERVICE_TEMPLATES = [
    'formulir_spop' => [
        'category' => 'PBB',
        'service' => 'Pendaftaran Objek Pajak Baru',
        'title' => 'Formulir SPOP & Lampiran SPOP',
        'description' => 'Unduh dan isi formulir ini sebagai syarat pendaftaran objek PBB baru.',
    ],
];

function serviceTemplate(string $key): ?array {
    $entry = SERVICE_TEMPLATES[$key] ?? null;
    if (!$entry) return null;

    $dir = __DIR__ . '/../storage/templates';
    $root = realpath($dir);
    $meta = $entry + ['key' => $key];
    if ($root && !is_link($dir)) {
        foreach (['zip', 'pdf'] as $ext) {
            $filename = "$key.$ext";
            $path = realpath($root . DIRECTORY_SEPARATOR . $filename);
            if (!$path || dirname($path) !== $root || basename($path) !== $filename
                || !is_file($path) || !is_readable($path)) continue;
            $size = @filesize($path);
            if (!$size) continue;
            $url = 'unduh-formulir.php?doc=' . rawurlencode($key);
            return $meta + [
                'available' => true, 'path' => $path, 'filename' => $filename,
                'extension' => $ext, 'size' => $size, 'size_formatted' => formatFileSize($size),
                'download_url' => $url, 'preview_url' => $ext === 'pdf' ? $url . '&preview=1' : null,
            ];
        }
    }
    return $meta + [
        'available' => false, 'filename' => null, 'extension' => null,
        'size_formatted' => null, 'download_url' => null, 'preview_url' => null,
    ];
}

function serviceTemplates(string $category, string $name): array {
    $files = [];
    foreach (SERVICE_TEMPLATES as $key => $entry) {
        if (strcasecmp(trim($category), $entry['category']) === 0 && strcasecmp(trim($name), $entry['service']) === 0) {
            $files[] = serviceTemplate($key);
        }
    }
    return $files;
}
