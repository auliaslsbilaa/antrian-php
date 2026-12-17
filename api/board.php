<?php
// GET api/board.php -> status antrian publik untuk layar/papan panggilan (FR-03, FR-14)
require_once __DIR__ . '/../includes/db.php';
runMaintenance();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
echo json_encode(['time' => date('H:i:s'), 'board' => getBoardState()], JSON_UNESCAPED_UNICODE);
