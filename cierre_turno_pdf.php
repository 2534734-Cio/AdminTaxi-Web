<?php
// Descarga el reporte de cierre de turno en PDF (RFW-12).
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/reporte_cierre.php';
requiere_login();

$idTurno = (int)($_GET['turno'] ?? 0);

try {
    $r = reporte_cierre_pdf($idTurno);
} catch (PDOException $ex) {
    http_response_code(500);
    exit('No hay conexión con la base de datos. Intenta de nuevo en unos segundos.');
} catch (RuntimeException $ex) {
    http_response_code(500);
    exit('Falta instalar Dompdf. En la terminal del proyecto ejecuta: composer install');
}

if ($r === null) {
    http_response_code(404);
    exit('El turno no existe.');
}

header('Content-Type: application/pdf');
header('Content-Disposition: attachment; filename="' . $r['nombre'] . '"');
header('Content-Length: ' . strlen($r['pdf']));
echo $r['pdf'];
exit;
