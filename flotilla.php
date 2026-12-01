<?php
require __DIR__ . '/includes/auth.php';
requiere_login();

$titulo = 'Estatus de la flotilla';
$pagina = 'flotilla';

$conductores = [];
$errorBD     = false;
$conteo      = ['Disponible' => 0, 'EnServicio' => 0, 'Averiado' => 0, 'Ausente' => 0];

// Etiqueta y clase CSS de cada estado.
$estados = [
    'Disponible' => ['Disponible',  'disponible'],
    'EnServicio' => ['En servicio', 'servicio'],
    'Averiado'   => ['Averiado',    'averiado'],
    'Ausente'    => ['Ausente',     'ausente'],
];

try {
    // RFW-02: estatus actual de la flotilla (con lugar en el rol de salida del turno abierto).
    $sql = "SELECT c.IdConductor, c.Nombre, c.Telefono, c.Estado,
                   a.NumeroUnidad, r.Posicion, r.HoraLlegada
            FROM Conductores c
            LEFT JOIN Automoviles a ON a.IdAutomovil = c.IdAutomovil
            LEFT JOIN RolSalida r ON r.IdConductor = c.IdConductor
                 AND r.HoraSalida IS NULL
                 AND r.IdTurno = (SELECT TOP 1 IdTurno FROM Turnos WHERE FechaCierre IS NULL ORDER BY IdTurno DESC)
            WHERE c.Activo = 1
            ORDER BY CASE WHEN r.Posicion IS NULL THEN 1 ELSE 0 END, r.Posicion, a.NumeroUnidad";
    $conductores = db()->query($sql)->fetchAll();

    foreach ($conductores as $c) {
        if (isset($conteo[$c['Estado']])) {
            $conteo[$c['Estado']]++;
        }
    }
} catch (PDOException $ex) {
    $errorBD = true; // RFW-09
}

require __DIR__ . '/includes/header.php';
?>
<h1 class="titulo-pagina">Estatus de la flotilla</h1>
<div class="subtitulo mb-3">Resumen en vivo de las unidades de Base 50.</div>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php else: ?>

<div class="row g-3 mb-3">
    <div class="col-6 col-lg-3"><div class="tarjeta"><div class="stat-num verde"><?= $conteo['Disponible'] ?></div><div class="stat-txt">Disponibles</div></div></div>
    <div class="col-6 col-lg-3"><div class="tarjeta"><div class="stat-num azul"><?= $conteo['EnServicio'] ?></div><div class="stat-txt">En servicio</div></div></div>
    <div class="col-6 col-lg-3"><div class="tarjeta"><div class="stat-num rojo"><?= $conteo['Averiado'] ?></div><div class="stat-txt">Averiadas</div></div></div>
    <div class="col-6 col-lg-3"><div class="tarjeta"><div class="stat-num gris"><?= $conteo['Ausente'] ?></div><div class="stat-txt">Ausentes</div></div></div>
</div>

<div class="tarjeta">
    <div class="fw-bold small mb-2 text-uppercase">Conductores · consulta rápida</div>
    <?php if (!$conductores): ?>
        <div class="text-secondary py-3">No hay conductores registrados.</div> <!-- RFW-10 -->
    <?php else: ?>
    <div class="table-responsive">
        <table class="table tabla-at">
            <thead>
                <tr><th>Unidad</th><th>Conductor</th><th>Teléfono</th><th>Llegada</th><th>Fila</th><th>Estado</th></tr>
            </thead>
            <tbody>
            <?php foreach ($conductores as $c): ?>
                <?php [$textoEstado, $claseEstado] = $estados[$c['Estado']] ?? [$c['Estado'], 'ausente']; ?>
                <tr>
                    <td class="unidad"><?= e(unidad_fmt($c['NumeroUnidad'])) ?></td>
                    <td><?= e($c['Nombre']) ?></td>
                    <td><?= e(telefono_fmt($c['Telefono'])) ?></td>
                    <td><?= e(hora_local($c['HoraLlegada'])) ?></td>
                    <td><?= $c['Posicion'] !== null ? (int)$c['Posicion'] : '–' ?></td>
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
