<?php
require_once __DIR__ . '/funciones.php';

// Devuelve la conexion a SQL Server (se crea una sola vez por peticion).
function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = config()['db'];
        $dsn = "sqlsrv:Server={$c['servidor']};Database={$c['base']};Encrypt=yes;TrustServerCertificate=no;LoginTimeout=60";
        $pdo = new PDO($dsn, $c['usuario'], $c['clave'], [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
    return $pdo;
}
