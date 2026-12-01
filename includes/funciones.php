<?php
// Funciones de apoyo usadas en todo el sistema.

// Lee config/config.php una sola vez.
function config(): array {
    static $cfg = null;
    if ($cfg === null) {
        $ruta = __DIR__ . '/../config/config.php';
        if (!file_exists($ruta)) {
            http_response_code(500);
            exit('Falta el archivo config/config.php. Copia config.example.php como config.php y llena tus datos.');
        }
        $cfg = require $ruta;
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
