<?php
require __DIR__ . '/includes/auth.php';
cerrar_sesion();
$motivo = (($_GET['motivo'] ?? '') === 'inactividad') ? '?motivo=inactividad' : '';
header('Location: login.php' . $motivo);
exit;
