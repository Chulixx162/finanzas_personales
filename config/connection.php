<?php
// config/connection.php
// Conexión a MySQL delegada a la clase App\Core\Database (variables de .env y charset utf8mb4).
// Se conserva $conn solo por compatibilidad con controladores y vistas legadas que lo pasan por parámetro.

require_once __DIR__ . '/app.php';

use App\Core\Database;

try {
    $conn = Database::getInstance()->getConnection();
} catch (Throwable $e) {
    error_log($e->getMessage());
    die('Error al conectar con la base de datos.');
}