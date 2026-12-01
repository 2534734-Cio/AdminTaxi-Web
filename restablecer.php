<?php
// Paso 2 de la recuperacion: el usuario llega desde el enlace del correo y crea su contrasena nueva.
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/recuperacion.php';
require __DIR__ . '/includes/vista_simple.php';

$token = $_GET['t'] ?? $_POST['t'] ?? '';
$u     = null;
$error = '';
$errorBD = false;

try {
    $u = validar_token_recuperacion($token);

    if ($u && $_SERVER['REQUEST_METHOD'] === 'POST') {
        $nueva = $_POST['nueva'] ?? '';
        $conf  = $_POST['confirmar'] ?? '';
        if (!csrf_valido($_POST['csrf'] ?? '')) {
            $error = 'La página expiró. Intenta de nuevo.';
        } elseif ($nueva !== $conf) {
            $error = 'Las contraseñas no coinciden.';
        } elseif (($msg = validar_politica_clave($nueva)) !== null) {
            $error = $msg;
        } else {
            guardar_clave((int)$u['IdUsuario'], $nueva);
            header('Location: login.php?ok=clave');
            exit;
        }
    }
} catch (PDOException $ex) {
    $errorBD = true;
}

vista_simple_inicio('Nueva contraseña');
?>
<?php if ($errorBD): ?>
    <p class="small text-center text-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</p>
<?php elseif (!$u): ?>
    <p class="small text-center">El enlace no es válido o ya expiró.</p>
    <a href="olvide.php" class="btn btn-amarillo w-100 mt-2">Solicitar un enlace nuevo</a>
<?php else: ?>
    <form method="post" action="restablecer.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <input type="hidden" name="t" value="<?= e($token) ?>">
        <div class="mb-3">
            <label for="nueva" class="form-label">Contraseña nueva</label>
            <input type="password" class="form-control" id="nueva" name="nueva" required minlength="8" autofocus>
        </div>
        <div class="mb-3">
            <label for="confirmar" class="form-label">Confirmar contraseña</label>
            <input type="password" class="form-control" id="confirmar" name="confirmar" required minlength="8">
        </div>
        <div class="small mb-3" style="color: var(--at-suave)">Mínimo 8 caracteres, con letras y números.</div>
        <button type="submit" class="btn btn-amarillo w-100">GUARDAR CONTRASEÑA</button>
    </form>
    <?php if ($error): ?>
        <div class="text-center mt-3 small text-danger"><?= e($error) ?></div>
    <?php endif; ?>
<?php endif; ?>
<?php vista_simple_fin(); ?>
