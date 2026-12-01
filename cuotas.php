<?php
require __DIR__ . '/includes/auth.php';
requiere_login();

$titulo = 'Cuotas de pago de radio';
$pagina = 'cuotas';

// La cuota es SEMANAL (lunes a domingo). Se calcula la semana de la fecha elegida
// (por defecto hoy, en hora de Mexico).
$zona  = new DateTimeZone(config()['zona_horaria']);
$fecha = trim($_GET['fecha'] ?? $_POST['fecha'] ?? '');
$d = DateTime::createFromFormat('Y-m-d', $fecha, $zona);
if (!$d || $d->format('Y-m-d') !== $fecha) {
    $d = new DateTime('today', $zona);
}
$d->setTime(0, 0, 0);

$lunes = clone $d;
$lunes->modify('-' . ((int)$d->format('N') - 1) . ' days');
$domingo = clone $lunes;
$domingo->modify('+6 days');
$siguiente = clone $lunes;
$siguiente->modify('+7 days');
$anterior = clone $lunes;
$anterior->modify('-7 days');

$semanaInicio    = $lunes->format('Y-m-d');
$semanaSiguiente = $siguiente->format('Y-m-d');

$cuotas     = [];
$pagadas    = 0;
$pendientes = 0;
$errorBD    = false;
$mensaje    = '';

// Acciones: registrar pago, deshacer pago o generar las cuotas de la semana.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido($_POST['csrf'] ?? '')) {
        $mensaje = 'La página expiró. Intenta de nuevo.';
    } else {
        try {
            $accion = $_POST['accion'] ?? '';
            if ($accion === 'pagar') {
                db()->prepare("UPDATE CuotasRadio SET Pagada = 1, FechaPago = SYSDATETIME() WHERE IdCuota = ?")
                    ->execute([(int)($_POST['id'] ?? 0)]);
            } elseif ($accion === 'deshacer') {
                db()->prepare("UPDATE CuotasRadio SET Pagada = 0, FechaPago = NULL WHERE IdCuota = ?")
                    ->execute([(int)($_POST['id'] ?? 0)]);
            } elseif ($accion === 'generar') {
                // Crea la cuota de la semana (con fecha = lunes) para cada conductor activo que no la tenga.
                $monto = (string)(config()['cuota_radio'] ?? 100);
                db()->prepare(
                    "INSERT INTO CuotasRadio (IdConductor, FechaCuota, Monto, Pagada)
                     SELECT c.IdConductor, CAST(? AS DATE), CAST(? AS DECIMAL(10,2)), 0
                     FROM Conductores c
                     WHERE c.Activo = 1
                       AND NOT EXISTS (SELECT 1 FROM CuotasRadio q
                                       WHERE q.IdConductor = c.IdConductor
                                         AND q.FechaCuota >= CAST(? AS DATE)
                                         AND q.FechaCuota <  CAST(? AS DATE))"
                )->execute([$semanaInicio, $monto, $semanaInicio, $semanaSiguiente]);
            }
            header('Location: cuotas.php?fecha=' . urlencode($semanaInicio));
            exit;
        } catch (PDOException $ex) {
            $errorBD = true;
        }
    }
}

if (!$errorBD) {
    try {
        $st = db()->prepare(
            "SELECT q.IdCuota, q.Monto, q.Pagada, c.Nombre, a.NumeroUnidad
             FROM CuotasRadio q
             JOIN Conductores c      ON c.IdConductor = q.IdConductor
             LEFT JOIN Automoviles a ON a.IdAutomovil = c.IdAutomovil
             WHERE q.FechaCuota >= CAST(? AS DATE) AND q.FechaCuota < CAST(? AS DATE)
             ORDER BY a.NumeroUnidad, c.Nombre"
        );
        $st->execute([$semanaInicio, $semanaSiguiente]);
        $cuotas = $st->fetchAll();
        foreach ($cuotas as $q) {
            if ((int)$q['Pagada'] === 1) { $pagadas++; } else { $pendientes++; }
        }
    } catch (PDOException $ex) {
        $errorBD = true; // RFW-09
    }
}

