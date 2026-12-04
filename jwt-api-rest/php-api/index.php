<?php
declare(strict_types=1);

require __DIR__ . '/vendor/autoload.php';

use Firebase\JWT\JWT;
use Firebase\JWT\Key;

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

function respuesta(int $status, array $body): void {
    http_response_code($status);
    echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
function errorApi(int $status, string $error, string $message): void {
    respuesta($status, ['success' => false, 'status' => $status, 'error' => $error, 'message' => $message]);
}
function leerTareas(string $file): array {
    $contenido = file_get_contents($file);
    if ($contenido === false) throw new RuntimeException('No se pudo leer data.json.');
    $tareas = json_decode($contenido, true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($tareas)) throw new RuntimeException('data.json debe contener una lista.');
    return $tareas;
}
function guardarTareas(string $file, array $tareas): void {
    $json = json_encode($tareas, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    if (file_put_contents($file, $json . PHP_EOL, LOCK_EX) === false) throw new RuntimeException('No se pudo guardar data.json.');
}
function cuerpoJson(): array {
    $raw = file_get_contents('php://input');
    try { $data = json_decode($raw ?: '{}', true, 512, JSON_THROW_ON_ERROR); }
    catch (JsonException $e) { errorApi(400, 'Bad Request', 'El cuerpo debe ser JSON válido.'); }
    if (!is_array($data)) errorApi(400, 'Bad Request', 'El cuerpo debe ser un objeto JSON.');
    return $data;
}
function idValido(string $value): ?int {
    if (!preg_match('/^[1-9][0-9]*$/', $value)) return null;
    $id = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    return $id === false ? null : $id;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') respuesta(200, ['success' => true, 'status' => 200, 'message' => 'Preflight aceptado.']);

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$path = rtrim($path, '/') ?: '/';
$dataFile = __DIR__ . '/data.json';
$secret = getenv('JWT_SECRET') ?: '';
$usernameConfig = getenv('ADMIN_USERNAME') ?: '';
$passwordConfig = getenv('ADMIN_PASSWORD') ?: '';
if (strlen($secret) < 32 || $usernameConfig === '' || $passwordConfig === '') {
    errorApi(500, 'Internal Server Error', 'Configura JWT_SECRET (32 caracteres o más), ADMIN_USERNAME y ADMIN_PASSWORD en el entorno.');
}

if ($path === '/api/login' && $method === 'POST') {
    $body = cuerpoJson();
    $username = $body['username'] ?? null;
    $password = $body['password'] ?? null;
    if (!is_string($username) || !is_string($password)) errorApi(400, 'Bad Request', 'Envía username y password como texto.');
    if (!hash_equals($usernameConfig, $username) || !hash_equals($passwordConfig, $password)) errorApi(401, 'Unauthorized', 'Credenciales inválidas.');
    $now = time();
    $token = JWT::encode(['iat' => $now, 'exp' => $now + 3600, 'data' => ['userId' => 1, 'username' => $username, 'role' => 'administrador']], $secret, 'HS256');
    respuesta(200, ['success' => true, 'status' => 200, 'message' => 'Autenticación exitosa. Token generado.', 'token' => $token]);
}

$headers = function_exists('getallheaders') ? getallheaders() : [];
$authorization = '';
foreach ($headers as $key => $value) if (strtolower((string)$key) === 'authorization') $authorization = (string)$value;
if ($authorization === '') $authorization = (string)($_SERVER['HTTP_AUTHORIZATION'] ?? '');
if (!preg_match('/^Bearer\s+(\S+)$/i', trim($authorization), $matches)) errorApi(401, 'Unauthorized', 'Envía un token válido en Authorization: Bearer <token>.');
try { $decoded = JWT::decode($matches[1], new Key($secret, 'HS256')); }
catch (Throwable $e) { errorApi(401, 'Unauthorized', 'Token inválido o expirado.'); }
$username = (string)($decoded->data->username ?? 'usuario');

try {
    if ($path === '/api/tareas' && $method === 'GET') {
        $tareas = leerTareas($dataFile);
        respuesta(200, ['success' => true, 'status' => 200, 'message' => "Acceso concedido para usuario: {$username}", 'total' => count($tareas), 'data' => $tareas]);
    }
    if ($path === '/api/tareas' && $method === 'POST') {
        $body = cuerpoJson();
        $titulo = $body['titulo'] ?? null;
        if (!is_string($titulo) || trim($titulo) === '') errorApi(400, 'Bad Request', 'El campo titulo es obligatorio y debe ser texto.');
        $tareas = leerTareas($dataFile);
        $ids = array_map(static fn($t) => (int)($t['id'] ?? 0), $tareas);
        $tarea = ['id' => ($ids ? max($ids) : 0) + 1, 'titulo' => trim($titulo), 'completado' => false];
        $tareas[] = $tarea;
        guardarTareas($dataFile, $tareas);
        respuesta(201, ['success' => true, 'status' => 201, 'message' => 'Tarea creada con éxito.', 'data' => $tarea]);
    }
    if (preg_match('#^/api/tareas/([^/]+)$#', $path, $matches)) {
        $id = idValido($matches[1]);
        if ($id === null) errorApi(400, 'Bad Request', 'El id debe ser un entero positivo.');
        $tareas = leerTareas($dataFile);
        $index = null;
        foreach ($tareas as $i => $tarea) if ((int)($tarea['id'] ?? 0) === $id) { $index = $i; break; }
        if ($index === null) errorApi(404, 'Not Found', "No se encontró la tarea con ID {$id}.");
        if ($method === 'PUT') {
            $body = cuerpoJson();
            if (!array_key_exists('titulo', $body) && !array_key_exists('completado', $body)) errorApi(400, 'Bad Request', 'Envía titulo o completado para actualizar.');
            if (array_key_exists('titulo', $body)) {
                if (!is_string($body['titulo']) || trim($body['titulo']) === '') errorApi(400, 'Bad Request', 'titulo debe ser texto no vacío.');
                $tareas[$index]['titulo'] = trim($body['titulo']);
            }
            if (array_key_exists('completado', $body)) {
                if (!is_bool($body['completado'])) errorApi(400, 'Bad Request', 'completado debe ser booleano.');
                $tareas[$index]['completado'] = $body['completado'];
            }
            guardarTareas($dataFile, $tareas);
            respuesta(200, ['success' => true, 'status' => 200, 'message' => 'Tarea actualizada correctamente.', 'data' => $tareas[$index]]);
        }
        if ($method === 'DELETE') {
            $eliminada = $tareas[$index];
            array_splice($tareas, $index, 1);
            guardarTareas($dataFile, $tareas);
            respuesta(200, ['success' => true, 'status' => 200, 'message' => 'Tarea eliminada con éxito.', 'data' => $eliminada]);
        }
    }
    errorApi(404, 'Not Found', 'Ruta no encontrada.');
} catch (JsonException $e) {
    errorApi(500, 'Internal Server Error', 'data.json contiene datos inválidos.');
} catch (Throwable $e) {
    error_log($e->getMessage());
    errorApi(500, 'Internal Server Error', 'No fue posible completar la operación.');
}