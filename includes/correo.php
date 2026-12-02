<?php
// Envio de correos. Dos formas, segun la configuracion:
//   1) API de Brevo por HTTPS  -> se usa en Railway (alli el SMTP esta bloqueado)
//   2) SMTP de Gmail con PHPMailer -> se usa en tu laptop (XAMPP)
require_once __DIR__ . '/funciones.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// true si ya hay una forma de enviar correos configurada
function correo_configurado(): bool {
    $c = config()['correo'] ?? null;
    if (!$c || empty($c['usuario'])) {
        return false;
    }
    if (!empty($c['brevo_api_key'])) {
        return true; // Brevo (API por HTTPS)
    }
    return !empty($c['clave'])
        && !str_starts_with($c['clave'], 'PEGA_')
        && file_exists(__DIR__ . '/../vendor/autoload.php'); // SMTP con PHPMailer
}

// $adjuntos: lista de ['contenido' => datos del archivo, 'nombre' => 'archivo.pdf']
function enviar_correo(string $para, string $asunto, string $html, array $adjuntos = []): bool {
    if (!correo_configurado()) {
        return false;
    }
    $c = config()['correo'];
    if (!empty($c['brevo_api_key'])) {
        return enviar_por_brevo($c, $para, $asunto, $html, $adjuntos);
    }
    return enviar_por_smtp($c, $para, $asunto, $html, $adjuntos);
}

// --- Brevo: peticion HTTPS (puerto 443, permitido en Railway) ---
function enviar_por_brevo(array $c, string $para, string $asunto, string $html, array $adjuntos): bool {
    $datos = [
        'sender'      => ['name' => $c['remitente'] ?? 'Admin Taxi', 'email' => $c['usuario']],
        'to'          => [['email' => $para]],
        'subject'     => $asunto,
        'htmlContent' => $html,
    ];
    foreach ($adjuntos as $a) {
        $datos['attachment'][] = ['name' => $a['nombre'], 'content' => base64_encode($a['contenido'])];
    }

    $ch = curl_init('https://api.brevo.com/v3/smtp/email');
    $opciones = [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'accept: application/json',
            'content-type: application/json',
            'api-key: ' . $c['brevo_api_key'],
        ],
        CURLOPT_POSTFIELDS     => json_encode($datos),
    ];
    $ca = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt'; // solo existe en tu laptop con XAMPP
    if (file_exists($ca)) {
        $opciones[CURLOPT_CAINFO] = $ca;
    }
    curl_setopt_array($ch, $opciones);

    $respuesta = curl_exec($ch);
    $codigo    = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $error     = curl_error($ch);

    if ($respuesta === false || $codigo >= 300) {
        error_log('Brevo: HTTP ' . $codigo . ' ' . ($error !== '' ? $error : $respuesta));
        return false;
    }
    return true;
}

// --- SMTP con PHPMailer (Gmail) ---
function enviar_por_smtp(array $c, string $para, string $asunto, string $html, array $adjuntos): bool {
    require_once __DIR__ . '/../vendor/autoload.php';

    $m = new PHPMailer(true);
    try {
        $m->isSMTP();
        $m->Host       = $c['host'] ?? 'smtp.gmail.com';
        $m->SMTPAuth   = true;
        $m->Username   = $c['usuario'];
        $m->Password   = $c['clave'];
        $m->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $m->Port       = (int)($c['puerto'] ?? 587);
        $m->CharSet    = 'UTF-8';

        // En Windows/XAMPP a veces PHP no encuentra los certificados; XAMPP trae un paquete.
        $ca = 'C:\\xampp\\apache\\bin\\curl-ca-bundle.crt';
        if (file_exists($ca)) {
            $m->SMTPOptions = ['ssl' => ['cafile' => $ca]];
        }

        $m->setFrom($c['usuario'], $c['remitente'] ?? 'Admin Taxi');
        $m->addAddress($para);
        $m->isHTML(true);
        $m->Subject = $asunto;
        $m->Body    = $html;
        $m->AltBody = strip_tags($html);
        foreach ($adjuntos as $a) {
            $m->addStringAttachment($a['contenido'], $a['nombre'], PHPMailer::ENCODING_BASE64, 'application/pdf');
        }
        $m->send();
        return true;
    } catch (Exception $ex) {
        error_log('Correo no enviado: ' . $m->ErrorInfo);
        return false;
    }
}
