<?php
// Envio de correos con PHPMailer (por SMTP de Gmail).
require_once __DIR__ . '/funciones.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// true si ya se instalo PHPMailer (composer) y se lleno la seccion 'correo' de config.php
function correo_configurado(): bool {
    $c = config()['correo'] ?? null;
    return $c
        && !empty($c['usuario'])
        && !empty($c['clave'])
        && !str_starts_with($c['clave'], 'PEGA_')
        && file_exists(__DIR__ . '/../vendor/autoload.php');
}

// $adjuntos: lista de ['contenido' => datos del archivo, 'nombre' => 'archivo.pdf']
function enviar_correo(string $para, string $asunto, string $html, array $adjuntos = []): bool {
    if (!correo_configurado()) {
        return false;
    }
    require_once __DIR__ . '/../vendor/autoload.php';
    $c = config()['correo'];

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
