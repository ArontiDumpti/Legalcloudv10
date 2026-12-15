<?php

require dirname(__DIR__).'/src/bootstrap.php';

$kernel = Iam\Kernel::fromEnvironment(dirname(__DIR__));
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$query = [];
parse_str((string) parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY), $query);
$raw = file_get_contents('php://input') ?: '';
$json = $raw === '' ? [] : json_decode($raw, true);
if ($raw !== '' && ! is_array($json)) {
    http_response_code(400);
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode(['code' => 'validation', 'message' => 'El cuerpo debe ser JSON.'], JSON_UNESCAPED_UNICODE);
    exit;
}

$headers = [];
foreach ($_SERVER as $key => $value) {
    if (str_starts_with($key, 'HTTP_')) {
        $name = str_replace('_', '-', strtolower(substr($key, 5)));
        $headers[$name] = (string) $value;
    }
}

[$status, $payload] = $kernel->handle($method, $uri, $query, $headers, is_array($json) ? $json : [], (string) ($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1'));
http_response_code($status);
header('Content-Type: application/json; charset=UTF-8');
if ($payload !== null) {
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
}
