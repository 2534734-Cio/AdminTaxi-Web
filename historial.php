<?php
require __DIR__ . '/includes/auth.php';
requiere_login();

$titulo = 'Historial de servicios';
$pagina = 'historial';

$fecha       = trim($_GET['fecha'] ?? '');
$idConductor = (int)($_GET['conductor'] ?? 0);

$servicios   = [];
$conductores = [];
$errorBD     = false;
$errorFiltro = '';

// Etiqueta y clase CSS de cada estado de servicio.
$estados = [
    'Pendiente'  => ['Pendiente',  'pendiente'],
    'Asignado'   => ['Asignado',   'servicio'],
    'EnCamino'   => ['En camino',  'servicio'],
    'Completado' => ['Completado', 'disponible'],
    'Reasignado' => ['Reasignado', 'reasignado'],
    'Cancelado'  => ['Cancelado',  'averiado'],
];

// La fecha que elige el usuario es hora de Mexico; en la base esta en UTC.
// Se calcula el rango [desde, hasta) de ese dia ya convertido a UTC.
$desdeUtc = $hastaUtc = null;
if ($fecha !== '') {
    $zona = new DateTimeZone(config()['zona_horaria']);
    $d = DateTime::createFromFormat('Y-m-d', $fecha, $zona);
    if ($d && $d->format('Y-m-d') === $fecha) {
        $d->setTime(0, 0, 0);
        $utc   = new DateTimeZone('UTC');
        $desde = clone $d;
        $desde->setTimezone($utc);
        $hasta = clone $d;
        $hasta->modify('+1 day');
        $hasta->setTimezone($utc);
        $desdeUtc = $desde->format('Y-m-d H:i:s');
        $hastaUtc = $hasta->format('Y-m-d H:i:s');
    } else {
        $errorFiltro = 'La fecha no es válida.';
        $fecha = '';
    }
}

try {
    $conductores = db()->query("SELECT IdConductor, Nombre FROM Conductores WHERE Activo = 1 ORDER BY Nombre")->fetchAll();

    $sql = "SELECT TOP 200 s.FechaCreacion, s.Direccion, s.Estado,
                   cl.Nombre AS Cliente, a.NumeroUnidad, co.Nombre AS Conductor
            FROM Servicios s
            LEFT JOIN Clientes cl    ON cl.IdCliente    = s.IdCliente
            LEFT JOIN Conductores co ON co.IdConductor  = s.IdConductor
            LEFT JOIN Automoviles a  ON a.IdAutomovil   = s.IdAutomovil
            WHERE 1 = 1";
    $params = [];
    if ($desdeUtc !== null) {
        $sql .= " AND s.FechaCreacion >= ? AND s.FechaCreacion < ?";
        $params[] = $desdeUtc;
        $params[] = $hastaUtc;
    }
    if ($idConductor > 0) {
        $sql .= " AND s.IdConductor = ?";
        $params[] = $idConductor;
    }
    $sql .= " ORDER BY s.FechaCreacion DESC";

    $st = db()->prepare($sql);
    $st->execute($params);
    $servicios = $st->fetchAll();
} catch (PDOException $ex) {
    $errorBD = true; // RFW-09
}

require __DIR__ . '/includes/header.php';
?>
<h1 class="titulo-pagina">Historial de servicios</h1>
<div class="subtitulo mb-3">Consulta del día y de días anteriores.</div>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php else: ?>

<form method="get" action="historial.php" class="tarjeta filtros mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-sm-4 col-lg-3">
            <label for="fecha" class="form-label">Fecha</label>
            <input type="date" class="form-control" id="fecha" name="fecha" value="<?= e($fecha) ?>">
        </div>
        <div class="col-12 col-sm-5 col-lg-4">
            <label for="conductor" class="form-label">Conductor</label>
            <select class="form-select" id="conductor" name="conductor">
                <option value="0">Todos</option>
                <?php foreach ($conductores as $c): ?>
                    <option value="<?= (int)$c['IdConductor'] ?>" <?= $idConductor === (int)$c['IdConductor'] ? 'selected' : '' ?>>
                        <?= e($c['Nombre']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-12 col-sm-3 col-lg-3 d-flex gap-2">
            <button type="submit" class="btn btn-amarillo">Filtrar</button>
            <a href="historial.php" class="btn btn-outline-secondary">Limpiar</a>
        </div>
    </div>
    <?php if ($errorFiltro): ?>
        <div class="small text-danger mt-2"><?= e($errorFiltro) ?></div>
    <?php endif; ?>
</form>

<div class="tarjeta">
    <?php if (!$servicios): ?>
        <div class="text-secondary py-3">No se encontraron servicios con esos filtros.</div> <!-- RFW-10 -->
    <?php else: ?>
    <div class="table-responsive">
        <table class="table tabla-at">
            <thead>
                <tr><th>Fecha</th><th>Hora</th><th>Cliente</th><th>Dirección</th><th>Unidad</th><th>Conductor</th><th>Estado</th></tr>
            </thead>
            <tbody>
            <?php foreach ($servicios as $s): ?>
                <?php [$textoEstado, $claseEstado] = $estados[$s['Estado']] ?? [$s['Estado'], 'ausente']; ?>
                <tr>
                    <td><?= e(hora_local($s['FechaCreacion'], 'Y-m-d')) ?></td>
                    <td class="unidad"><?= e(hora_local($s['FechaCreacion'])) ?></td>
                    <td><?= e($s['Cliente'] ?? '–') ?></td>
                    <td><?= e($s['Direccion']) ?></td>
                    <td><?= e(unidad_fmt($s['NumeroUnidad'])) ?></td>
                    <td><?= e($s['Conductor'] ?? 'Sin asignar') ?></td>
                    <td><span class="estado <?= e($claseEstado) ?>"><?= e($textoEstado) ?></span></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if (count($servicios) >= 200): ?>
        <div class="small text-secondary mt-2">Se muestran los 200 servicios más recientes. Usa los filtros para acotar la búsqueda.</div>
    <?php endif; ?>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
