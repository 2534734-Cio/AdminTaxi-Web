<?php
require __DIR__ . '/includes/auth.php';

// Si ya inicio sesion, mandarlo al panel.
if (usuario_actual()) {
    header('Location: flotilla.php');
    exit;
}

$error = '';
$erroresGoogle = [
    'google_config'     => 'El inicio de sesión con Google todavía no está configurado.',
    'google_cancelado'  => 'Cancelaste el inicio de sesión con Google.',
    'google_estado'     => 'La sesión de Google expiró. Intenta de nuevo.',
    'google_token'      => 'No se pudo completar el inicio de sesión con Google. Intenta de nuevo.',
    'google_perfil'     => 'No se pudo completar el inicio de sesión con Google. Intenta de nuevo.',
    'google_correo'     => 'El correo de tu cuenta de Google no está verificado.',
    'google_sin_acceso' => 'Esta cuenta de Google no tiene acceso al panel de administración.',
    'bd'                => 'No hay conexión con la base de datos. Intenta de nuevo en unos segundos.',
];
if (isset($_GET['error'])) {
    $error = $erroresGoogle[$_GET['error']] ?? 'No se pudo iniciar sesión.';
}
$aviso = (($_GET['motivo'] ?? '') === 'inactividad') ? 'Tu sesión se cerró por inactividad.' : '';
if (($_GET['ok'] ?? '') === 'clave') {
    $aviso = 'Tu contraseña se actualizó. Ya puedes iniciar sesión.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['csrf'] ?? '';
    if (!hash_equals($_SESSION['csrf'] ?? '', $token)) {
        $error = 'La página expiró. Intenta de nuevo.';
    } else {
        try {
            [$ok, $mensaje] = intentar_login(trim($_POST['usuario'] ?? ''), $_POST['clave'] ?? '');
            if ($ok) {
                header('Location: flotilla.php');
                exit;
            }
            $error = $mensaje;
        } catch (PDOException $ex) {
            // RFW-09: mensaje claro si no hay conexion con la base de datos
            $error = 'No hay conexión con la base de datos. Intenta de nuevo en unos segundos.';
        }
    }
}

// Token nuevo para el formulario (proteccion CSRF).
$_SESSION['csrf'] = bin2hex(random_bytes(16));
?>
<!DOCTYPE html>
<html lang="es" data-bs-theme="dark">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Iniciar sesión · Admin Taxi</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="assets/css/estilo.css" rel="stylesheet">
</head>
<body>
<div class="login-pagina">
    <div class="login-tarjeta">
        <div class="text-center mb-3">
            <span class="logo mb-2">50</span>
            <h1 class="h5 fw-bold mb-0 mt-2">ADMIN TAXI</h1>
            <div class="subtitulo">Radio Taxi Base 50 · Tulancingo, Hgo.</div>
        </div>

        <a href="google_login.php" class="btn btn-google w-100 mb-3">
            <svg width="18" height="18" viewBox="0 0 48 48" aria-hidden="true"><path fill="#EA4335" d="M24 9.5c3.54 0 6.71 1.22 9.21 3.6l6.85-6.85C35.9 2.38 30.47 0 24 0 14.62 0 6.51 5.38 2.56 13.22l7.98 6.19C12.43 13.72 17.74 9.5 24 9.5z"/><path fill="#4285F4" d="M46.98 24.55c0-1.57-.15-3.09-.38-4.55H24v9.02h12.94c-.58 2.96-2.26 5.48-4.78 7.18l7.73 6c4.51-4.18 7.09-10.36 7.09-17.65z"/><path fill="#FBBC05" d="M10.53 28.59c-.48-1.45-.76-2.99-.76-4.59s.27-3.14.76-4.59l-7.98-6.19C.92 16.46 0 20.12 0 24c0 3.88.92 7.54 2.56 10.78l7.97-6.19z"/><path fill="#34A853" d="M24 48c6.48 0 11.93-2.13 15.89-5.81l-7.73-6c-2.15 1.45-4.92 2.3-8.16 2.3-6.26 0-11.57-4.22-13.47-9.91l-7.98 6.19C6.51 42.62 14.62 48 24 48z"/></svg>
            Continuar con Google
        </a>

        <div class="separador"><span>o con usuario y contraseña</span></div>

        <form method="post" action="login.php" autocomplete="off">
            <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">

            <div class="mb-3">
                <label for="usuario" class="form-label">Usuario</label>
                <input type="text" class="form-control" id="usuario" name="usuario" required autofocus
                       value="<?= e($_POST['usuario'] ?? '') ?>">
            </div>
            <div class="mb-3">
                <label for="clave" class="form-label">Contraseña</label>
                <input type="password" class="form-control" id="clave" name="clave" required>
            </div>

            <button type="submit" class="btn btn-amarillo w-100">INGRESAR AL SISTEMA</button>
        </form>

        <div class="text-center mt-3 small"><a href="olvide.php" class="enlace-suave">¿Olvidaste tu contraseña?</a></div>

        <?php if ($error): ?>
            <div class="text-center mt-3 small text-danger"><?= e($error) ?></div>
        <?php endif; ?>
        <?php if ($aviso): ?>
            <div class="text-center mt-3 small text-warning"><?= e($aviso) ?></div>
        <?php endif; ?>

        <div class="text-center mt-3 small" style="color: var(--at-suave)">
            Tres intentos fallidos bloquean el acceso.
        </div>
    </div>
</div>
</body>
</html>
