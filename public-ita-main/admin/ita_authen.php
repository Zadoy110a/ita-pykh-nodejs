<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/core/bootstrap.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    Helpers::redirect('../ita_login.php');
}

Csrf::requireValid(false);

$username = trim((string)($_POST['username'] ?? ''));
$password = (string)($_POST['password'] ?? '');

$result = Auth::attempt($conn, $username, $password);

if ($result['ok']) {
    Helpers::setFlash('success', $result['message']);
    Helpers::redirect('index.php');
} else {
    Helpers::setFlash('error', $result['message']);
    Helpers::redirect('../ita_login.php');
}
