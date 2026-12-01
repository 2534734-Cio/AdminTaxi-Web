<?php
// Envia el reporte de cierre de turno (PDF adjunto) al correo del administrador que inicio sesion.
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/reporte_cierre.php';
require __DIR__ . '/includes/correo.php';
requiere_login();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: cierre_turno.php');
    exit;
}

$idTurno = (int)($_POST['turno'] ?? 0);

function volver(int $idTurno, string $estado): never {
    header('Location: cierre_turno.php?turno=' . $idTurno . '&correo=' . urlencode($estado));
    exit;
}

if (!csrf_valido($_POST['csrf'] ?? '')) {
    volver($idTurno, 'expiro');
}
if (!correo_configurado()) {
    volver($idTurno, 'config');
}

try {
    $st = db()->prepare("SELECT Correo FROM Usuarios WHERE IdUsuario = ?");
    $st->execute([usuario_actual()['id']]);
    $correo = $st->fetchColumn();
    if (!$correo) {
        volver($idTurno, 'sin_correo');
    }

    $r = reporte_cierre_pdf($idTurno);
    if ($r === null) {
        volver($idTurno, 'error');
    }
} catch (RuntimeException $ex) { // incluye PDOException
    error_log('Reporte por correo: ' . $ex->getMessage());
    volver($idTurno, 'error');
}

$inicio = hora_local($r['turno']['FechaInicio'], 'd/m/Y H:i');
$html = '<p>Hola,</p>'
      . '<p>Adjuntamos el reporte de cierre del <strong>turno ' . (int)$r['turno']['IdTurno'] . '</strong> '
      . '(inicio: ' . e($inicio) . ') de Radio Taxi Base 50.</p>'
      . '<p>Este mensaje fue generado automáticamente por Admin Taxi.</p>';

$ok = enviar_correo(
    $correo,
    'Reporte de cierre de turno ' . (int)$r['turno']['IdTurno'] . ' · Admin Taxi',
    $html,
    [['contenido' => $r['pdf'], 'nombre' => $r['nombre']]]
);

volver($idTurno, $ok ? 'ok' : 'error');
