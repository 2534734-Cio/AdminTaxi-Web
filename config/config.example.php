<?php
// Plantilla de configuracion. Copia este archivo como config.php y llena tus datos.
// config.php NO se sube a GitHub (esta en .gitignore).
return [
    'db' => [
        'servidor' => 'TU_SERVIDOR.database.windows.net',
        'base'     => 'AdminTaxiDB',
        'usuario'  => 'TU_USUARIO',
        'clave'    => 'TU_CONTRASENA',
    ],
    'seguridad' => [
        'max_intentos'        => 3,    // RFW-07: intentos antes de bloquear
        'minutos_bloqueo'     => 15,   // cuanto dura el bloqueo
        'minutos_inactividad' => 15,   // RFW-08: cierre de sesion por inactividad
    ],
    'zona_horaria' => 'America/Mexico_City',
    'cuota_radio'  => 100,             // monto semanal de ejemplo
    'url_base' => 'http://localhost/admintaxi',   // se usa en los enlaces de los correos
    'correo' => [
        'host'      => 'smtp.gmail.com',
        'puerto'    => 587,
        'usuario'   => 'TU_CORREO@gmail.com',
        'clave'     => 'PEGA_AQUI_LA_CONTRASENA_DE_APLICACION',
        'remitente' => 'Admin Taxi - Radio Taxi Base 50',
        // 'brevo_api_key' => '',   // opcional: si lo llenas, se envia por la API de Brevo en lugar de SMTP
    ],
    'google' => [
        'client_id'     => 'PEGA_AQUI_EL_CLIENT_ID',
        'client_secret' => 'PEGA_AQUI_EL_CLIENT_SECRET',
        'redirect_uri'  => 'http://localhost/admintaxi/google_callback.php',
    ],
];
