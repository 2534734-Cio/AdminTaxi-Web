<?php
// Ayudas para el inicio de sesion con Google (OAuth 2.0, flujo "authorization code").
require_once __DIR__ . '/funciones.php';

// Devuelve la configuracion de Google o null si todavia no se ha llenado en config.php.
function google_config(): ?array {
    $g = config()['google'] ?? null;
    if (!$g || empty($g['client_id']) || empty($g['client_secret']) || empty($g['redirect_uri'])) {
        return null;
    }
    if (str_starts_with($g['client_id'], 'PEGA_') || str_starts_with($g['client_secret'], 'PEGA_')) {
        return null;
    }
    return $g;
}

// Hace una peticion HTTPS con cURL. Devuelve [true, arreglo_json] o [false, mensaje_de_error].
function google_curl(string $url, array $opciones): array {
    $ch = curl_init($url);
    $base = [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 20];

    // En Windows/XAMPP a veces PHP no encuentra los certificados; XAMPP trae un paquete.
    $ca = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
    if (file_exists($ca)) {
        $base[CURLOPT_CAINFO] = $ca;
    }

    curl_setopt_array($ch, $opciones + $base);
    $respuesta = curl_exec($ch);
    $error     = curl_error($ch);
    $codigo    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);

    if ($respuesta === false) {
        return [false, $error];
    }
    $json = json_decode($respuesta, true);
    if ($codigo >= 400 || !is_array($json)) {
        return [false, "HTTP $codigo: $respuesta"];
    }
    return [true, $json];
}
