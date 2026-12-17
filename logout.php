<?php
require_once __DIR__ . '/includes/session.php';
logoutSession();
header('Location: login.php');
exit;
