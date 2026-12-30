<?php
ini_set('display_errors', '0');
date_default_timezone_set('Asia/Beirut');
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') exit;

function ok(array $data = []) { echo json_encode(['success' => true] + $data); exit; }
function fail(string $msg, int $code = 400) {
    http_response_code($code);
    echo json_encode(['success' => false, 'error' => $msg]);
    exit;
}
set_exception_handler(function ($e) {
    error_log($e);
    if ($e instanceof mysqli_sql_exception && $e->getCode() === 1062) fail('That already exists', 409);
    fail('Server error', 500);
});

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
$conn = new mysqli(getenv('MYSQLHOST'), getenv('MYSQLUSER'), getenv('MYSQLPASSWORD'),
    getenv('MYSQLDATABASE'), (int) getenv('MYSQLPORT'));
$conn->set_charset('utf8mb4');
$conn->query("SET time_zone = '" . date('P') . "'");

$body = json_decode(file_get_contents('php://input'), true);
$in = is_array($body) ? $body : $_POST;
$action = is_string($_GET['action'] ?? null) ? $_GET['action'] : '';

function input(string $key): string {
    global $in;
    $v = $in[$key] ?? $_GET[$key] ?? '';
    return is_scalar($v) ? trim((string) $v) : '';
}
function need(string $key): string {
    $v = input($key);
    if ($v === '') fail("Missing $key");
    return $v;
}
function run(string $sql, array $params = []): mysqli_stmt {
    global $conn;
    $stmt = $conn->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}
function rows(string $sql, array $p = []): array { return run($sql, $p)->get_result()->fetch_all(MYSQLI_ASSOC); }
function row(string $sql, array $p = []): ?array { return rows($sql, $p)[0] ?? null; }

function current_user(): array {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{64})$/', $h, $m)) fail('Please log in', 401);
    $u = row('SELECT user_id, full_name, role, is_tutor FROM users WHERE token = ? AND token_expiry > NOW()',
        [hash('sha256', $m[1])]);
    return $u ?? fail('Session expired, log in again', 401);
}
