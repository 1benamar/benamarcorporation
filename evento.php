<?php
/**
 * Contador de contactos sin cookies.
 * Guarda una línea por clic (WhatsApp, teléfono, email) o formulario enviado.
 * No guarda IP, nombre, mensaje ni ningún identificador del visitante.
 * El archivo empieza por punto: el .htaccess ya bloquea esas rutas desde fuera.
 */
header('Cache-Control: no-store');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    exit;
}
// Solo se admiten avisos enviados desde la propia web.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && $origin !== 'https://benamar.es') {
    http_response_code(403);
    exit;
}
function campo($nombre) {
    $v = $_POST[$nombre] ?? '';
    return is_string($v) ? $v : '';
}

$evento  = campo('e');
$pagina  = campo('p');
$idioma  = campo('l');
$fuente  = campo('o');
$campana = strtolower(campo('c'));

if (!in_array($evento, ['whatsapp', 'telefono', 'email', 'formulario'], true)
    || !preg_match('#^/[a-z0-9/._-]{0,120}$#D', $pagina)
    || !in_array($idioma, ['es', 'ca', 'en', 'fr', 'ro'], true)
    || !in_array($fuente, ['google', 'buscador', 'redes', 'directo', 'interno', 'otra'], true)) {
    http_response_code(400);
    exit;
}

if (!preg_match('#^[a-z0-9_-]{0,30}$#D', $campana)) {
    $campana = '';
}

$archivo = dirname(__DIR__) . '/.eventos.csv'; // fuera de public_html: el despliegue no lo toca

// Tope de tamaño para que nadie pueda llenar el disco a base de avisos falsos.
if (@filesize($archivo) > 5 * 1024 * 1024) {
    http_response_code(204);
    exit;
}

$fecha = (new DateTime('now', new DateTimeZone('Europe/Madrid')))->format('Y-m-d');
$linea = implode(',', [$fecha, $evento, $pagina, $idioma, $fuente, $campana]) . "\n";
@file_put_contents($archivo, $linea, FILE_APPEND | LOCK_EX);

http_response_code(204);
