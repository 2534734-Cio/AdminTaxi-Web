<?php
// Recuperacion de contrasena con un enlace firmado (no requiere tablas nuevas en la base).
// El enlace trae: id del usuario, hora de expiracion y una firma (HMAC) que incluye la
// contrasena actual: en cuanto la contrasena cambia, el enlace deja de servir.
require_once __DIR__ . '/db.php';

function clave_recuperacion(): string {
    $c = config();
    return hash('sha256', ($c['db']['clave'] ?? '') . '|' . ($c['google']['client_secret'] ?? '') . '|recuperacion');
}

function crear_token_recuperacion(int $idUsuario, ?string $passwordHash): string {
    $expira  = time() + 3600; // 60 minutos
    $payload = $idUsuario . '.' . $expira;
    $firma   = hash_hmac('sha256', $payload . '.' . ($passwordHash ?? ''), clave_recuperacion());
    return $payload . '.' . $firma;
}

// Devuelve el usuario si el enlace es valido y no ha expirado; si no, null.
function validar_token_recuperacion(string $token): ?array {
    $partes = explode('.', $token);
    if (count($partes) !== 3 || !ctype_digit($partes[0]) || !ctype_digit($partes[1])) {
        return null;
    }
    [$id, $expira, $firma] = $partes;
    if ((int)$expira < time()) {
        return null;
    }

    $st = db()->prepare("SELECT IdUsuario, NombreUsuario, Correo, PasswordHash, Rol, Activo FROM Usuarios WHERE IdUsuario = ?");
    $st->execute([(int)$id]);
    $u = $st->fetch();
    if (!$u || $u['Rol'] !== 'Administrador' || !$u['Activo']) {
        return null;
    }

    $esperada = hash_hmac('sha256', $id . '.' . $expira . '.' . ($u['PasswordHash'] ?? ''), clave_recuperacion());
    return hash_equals($esperada, $firma) ? $u : null;
}

// Reglas de la contrasena nueva. Devuelve el mensaje de error o null si esta bien.
function validar_politica_clave(string $clave): ?string {
    if (strlen($clave) < 8) {
        return 'La contraseña debe tener al menos 8 caracteres.';
    }
    if (!preg_match('/[A-Za-z]/', $clave) || !preg_match('/\d/', $clave)) {
        return 'La contraseña debe incluir letras y números.';
    }
    return null;
}

function guardar_clave(int $idUsuario, string $clave): void {
    db()->prepare("UPDATE Usuarios SET PasswordHash = ?, IntentosFallidos = 0, BloqueadoHasta = NULL WHERE IdUsuario = ?")
        ->execute([password_hash($clave, PASSWORD_DEFAULT), $idUsuario]);
}
