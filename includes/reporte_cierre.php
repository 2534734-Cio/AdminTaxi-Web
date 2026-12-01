<?php
// Genera el PDF del reporte de cierre de turno con Dompdf.
// Devuelve ['pdf' => contenido, 'nombre' => archivo.pdf, 'turno' => datos] o null si el turno no existe.
// Lanza PDOException si falla la base y RuntimeException si falta Dompdf.
require_once __DIR__ . '/db.php';

function reporte_cierre_pdf(int $idTurno): ?array {
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!file_exists($autoload)) {
        throw new RuntimeException('Falta instalar Dompdf (composer).');
    }
    require_once $autoload;

    $estados = [
        'Pendiente' => 'Pendiente', 'Asignado' => 'Asignado', 'EnCamino' => 'En camino',
        'Completado' => 'Completado', 'Reasignado' => 'Reasignado', 'Cancelado' => 'Cancelado',
    ];
    $tipos = ['Averia' => 'Avería', 'Ausencia' => 'Ausencia', 'Otro' => 'Otro'];

    $st = db()->prepare("SELECT IdTurno, FechaInicio, FechaCierre FROM Turnos WHERE IdTurno = ?");
    $st->execute([$idTurno]);
    $turno = $st->fetch();
    if (!$turno) {
        return null;
    }

    $st = db()->prepare(
        "SELECT s.FechaCreacion, s.Direccion, s.Estado, cl.Nombre AS Cliente, a.NumeroUnidad, co.Nombre AS Conductor
         FROM Servicios s
         LEFT JOIN Clientes cl    ON cl.IdCliente   = s.IdCliente
         LEFT JOIN Automoviles a  ON a.IdAutomovil  = s.IdAutomovil
         LEFT JOIN Conductores co ON co.IdConductor = s.IdConductor
         WHERE s.IdTurno = ?
         ORDER BY s.FechaCreacion"
    );
    $st->execute([$idTurno]);
    $servicios = $st->fetchAll();

    $st = db()->prepare(
        "SELECT i.Fecha, i.Tipo, i.Descripcion, c.Nombre AS Conductor, a.NumeroUnidad
         FROM Incidencias i
         JOIN Turnos t           ON t.IdTurno = ?
         JOIN Conductores c      ON c.IdConductor = i.IdConductor
         LEFT JOIN Automoviles a ON a.IdAutomovil = c.IdAutomovil
         WHERE i.Fecha >= t.FechaInicio AND i.Fecha < COALESCE(t.FechaCierre, SYSDATETIME())
         ORDER BY i.Fecha"
    );
    $st->execute([$idTurno]);
    $incidencias = $st->fetchAll();

    $completados = 0;
    foreach ($servicios as $s) {
        if ($s['Estado'] === 'Completado') {
            $completados++;
        }
    }

    $inicio   = hora_local($turno['FechaInicio'], 'd/m/Y H:i');
    $cierre   = $turno['FechaCierre'] ? hora_local($turno['FechaCierre'], 'd/m/Y H:i') : 'Turno en curso';
    $generado = (new DateTime('now', new DateTimeZone(config()['zona_horaria'])))->format('d/m/Y H:i');
    $usuario  = function_exists('usuario_actual') ? usuario_actual() : null;
    $quien    = $usuario['nombre'] ?? '';

    ob_start();
    ?>
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #222; }
    h1 { font-size: 18px; margin: 0; }
    h2 { font-size: 13px; margin: 14px 0 6px 0; }
    .sub { color: #666; margin-bottom: 10px; }
    .marca { background: #f5b400; color: #111; font-weight: bold; padding: 4px 8px; }
    table { width: 100%; border-collapse: collapse; }
    th { background: #eeeeee; text-align: left; font-size: 9px; text-transform: uppercase; }
    th, td { border: 1px solid #cccccc; padding: 4px 6px; }
    .resumen td { text-align: center; font-size: 11px; }
    .num { font-size: 20px; font-weight: bold; }
</style>
</head>
<body>
    <h1><span class="marca">50</span> ADMIN TAXI · Radio Taxi Base 50</h1>
    <div class="sub">Reporte de cierre de turno · Tulancingo de Bravo, Hgo.</div>

    <table>
        <tr><th>Turno</th><th>Inicio</th><th>Cierre</th></tr>
        <tr><td><?= (int)$turno['IdTurno'] ?></td><td><?= e($inicio) ?></td><td><?= e($cierre) ?></td></tr>
    </table>

    <h2>Resumen</h2>
    <table class="resumen">
        <tr><th>Servicios registrados</th><th>Completados</th><th>Incidencias</th></tr>
        <tr>
            <td><span class="num"><?= count($servicios) ?></span></td>
            <td><span class="num"><?= $completados ?></span></td>
            <td><span class="num"><?= count($incidencias) ?></span></td>
        </tr>
    </table>

    <h2>Servicios del turno</h2>
    <?php if (!$servicios): ?>
        <p>Este turno no tiene servicios registrados.</p>
    <?php else: ?>
    <table>
        <tr><th>Hora</th><th>Cliente</th><th>Dirección</th><th>Unidad</th><th>Conductor</th><th>Estado</th></tr>
        <?php foreach ($servicios as $s): ?>
        <tr>
            <td><?= e(hora_local($s['FechaCreacion'])) ?></td>
            <td><?= e($s['Cliente'] ?? '-') ?></td>
            <td><?= e($s['Direccion']) ?></td>
            <td><?= e(unidad_fmt($s['NumeroUnidad'])) ?></td>
            <td><?= e($s['Conductor'] ?? 'Sin asignar') ?></td>
            <td><?= e($estados[$s['Estado']] ?? $s['Estado']) ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <?php if ($incidencias): ?>
    <h2>Incidencias del turno</h2>
    <table>
        <tr><th>Hora</th><th>Tipo</th><th>Unidad</th><th>Conductor</th><th>Descripción</th></tr>
        <?php foreach ($incidencias as $i): ?>
        <tr>
            <td><?= e(hora_local($i['Fecha'])) ?></td>
            <td><?= e($tipos[$i['Tipo']] ?? $i['Tipo']) ?></td>
            <td><?= e(unidad_fmt($i['NumeroUnidad'])) ?></td>
            <td><?= e($i['Conductor']) ?></td>
            <td><?= e($i['Descripcion'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>

    <p class="sub" style="margin-top: 14px">Generado el <?= e($generado) ?><?= $quien !== '' ? ' por ' . e($quien) : '' ?>.</p>
</body>
</html>
    <?php
    $html = ob_get_clean();

    $opciones = new \Dompdf\Options();
    $opciones->set('defaultFont', 'DejaVu Sans');
    $opciones->set('isRemoteEnabled', false);

    $pdf = new \Dompdf\Dompdf($opciones);
    $pdf->loadHtml($html, 'UTF-8');
    $pdf->setPaper('A4', 'portrait');
    $pdf->render();

    return [
        'pdf'    => $pdf->output(),
        'nombre' => 'cierre_turno_' . (int)$turno['IdTurno'] . '.pdf',
        'turno'  => $turno,
    ];
}
