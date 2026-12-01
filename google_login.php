<?php
// Paso 1: manda al usuario a Google para que elija su cuenta.
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/google.php';

$g = google_config();
if (!$g) {
    header('Location: login.php?error=google_config');
    exit;
}

// "state" protege contra ataques CSRF: Google nos lo regresa y debe coincidir.
$_SESSION['google_state'] = bin2hex(random_bytes(16));

$parametros = http_build_query([
    'client_id'     => $g['client_id'],
    'redirect_uri'  => $g['redirect_uri'],
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['google_state'],
    'prompt'        => 'select_account',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $parametros);
exit;
