<?php
// Paso 1 de la recuperacion: el usuario escribe su correo y se le manda un enlace.
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/recuperacion.php';
require __DIR__ . '/includes/correo.php';
require __DIR__ . '/includes/vista_simple.php';

if (usuario_actual()) {
    header('Location: flotilla.php');
    exit;
}

$enviado = false;
$error   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_valido($_POST['csrf'] ?? '')) {
        $error = 'La página expiró. Intenta de nuevo.';
    } elseif (!correo_configurado()) {
        $error = 'El envío de correos todavía no está configurado.';
    } else {
        $correo = trim($_POST['correo'] ?? '');
        try {
            // Maximo un correo por minuto desde el mismo navegador.
            if ($correo !== '' && time() - ($_SESSION['ultimo_correo_rec'] ?? 0) >= 60) {
                $_SESSION['ultimo_correo_rec'] = time();

                $st = db()->prepare("SELECT IdUsuario, PasswordHash, Rol, Activo FROM Usuarios WHERE Correo = ?");
                $st->execute([$correo]);
                $u = $st->fetch();

                if ($u && $u['Rol'] === 'Administrador' && $u['Activo']) {
                    $token  = crear_token_recuperacion((int)$u['IdUsuario'], $u['PasswordHash']);
                    $base   = rtrim(config()['url_base'] ?? 'http://localhost/admintaxi', '/');
                    $enlace = $base . '/restablecer.php?t=' . urlencode($token);
                    $html = '<p>Hola,</p>'
                          . '<p>Recibimos una solicitud para restablecer tu contraseña de <strong>Admin Taxi</strong>.</p>'
                          . '<p><a href="' . e($enlace) . '">Crear una contraseña nueva</a></p>'
                          . '<p>Este enlace es válido por 60 minutos. Si no lo solicitaste, ignora este mensaje: tu contraseña no cambiará.</p>';
                    enviar_correo($correo, 'Restablecer tu contraseña · Admin Taxi', $html);
                }
            }
            // Siempre el mismo mensaje, exista o no el correo (no se revela quien tiene cuenta).
            $enviado = true;
        } catch (PDOException $ex) {
            $error = 'No hay conexión con la base de datos. Intenta de nuevo en unos segundos.';
        }
    }
}

vista_simple_inicio('Recuperar contraseña');
?>
<?php if ($enviado): ?>
    <p class="small text-center">Si el correo está registrado como administrador, te enviamos un enlace para crear una contraseña nueva. Revisa tu bandeja de entrada (y la carpeta de spam).</p>
    <a href="login.php" class="btn btn-amarillo w-100 mt-2">Volver al inicio de sesión</a>
<?php else: ?>
    <p class="small text-center" style="color: var(--at-suave)">Escribe el correo de tu cuenta y te enviaremos un enlace para crear una contraseña nueva.</p>
    <form method="post" action="olvide.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <div class="mb-3">
            <label for="correo" class="form-label">Correo</label>
            <input type="email" class="form-control" id="correo" name="correo" required autofocus>
        </div>
        <button type="submit" class="btn btn-amarillo w-100">ENVIAR ENLACE</button>
    </form>
    <?php if ($error): ?>
        <div class="text-center mt-3 small text-danger"><?= e($error) ?></div>
    <?php endif; ?>
    <div class="text-center mt-3 small"><a href="login.php" class="enlace-suave">← Volver al inicio de sesión</a></div>
<?php endif; ?>
<?php vista_simple_fin(); ?>
