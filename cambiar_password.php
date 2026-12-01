<?php
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/recuperacion.php';
requiere_login();

$titulo = 'Cambiar contraseña';
$pagina = 'cuenta';

$usuario    = usuario_actual();
$hash       = null;
$tieneClave = false;
$error      = '';
$exito      = '';
$errorBD    = false;

try {
    $st = db()->prepare("SELECT PasswordHash FROM Usuarios WHERE IdUsuario = ?");
    $st->execute([$usuario['id']]);
    $hash       = $st->fetchColumn();
    $tieneClave = !empty($hash);

    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $actual = $_POST['actual'] ?? '';
        $nueva  = $_POST['nueva'] ?? '';
        $conf   = $_POST['confirmar'] ?? '';

        if (!csrf_valido($_POST['csrf'] ?? '')) {
            $error = 'La página expiró. Intenta de nuevo.';
        } elseif ($tieneClave && !password_verify($actual, $hash)) {
            $error = 'La contraseña actual no es correcta.';
        } elseif ($nueva !== $conf) {
            $error = 'Las contraseñas no coinciden.';
        } elseif (($msg = validar_politica_clave($nueva)) !== null) {
            $error = $msg;
        } else {
            guardar_clave((int)$usuario['id'], $nueva);
            $tieneClave = true;
            $exito = 'Tu contraseña se actualizó correctamente.';
        }
    }
} catch (PDOException $ex) {
    $errorBD = true;
}

require __DIR__ . '/includes/header.php';
?>
<h1 class="titulo-pagina">Cambiar contraseña</h1>
<div class="subtitulo mb-3">Con tu contraseña también puedes entrar sin usar Google.</div>

<?php if ($errorBD): ?>
    <div class="alert alert-danger">No hay conexión con la base de datos. Intenta de nuevo en unos segundos.</div>
<?php else: ?>
<div class="tarjeta filtros" style="max-width: 460px">
    <?php if ($exito): ?><div class="alert alert-success py-2"><?= e($exito) ?></div><?php endif; ?>
    <?php if ($error): ?><div class="alert alert-danger py-2"><?= e($error) ?></div><?php endif; ?>

    <form method="post" action="cambiar_password.php" autocomplete="off">
        <input type="hidden" name="csrf" value="<?= e(csrf_token()) ?>">
        <?php if ($tieneClave): ?>
        <div class="mb-3">
            <label for="actual" class="form-label">Contraseña actual</label>
            <input type="password" class="form-control" id="actual" name="actual" required>
        </div>
        <?php endif; ?>
        <div class="mb-3">
            <label for="nueva" class="form-label">Contraseña nueva</label>
            <input type="password" class="form-control" id="nueva" name="nueva" required minlength="8">
        </div>
        <div class="mb-3">
            <label for="confirmar" class="form-label">Confirmar contraseña nueva</label>
            <input type="password" class="form-control" id="confirmar" name="confirmar" required minlength="8">
        </div>
        <div class="small mb-3" style="color: var(--at-suave)">Mínimo 8 caracteres, con letras y números.</div>
        <button type="submit" class="btn btn-amarillo">Guardar contraseña</button>
    </form>
</div>
<?php endif; ?>

<?php require __DIR__ . '/includes/footer.php'; ?>
