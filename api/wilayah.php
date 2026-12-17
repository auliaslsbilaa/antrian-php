<?php
require_once __DIR__ . '/../includes/wilayah.php';
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    header('Allow: GET');
    http_response_code(405);
    echo '{"error":"Gunakan GET."}';
    exit;
}
try {
    $level = $_GET['level'] ?? '';
    $parent = $_GET['parent'] ?? '';
    if (!is_string($level) || !is_string($parent)) throw new InvalidArgumentException();
    $items = wilayahList($level, $parent);
    header('Cache-Control: no-cache');
    echo json_encode($items, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);
} catch (InvalidArgumentException $e) {
    http_response_code(400);
    echo '{"error":"Parameter wilayah tidak valid."}';
} catch (OutOfBoundsException $e) {
    http_response_code(404);
    echo '{"error":"Wilayah tidak ditemukan."}';
} catch (Throwable $e) {
    error_log("Wilayah $level/$parent: ".$e->getMessage());
    http_response_code(503);
    echo '{"error":"Daftar wilayah belum tersedia."}';
}