// Muestra 100 en lugar de 100.00
function monto_fmt($monto): string {
    $n = number_format((float)$monto, 2, '.', ',');
    return '$' . rtrim(rtrim($n, '0'), '.');
}

require __DIR__ . '/includes/header.php';
?>
<h1 class="titulo-pagina">Cuotas de “pago de radio”</h1>
<div class="subtitulo mb-3">Control de la cuota semanal por conductor.</div>

<?php if ($mensaje): ?>
    <div class="alert alert-warning"><?= e($mensaje) ?></div>
<?php endif; ?>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php else: ?>

<form method="get" action="cuotas.php" class="tarjeta filtros mb-3">
    <div class="row g-3 align-items-end">
        <div class="col-12 col-sm-5 col-lg-3">
            <label for="fecha" class="form-label">Semana que contiene el día</label>
            <input type="date" class="form-control" id="fecha" name="fecha" value="<?= e($d->format('Y-m-d')) ?>">
        </div>
        <div class="col-12 col-sm-7 d-flex flex-wrap gap-2">
            <button type="submit" class="btn btn-amarillo">Consultar</button>
            <a class="btn btn-outline-secondary" href="cuotas.php?fecha=<?= e($anterior->format('Y-m-d')) ?>">← Semana anterior</a>
            <a class="btn btn-outline-secondary" href="cuotas.php?fecha=<?= e($siguiente->format('Y-m-d')) ?>">Semana siguiente →</a>
        </div>
    </div>
    <div class="small mt-2" style="color: var(--at-suave)">
        Semana del <?= e($lunes->format('d/m/Y')) ?> al <?= e($domingo->format('d/m/Y')) ?>
    </div>
</form>

<div class="row g-3 mb-3">
    <div class="col-6"><div class="tarjeta"><div class="stat-num verde"><?= $pagadas ?></div><div class="stat-txt">Pagadas</div></div></div>
    <div class="col-6"><div class="tarjeta"><div class="stat-num rojo"><?= $pendientes ?></div><div class="stat-txt">Pendientes</div></div></div>
</div>

<div class="tarjeta">
    <?php if (!$cuotas): ?>
        <div class="text-secondary py-2">No hay cuotas registradas para esta semana.</div> <!-- RFW-10 -->
        <form method="post" action="cuotas.php" class="mt-2">
            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="accion" value="generar">
            <input type="hidden" name="fecha" value="<?= e($semanaInicio) ?>">
            <button type="submit" class="btn btn-amarillo btn-sm">Generar cuotas de esta semana</button>
        </form>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table tabla-at">
            <thead>
                <tr><th>Unidad</th><th>Conductor</th><th>Cuota</th><th>Estado</th><th></th></tr>
            </thead>
            <tbody>
            <?php foreach ($cuotas as $q): ?>
                <?php $pagada = ((int)$q['Pagada'] === 1); ?>
                <tr>
                    <td class="unidad"><?= e(unidad_fmt($q['NumeroUnidad'])) ?></td>
                    <td><?= e($q['Nombre']) ?></td>
                    <td><?= e(monto_fmt($q['Monto'])) ?></td>
                    <td><span class="estado <?= $pagada ? 'disponible' : 'averiado' ?>"><?= $pagada ? 'Pagado' : 'Pendiente' ?></span></td>
                    <td class="text-end">
                        <form method="post" action="cuotas.php" class="d-inline">
                            <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
                            <input type="hidden" name="accion" value="<?= $pagada ? 'deshacer' : 'pagar' ?>">
                            <input type="hidden" name="id" value="<?= (int)$q['IdCuota'] ?>">
                            <input type="hidden" name="fecha" value="<?= e($semanaInicio) ?>">
                            <button type="submit" class="btn btn-sm btn-tabla"><?= $pagada ? 'Deshacer' : 'Registrar pago' ?></button>
                        </form>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
