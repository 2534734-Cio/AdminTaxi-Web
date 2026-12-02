<?php
// Funciones de apoyo usadas en todo el sistema.

// Lee un valor de las variables de entorno (se usan en Railway); si no existe, usa el valor por defecto.
function entorno(string $nombre, $defecto = '') {
    $v = getenv($nombre);
    return ($v === false || $v === '') ? $defecto : $v;
}

// Arma la configuracion a partir de variables de entorno (cuando no hay config/config.php).
function config_desde_entorno(): array {
    return [
        'db' => [
            'servidor' => entorno('DB_SERVIDOR'),
            'base'     => entorno('DB_BASE', 'AdminTaxiDB'),
            'usuario'  => entorno('DB_USUARIO'),
            'clave'    => entorno('DB_CLAVE'),
        ],
        'seguridad' => [
            'max_intentos'        => (int)entorno('MAX_INTENTOS', 3),
            'minutos_bloqueo'     => (int)entorno('MINUTOS_BLOQUEO', 15),
            'minutos_inactividad' => (int)entorno('MINUTOS_INACTIVIDAD', 15),
        ],
        'zona_horaria' => entorno('ZONA_HORARIA', 'America/Mexico_City'),
        'cuota_radio'  => (float)entorno('CUOTA_RADIO', 100),
        'url_base'     => entorno('URL_BASE', 'http://localhost/admintaxi'),
        'google' => [
            'client_id'     => entorno('GOOGLE_CLIENT_ID'),
            'client_secret' => entorno('GOOGLE_CLIENT_SECRET'),
            'redirect_uri'  => entorno('GOOGLE_REDIRECT_URI'),
        ],
        'correo' => [
            'host'      => entorno('CORREO_HOST', 'smtp.gmail.com'),
            'puerto'    => (int)entorno('CORREO_PUERTO', 587),
            'usuario'   => entorno('CORREO_USUARIO'),
            'clave'     => entorno('CORREO_CLAVE'),
            'remitente' => entorno('CORREO_REMITENTE', 'Admin Taxi - Radio Taxi Base 50'),
            'brevo_api_key' => entorno('BREVO_API_KEY'),   // si existe, el correo se envia por la API de Brevo
        ],
    ];
}

// Lee la configuracion una sola vez: primero config/config.php (en tu laptop);
// si no existe, usa las variables de entorno (en Railway).
function config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $ruta = __DIR__ . '/../config/config.php';
        if (file_exists($ruta)) {
            $cfg = require $ruta;
        } elseif (entorno('DB_SERVIDOR') !== '') {
            $cfg = config_desde_entorno();
        } else {
            http_response_code(500);
            exit('Falta la configuración: crea config/config.php o define las variables de entorno (DB_SERVIDOR, DB_USUARIO, DB_CLAVE...).');
        }
    }
    return $cfg;
}

// Escapa texto antes de mostrarlo en HTML (evita XSS).
function e(?string $texto): string {
    return htmlspecialchars($texto ?? '', ENT_QUOTES, 'UTF-8');
}

// La base (Azure) guarda las fechas en UTC; aqui se convierten a hora de Mexico.
function hora_local(?string $utc, string $formato = 'H:i'): string {
    if (!$utc) {
        return '–';
    }
    $dt = new DateTime(substr($utc, 0, 19), new DateTimeZone('UTC'));
    $dt->setTimezone(new DateTimeZone(config()['zona_horaria']));
    return $dt->format($formato);
}

// 7750000001 -> 775-000-0001
function telefono_fmt(?string $tel): string {
    $solo = preg_replace('/\D/', '', $tel ?? '');
    if (strlen($solo) === 10) {
        return substr($solo, 0, 3) . '-' . substr($solo, 3, 3) . '-' . substr($solo, 6);
    }
    return $tel ?? '–';
}

// Si la unidad es solo numero se muestra como #4; si no (U-01), tal cual.
function unidad_fmt(?string $unidad): string {
    if ($unidad === null || $unidad === '') {
        return '–';
    }
    return ctype_digit($unidad) ? '#' . $unidad : $unidad;
}
