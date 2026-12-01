<?php
require __DIR__ . '/includes/auth.php';
requiere_login();

$titulo = 'Incidencias reportadas';
$pagina = 'incidencias';

$incidencias = [];
$errorBD     = false;

// Texto y clase CSS de cada tipo de incidencia.
$tipos = [
    'Averia'   => ['Avería',   'averia'],
    'Ausencia' => ['Ausencia', 'ausencia'],
    'Otro'     => ['Otro',     'otro'],
];

try {
    // RFW-06: incidencias reportadas por los conductores (las mas recientes primero).
    $sql = "SELECT TOP 100 i.Fecha, i.Tipo, i.Descripcion, c.Nombre AS Conductor, a.NumeroUnidad
            FROM Incidencias i
            JOIN Conductores c      ON c.IdConductor = i.IdConductor
            LEFT JOIN Automoviles a ON a.IdAutomovil = c.IdAutomovil
            ORDER BY i.Fecha DESC";
    $incidencias = db()->query($sql)->fetchAll();
} catch (PDOException $ex) {
    $errorBD = true; // RFW-09
}

require __DIR__ . '/includes/header.php';
?>
<h1 class="titulo-pagina">Incidencias reportadas</h1>
<div class="subtitulo mb-3">Averías y ausencias enviadas por los conductores desde la app.</div>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php else: ?>
<div class="tarjeta">
    <?php if (!$incidencias): ?>
        <div class="text-secondary py-3">No hay incidencias reportadas.</div> <!-- RFW-10 -->
    <?php else: ?>
        <?php foreach ($incidencias as $i): ?>
            <?php [$textoTipo, $claseTipo] = $tipos[$i['Tipo']] ?? [$i['Tipo'], 'otro']; ?>
            <div class="incidencia <?= e($claseTipo) ?>">
                <strong><?= e($textoTipo) ?></strong>
                · Unidad <?= e(unidad_fmt($i['NumeroUnidad'])) ?>
                · <?= e($i['Conductor']) ?>
                <span class="hora"><?= e(hora_local($i['Fecha'], 'd/m/Y H:i')) ?></span>
                <div><?= e($i['Descripcion'] ?? '') ?></div>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
