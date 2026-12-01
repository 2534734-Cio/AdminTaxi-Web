<?php
require_once __DIR__ . '/db.php';

date_default_timezone_set(config()['zona_horaria']);

if (session_status() === PHP_SESSION_NONE) {
    // En Railway el HTTPS lo maneja un proxy, que avisa con X-Forwarded-Proto.
    $esHttps = !empty($_SERVER['HTTPS']) || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $esHttps,
    ]);
    session_start();
}

function usuario_actual(): ?array {
    return $_SESSION['usuario'] ?? null;
}

// Pone esto al inicio de cada pagina protegida.
// RFW-08: si pasa el tiempo de inactividad, cierra la sesion.
function requiere_login(): void {
    if (usuario_actual() === null) {
        header('Location: login.php');
        exit;
    }
    $limite = config()['seguridad']['minutos_inactividad'] * 60;
    if (time() - ($_SESSION['ultimo_acceso'] ?? 0) > $limite) {
        cerrar_sesion();
        header('Location: login.php?motivo=inactividad');
        exit;
    }
    $_SESSION['ultimo_acceso'] = time();
}

function cerrar_sesion(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

// Devuelve [true, ''] si entro, o [false, 'mensaje'] si no.
// RFW-01 (login) y RFW-07 (bloqueo tras 3 intentos fallidos).
function intentar_login(string $nombre, string $clave): array {
    $cfg = config()['seguridad'];
    $db  = db();

    $st = $db->prepare(
        "SELECT IdUsuario, NombreUsuario, PasswordHash, Rol, Activo, IntentosFallidos,
                CASE WHEN BloqueadoHasta IS NOT NULL AND BloqueadoHasta > SYSDATETIME()
                     THEN DATEDIFF(MINUTE, SYSDATETIME(), BloqueadoHasta) + 1
                     ELSE 0 END AS MinutosBloqueo
         FROM Usuarios
         WHERE NombreUsuario = ?"
    );
    $st->execute([$nombre]);
    $u = $st->fetch();

    $generico = 'Usuario o contraseña incorrectos.';

    // Solo el administrador entra a la app web.
    if (!$u || $u['Rol'] !== 'Administrador' || !$u['Activo'] || empty($u['PasswordHash'])) {
        return [false, $generico];
    }

    if ((int)$u['MinutosBloqueo'] > 0) {
        return [false, "Acceso bloqueado por intentos fallidos. Intenta de nuevo en {$u['MinutosBloqueo']} minuto(s)."];
    }

    if (password_verify($clave, $u['PasswordHash'])) {
        $db->prepare("UPDATE Usuarios SET IntentosFallidos = 0, BloqueadoHasta = NULL WHERE IdUsuario = ?")
           ->execute([$u['IdUsuario']]);
        session_regenerate_id(true);
        $_SESSION['usuario'] = [
            'id'     => (int)$u['IdUsuario'],
            'nombre' => $u['NombreUsuario'],
            'rol'    => $u['Rol'],
        ];
        $_SESSION['ultimo_acceso'] = time();
        return [true, ''];
    }

    $intentos = (int)$u['IntentosFallidos'] + 1;
    if ($intentos >= $cfg['max_intentos']) {
        $db->prepare("UPDATE Usuarios SET IntentosFallidos = 0, BloqueadoHasta = DATEADD(MINUTE, CAST(? AS INT), SYSDATETIME()) WHERE IdUsuario = ?")
           ->execute([$cfg['minutos_bloqueo'], $u['IdUsuario']]);
        return [false, "Demasiados intentos fallidos. Acceso bloqueado por {$cfg['minutos_bloqueo']} minutos."];
    }

    $db->prepare("UPDATE Usuarios SET IntentosFallidos = ? WHERE IdUsuario = ?")
       ->execute([$intentos, $u['IdUsuario']]);
    return [false, "$generico Intento $intentos de {$cfg['max_intentos']}."];
}

// Proteccion CSRF para los formularios del panel (botones que modifican datos).
function csrf_token(): string {
    if (empty($_SESSION['csrf_panel'])) {
        $_SESSION['csrf_panel'] = bin2hex(random_bytes(16));
    }
    return $_SESSION['csrf_panel'];
}

function csrf_valido(?string $token): bool {
    return hash_equals($_SESSION['csrf_panel'] ?? '', $token ?? '');
}
