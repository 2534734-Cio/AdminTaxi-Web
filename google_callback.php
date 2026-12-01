<?php
// Paso 2: Google regresa aqui con un "code". Lo cambiamos por los datos de la cuenta
// y solo dejamos entrar si el correo esta registrado como Administrador.
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/google.php';

function volver(string $codigo): never {
    header('Location: login.php?error=' . urlencode($codigo));
    exit;
}

$g = google_config();
if (!$g) {
    volver('google_config');
}
if (isset($_GET['error'])) {
    volver('google_cancelado');
}

// Verificar "state"
$esperado = $_SESSION['google_state'] ?? '';
unset($_SESSION['google_state']);
$recibido = $_GET['state'] ?? '';
if ($esperado === '' || !hash_equals($esperado, $recibido) || empty($_GET['code'])) {
    volver('google_estado');
}

// Cambiar el code por un access_token
[$ok, $token] = google_curl('https://oauth2.googleapis.com/token', [
    CURLOPT_POST       => true,
    CURLOPT_POSTFIELDS => http_build_query([
        'code'          => $_GET['code'],
        'client_id'     => $g['client_id'],
        'client_secret' => $g['client_secret'],
        'redirect_uri'  => $g['redirect_uri'],
        'grant_type'    => 'authorization_code',
    ]),
]);
if (!$ok || empty($token['access_token'])) {
    error_log('Google token: ' . (is_string($token) ? $token : json_encode($token)));
    volver('google_token');
}

// Pedir los datos de la cuenta (correo, nombre, foto)
[$ok, $info] = google_curl('https://openidconnect.googleapis.com/v1/userinfo', [
    CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token['access_token']],
]);
if (!$ok || empty($info['email']) || empty($info['sub'])) {
    error_log('Google userinfo: ' . (is_string($info) ? $info : json_encode($info)));
    volver('google_perfil');
}
if (empty($info['email_verified'])) {
    volver('google_correo');
}

try {
    $db = db();
    $st = $db->prepare("SELECT IdUsuario, NombreUsuario, Rol, Activo, GoogleId FROM Usuarios WHERE Correo = ?");
    $st->execute([$info['email']]);
    $u = $st->fetch();

    // Solo entran los correos registrados como Administrador activo.
    if (!$u || $u['Rol'] !== 'Administrador' || !$u['Activo']) {
        volver('google_sin_acceso');
    }
    // Si la cuenta ya estaba ligada a otra cuenta de Google, no se permite.
    if (!empty($u['GoogleId']) && $u['GoogleId'] !== $info['sub']) {
        volver('google_sin_acceso');
    }
    // Primer ingreso: ligar la cuenta de Google con el usuario.
    if (empty($u['GoogleId'])) {
        $db->prepare("UPDATE Usuarios SET GoogleId = ? WHERE IdUsuario = ?")->execute([$info['sub'], $u['IdUsuario']]);
    }
} catch (PDOException $ex) {
    volver('bd');
}

session_regenerate_id(true);
$_SESSION['usuario'] = [
    'id'     => (int)$u['IdUsuario'],
    'nombre' => $info['name'] ?? $u['NombreUsuario'],   // nombre y foto vienen de su cuenta de Google
    'correo' => $info['email'],
    'foto'   => $info['picture'] ?? '',
    'rol'    => $u['Rol'],
];
$_SESSION['ultimo_acceso'] = time();

header('Location: flotilla.php');
exit;
