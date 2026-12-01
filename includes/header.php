<?php
// Cabecera comun del panel. Cada pagina debe definir antes: $titulo y $pagina
require_once __DIR__ . '/funciones.php';

$menu = [
    'flotilla'    => ['Flotilla',        'flotilla.php'],
    'historial'   => ['Historial',       'historial.php'],
    'cierre'      => ['Cierre de turno', 'cierre_turno.php'],
    'cuotas'      => ['Cuotas de radio', 'cuotas.php'],
    'incidencias' => ['Incidencias',     'incidencias.php'],
];
$segundos = config()['seguridad']['minutos_inactividad'] * 60;

function render_menu(array $menu, string $pagina): void {
    echo '<nav class="nav flex-column gap-1">';
    foreach ($menu as $clave => [$texto, $url]) {
        $activo = ($clave === $pagina) ? ' activo' : '';
        echo '<a class="nav-link enlace-menu' . $activo . '" href="' . e($url) . '">' . e($texto) . '</a>';
    }
    echo '<a class="nav-link enlace-menu" href="logout.php">Cerrar sesión</a>';
    echo '</nav>';
}

// Pie del menu: foto y nombre de quien inicio sesion.
function render_pie(?array $u): void {
    $nombre = $u['nombre'] ?? 'Administrador';
    $foto   = $u['foto'] ?? '';
    echo '<div class="pie-menu mt-auto">';
    echo '<div class="d-flex align-items-center gap-2 mb-2">';
    if ($foto !== '') {
        echo '<img class="avatar" src="' . e($foto) . '" alt="" referrerpolicy="no-referrer">';
    } else {
        echo '<span class="avatar avatar-letra">' . e(mb_strtoupper(mb_substr($nombre, 0, 1))) . '</span>';
    }
    echo '<div><div class="text-light">' . e($nombre) . '</div>Administrador</div>';
    echo '</div>';
    echo '<div class="mb-2"><a href="cambiar_password.php" class="enlace-suave">Cambiar contraseña</a></div>';
    echo 'Sesión se cierra por inactividad';
    echo '</div>';
}
$usuarioPanel = usuario_actual();
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta http-equiv="refresh" content="<?= $segundos + 5 ?>;url=logout.php?motivo=inactividad">
    <title><?= e($titulo) ?> · Admin Taxi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/estilo.css" rel="stylesheet">
</head>
<body>

<!-- Barra superior (solo en pantallas chicas) -->
<div class="barra-movil d-md-none">
    <button class="btn btn-sm btn-outline-secondary" type="button"
            data-bs-toggle="offcanvas" data-bs-target="#menuMovil" aria-label="Abrir menú">☰</button>
    <span class="logo">50</span>
    <strong>ADMIN TAXI</strong>
</div>

<!-- Menu para pantallas chicas -->
<div class="offcanvas offcanvas-start menu-lateral" tabindex="-1" id="menuMovil">
    <div class="offcanvas-header">
        <div class="marca"><span class="logo">50</span><strong>ADMIN TAXI</strong></div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Cerrar"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
        <?php render_menu($menu, $pagina); ?>
        <?php render_pie($usuarioPanel); ?>
    </div>
</div>

<div class="diseno">
    <!-- Menu para pantallas grandes -->
    <aside class="menu-lateral d-none d-md-flex flex-column">
        <div class="marca mb-4"><span class="logo">50</span><strong>ADMIN TAXI</strong></div>
        <?php render_menu($menu, $pagina); ?>
        <?php render_pie($usuarioPanel); ?>
    </aside>

    <main class="contenido">
