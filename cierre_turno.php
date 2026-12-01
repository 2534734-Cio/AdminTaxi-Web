<?php
require __DIR__ . '/includes/auth.php';
requiere_login();

$titulo = 'Cierre de turno';
$pagina = 'cierre';

$idTurno     = (int)($_GET['turno'] ?? 0);
$turnos      = [];
$turno       = null;
$servicios   = [];
$completados = 0;
$incidencias = 0;
$errorBD     = false;

// Etiqueta y clase CSS de cada estado de servicio.
$estados = [
    'Pendiente'  => ['Pendiente',  'pendiente'],
    'Asignado'   => ['Asignado',   'servicio'],
    'EnCamino'   => ['En camino',  'servicio'],
    'Completado' => ['Completado', 'disponible'],
    'Reasignado' => ['Reasignado', 'reasignado'],
    'Cancelado'  => ['Cancelado',  'averiado'],
];

// Texto para el selector de turnos.
function turno_texto(array $t): string {
    $inicio = hora_local($t['FechaInicio'], 'd/m/Y H:i');
    $fin    = $t['FechaCierre'] ? 'cierre ' . hora_local($t['FechaCierre'], 'd/m/Y H:i') : 'en curso';
    return 'Turno ' . (int)$t['IdTurno'] . ' · inicio ' . $inicio . ' · ' . $fin;
}

try {
    // RFW-04: reporte de cierre de turno. Por defecto se muestra el turno mas reciente.
    $turnos = db()->query("SELECT TOP 30 IdTurno, FechaInicio, FechaCierre FROM Turnos ORDER BY IdTurno DESC")->fetchAll();

    if ($turnos) {
        $turno = $turnos[0];
        foreach ($turnos as $t) {
            if ((int)$t['IdTurno'] === $idTurno) {
                $turno = $t;
                break;
            }
        }

        $st = db()->prepare(
            "SELECT s.FechaCreacion, s.Direccion, s.Estado, cl.Nombre AS Cliente, a.NumeroUnidad
             FROM Servicios s
             LEFT JOIN Clientes cl   ON cl.IdCliente   = s.IdCliente
             LEFT JOIN Automoviles a ON a.IdAutomovil  = s.IdAutomovil
             WHERE s.IdTurno = ?
             ORDER BY s.FechaCreacion DESC"
        );
        $st->execute([(int)$turno['IdTurno']]);
        $servicios = $st->fetchAll();

        foreach ($servicios as $s) {
            if ($s['Estado'] === 'Completado') {
                $completados++;
            }
        }

        // Incidencias ocurridas durante el turno.
        $st = db()->prepare(
            "SELECT COUNT(*) AS Total
             FROM Incidencias i
             JOIN Turnos t ON t.IdTurno = ?
             WHERE i.Fecha >= t.FechaInicio AND i.Fecha < COALESCE(t.FechaCierre, SYSDATETIME())"
        );
        $st->execute([(int)$turno['IdTurno']]);
        $incidencias = (int)$st->fetchColumn();
    }
} catch (PDOException $ex) {
    $errorBD = true; // RFW-09
}

require __DIR__ . '/includes/header.php';
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
    <div>
        <h1 class="titulo-pagina">Cierre de turno</h1>
        <div class="subtitulo">Reporte de rendimiento del turno.</div>
    </div>
    <?php if ($turno): ?>
        <div class="d-flex flex-wrap gap-2">
            <a class="btn btn-amarillo" href="cierre_turno_pdf.php?turno=<?= (int)$turno['IdTurno'] ?>">Exportar PDF</a>
            <form method="post" action="cierre_turno_correo.php" class="d-inline">
                <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="turno" value="<?= (int)$turno['IdTurno'] ?>">
                <button type="submit" class="btn btn-outline-secondary">Enviar por correo</button>
            </form>
        </div>
    <?php endif; ?>
</div>

<?php
$avisosCorreo = [
    'ok'         => ['success', 'El reporte se envió a tu correo. Si no lo ves, revisa la carpeta de spam.'],
    'error'      => ['danger',  'No se pudo enviar el correo. Intenta de nuevo.'],
    'config'     => ['warning', 'El envío de correos todavía no está configurado.'],
    'sin_correo' => ['warning', 'Tu cuenta no tiene un correo registrado.'],
    'expiro'     => ['warning', 'La página expiró. Intenta de nuevo.'],
];
$estadoCorreo = $_GET['correo'] ?? '';
if (isset($avisosCorreo[$estadoCorreo])): ?>
    <div class="alert alert-<?= $avisosCorreo[$estadoCorreo][0] ?> py-2"><?= e($avisosCorreo[$estadoCorreo][1]) ?></div>
<?php endif; ?>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php elseif (!$turno): ?>
    <div class="tarjeta text-secondary">Todavía no hay turnos registrados.</div> <!-- RFW-10 -->
<?php else: ?>

<form method="get" action="cierre_turno.php" class="tarjeta filtros mb-3">
    <label for="turno" class="form-label">Turno</label>
    <select class="form-select" id="turno" name="turno" onchange="this.form.submit()">
        <?php foreach ($turnos as $t): ?>
            <option value="<?= (int)$t['IdTurno'] ?>" <?= (int)$t['IdTurno'] === (int)$turno['IdTurno'] ? 'selected' : '' ?>>
                <?= e(turno_texto($t)) ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>

<div class="row g-3 mb-3">
    <div class="col-12 col-sm-4"><div class="tarjeta"><div class="stat-num amarillo"><?= count($servicios) ?></div><div class="stat-txt">Servicios registrados</div></div></div>
    <div class="col-6 col-sm-4"><div class="tarjeta"><div class="stat-num amarillo"><?= $completados ?></div><div class="stat-txt">Completados</div></div></div>
    <div class="col-6 col-sm-4"><div class="tarjeta"><div class="stat-num amarillo"><?= $incidencias ?></div><div class="stat-txt">Incidencias</div></div></div>
</div>

<div class="tarjeta">
    <div class="fw-bold small mb-2 text-uppercase">Servicios del turno</div>
    <?php if (!$servicios): ?>
        <div class="text-secondary py-3">Este turno no tiene servicios registrados.</div> <!-- RFW-10 -->
    <?php else: ?>
    <div class="table-responsive">
        <table class="table tabla-at">
            <thead>
                <tr><th>Hora</th><th>Cliente</th><th>Dirección</th><th>Unidad</th><th>Estado</th></tr>
            </thead>
            <tbody>
            <?php foreach ($servicios as $s): ?>
                <?php [$textoEstado, $claseEstado] = $estados[$s['Estado']] ?? [$s['Estado'], 'ausente']; ?>
                <tr>
                    <td class="unidad"><?= e(hora_local($s['FechaCreacion'])) ?></td>
                    <td><?= e($s['Cliente'] ?? '–') ?></td>
                    <td><?= e($s['Direccion']) ?></td>
                    <td><?= e(unidad_fmt($s['NumeroUnidad'])) ?></td>
                    <td><span class="estado <?= e($claseEstado) ?>"><?= e($textoEstado) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
