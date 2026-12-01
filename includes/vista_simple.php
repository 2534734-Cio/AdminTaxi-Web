<?php
// Cabecera y pie para paginas con la tarjeta centrada (olvide.php, restablecer.php).
require_once __DIR__ . '/funciones.php';

function vista_simple_inicio(string $titulo): void {
    echo '<!DOCTYPE html><html lang="es" data-bs-theme="dark"><head>';
    echo '<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . e($titulo) . ' · Admin Taxi</title>';
    echo '<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">';
    echo '<link href="assets/css/estilo.css" rel="stylesheet">';
    echo '</head><body><div class="login-pagina"><div class="login-tarjeta">';
    echo '<div class="text-center mb-3"><span class="logo mb-2">50</span>';
    echo '<h1 class="h5 fw-bold mb-0 mt-2">' . e($titulo) . '</h1>';
    echo '<div class="subtitulo">Radio Taxi Base 50 · Tulancingo, Hgo.</div></div>';
}

function vista_simple_fin(): void {
    echo '</div></div></body></html>';
}
