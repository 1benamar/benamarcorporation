<?php
/**
 * Maneja el envío del formulario de contacto de la web.
 * Recibe POST desde main.js (fetch) y envía un email a BENAMAR.
 * Requiere hosting con PHP (Hostinger lo trae activado por defecto).
 */

header('Content-Type: application/json; charset=utf-8');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'method_not_allowed']);
    exit;
}

function clean_field($value) {
    $value = trim($value ?? '');
    // Evita inyección de cabeceras en el email
    $value = str_replace(["\r", "\n"], '', $value);
    return $value;
}

$name    = clean_field($_POST['name'] ?? '');
$email   = clean_field($_POST['email'] ?? '');
$company = clean_field($_POST['company'] ?? '');
$service = clean_field($_POST['service'] ?? '');
$message = trim($_POST['message'] ?? '');

if ($name === '' || $email === '' || $service === '' || $message === '') {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'missing_fields']);
    exit;
}

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'invalid_email']);
    exit;
}

// Destino: el email de BENAMAR que recibe las solicitudes
$to = 'contact@benamar.es, benamarcorporation@gmail.com';
$subject = 'Nueva solicitud web - ' . $service . ' (' . $name . ')';

$body  = "Nombre: {$name}\n";
$body .= "Email: {$email}\n";
if ($company !== '') {
    $body .= "Empresa: {$company}\n";
}
$body .= "Servicio de interes: {$service}\n\n";
$body .= "Mensaje:\n{$message}\n";

// El remitente debe ser del propio dominio: los proveedores de correo
// descartan o mandan a spam los mensajes con un remitente ajeno al servidor.
$from = 'contact@benamar.es';

// Codifica el asunto para que tildes y eñes lleguen legibles
$encoded_subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';

$headers   = [];
$headers[] = 'From: BENAMAR Web <' . $from . '>';
$headers[] = 'Reply-To: ' . $email;
$headers[] = 'MIME-Version: 1.0';
$headers[] = 'Content-Type: text/plain; charset=UTF-8';

/**
 * Envío por SMTP con el buzón contact@benamar.es (llega mejor a Gmail que mail()).
 * La contraseña NO está en el repositorio: vive solo en el servidor, en el archivo
 * .correo.php (al lado de este), que devuelve ['clave' => '…']. El .htaccess bloquea
 * los archivos que empiezan por punto y .gitignore lo deja fuera de GitHub.
 * Si el archivo no existe o el SMTP falla, se usa mail() como hasta ahora.
 */
function smtp_send($user, $pass, $from, $toList, $rawSubject, $body, $headers) {
    $fp = @stream_socket_client('ssl://smtp.hostinger.com:465', $errno, $errstr, 15);
    if (!$fp) return false;
    stream_set_timeout($fp, 15);
    $read = function () use ($fp) {
        $data = '';
        while (($line = fgets($fp, 515)) !== false) {
            $data .= $line;
            if (strlen($line) < 4 || $line[3] === ' ') break;
        }
        return $data;
    };
    $cmd = function ($c, $ok) use ($fp, $read) {
        if ($c !== null) fwrite($fp, $c . "\r\n");
        $r = $read();
        return strpos($r, (string) $ok) === 0;
    };
    $ok = $cmd(null, 220)
        && $cmd('EHLO benamar.es', 250)
        && $cmd('AUTH LOGIN', 334)
        && $cmd(base64_encode($user), 334)
        && $cmd(base64_encode($pass), 235)
        && $cmd('MAIL FROM:<' . $from . '>', 250);
    if ($ok) {
        foreach ($toList as $rcpt) { $ok = $ok && $cmd('RCPT TO:<' . trim($rcpt) . '>', 250); }
    }
    $ok = $ok && $cmd('DATA', 354);
    if ($ok) {
        $msg  = 'Date: ' . date('r') . "\r\n";
        $msg .= 'To: ' . implode(', ', $toList) . "\r\n";
        $msg .= 'Subject: ' . $rawSubject . "\r\n";
        $msg .= 'Message-ID: <' . bin2hex(random_bytes(12)) . '@benamar.es>' . "\r\n";
        $msg .= implode("\r\n", $headers) . "\r\n\r\n";
        // Líneas que empiezan por punto se duplican (norma SMTP)
        $msg .= preg_replace('/^\./m', '..', str_replace(["\r\n", "\r", "\n"], "\r\n", $body));
        $ok = $cmd($msg . "\r\n.", 250);
    }
    @fwrite($fp, "QUIT\r\n");
    fclose($fp);
    return $ok;
}

$sent = false;
// Primero fuera de public_html (no se ve desde internet y el despliegue no lo toca); después al lado de este archivo
$credenciales = @is_file(dirname(__DIR__) . '/.correo.php') ? dirname(__DIR__) . '/.correo.php' : __DIR__ . '/.correo.php';
if (@is_file($credenciales)) {
    $cfg = include $credenciales;
    if (is_array($cfg) && !empty($cfg['clave'])) {
        $sent = smtp_send($from, $cfg['clave'], $from, array_map('trim', explode(',', $to)), $encoded_subject, $body, $headers);
    }
}
if (!$sent) {
    $sent = @mail($to, $encoded_subject, $body, implode("\r\n", $headers), '-f' . $from);
}

if ($sent) {
    echo json_encode(['success' => true]);
} else {
    // Si el correo del servidor falla, la solicitud se guarda en disco para
    // que no se pierda. El nombre empieza por punto y el .htaccess bloquea
    // esas rutas, así que el archivo no es accesible desde fuera.
    $registro  = str_repeat('-', 60) . "\n";
    $registro .= 'Fecha: ' . date('Y-m-d H:i:s') . "\n";
    $registro .= $body;
    @file_put_contents(__DIR__ . '/.solicitudes-no-enviadas.log', $registro, FILE_APPEND | LOCK_EX);

    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'send_failed']);
}
