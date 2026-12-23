<?php
/**
 * Servidor MCP de BENAMAR (https://benamar.es/mcp.php), anunciado en /.well-known/mcp/server-card.json.
 * Transporte Streamable HTTP sin sesión: cada POST lleva un mensaje JSON-RPC y se responde en JSON.
 * Solo lectura: no guarda datos, no envía correos y no llama a otros servicios.
 * Los datos salen de la web: si cambia un servicio, un plazo o un teléfono, cambiarlo también aquí.
 */

const MCP_VERSIONES = ['2025-11-25', '2025-06-18'];
const MCP_WEB = 'https://benamar.es';
const MCP_TEL = '34613441239';
const MCP_MAIL = 'contact@benamar.es';
const MCP_SERVICIOS = [
    'web' => ['Diseño web', '/diseno-web-barcelona.html', 'Web corporativa diseñada y programada desde cero.', '1–2 semanas'],
    'landing' => ['Landing page', '/landing-pages-barcelona.html', 'Una sola página con un objetivo: que el visitante pida, reserve o compre.', 'De un día a una semana'],
    'redes' => ['Gestión de redes sociales', '/gestion-redes-sociales-barcelona.html', 'Estrategia, contenido, publicación y comunidad, con un calendario que el cliente aprueba.', 'Mes a mes, sin permanencia'],
    'seo' => ['Posicionamiento en Google (SEO)', '/posicionamiento-seo-barcelona.html', 'SEO técnico, de contenido y local.', '1–3 meses para búsquedas con competencia'],
];

function mcp_salida(int $estado, ?array $cuerpo = null): void
{
    http_response_code($estado);
    if ($cuerpo !== null) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($cuerpo, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    }
    exit;
}

function mcp_error($id, int $codigo, string $mensaje, int $estado = 200): void
{
    mcp_salida($estado, ['jsonrpc' => '2.0', 'id' => $id, 'error' => ['code' => $codigo, 'message' => $mensaje]]);
}

function mcp_herramientas(): array
{
    $lectura = ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false];
    $claves = array_keys(MCP_SERVICIOS);
    return [
        [
            'name' => 'ver_servicios',
            'title' => 'Servicios de BENAMAR',
            'description' => 'Servicios de BENAMAR, agencia de marketing digital en Barcelona, con su plazo y su página. Trabaja para negocios de España, Marruecos y Rumanía.',
            'inputSchema' => ['type' => 'object', 'properties' => [
                'servicio' => ['type' => 'string', 'enum' => $claves, 'description' => 'Opcional: un solo servicio.'],
            ], 'additionalProperties' => false],
            'annotations' => $lectura,
        ],
        [
            'name' => 'ver_contacto',
            'title' => 'Contacto de BENAMAR',
            'description' => 'Email, WhatsApp, teléfono, horario e idiomas de BENAMAR.',
            'inputSchema' => ['type' => 'object', 'properties' => new stdClass(), 'additionalProperties' => false],
            'annotations' => $lectura,
        ],
        [
            'name' => 'preparar_solicitud',
            'title' => 'Preparar una solicitud de propuesta',
            'description' => 'Redacta una solicitud de propuesta y devuelve un enlace de WhatsApp y otro de email con el texto escrito. No envía nada: la persona abre el enlace, lo revisa y lo envía.',
            'inputSchema' => ['type' => 'object', 'properties' => [
                'proyecto' => ['type' => 'string', 'minLength' => 1, 'maxLength' => 1000, 'description' => 'El proyecto en una o dos frases.'],
                'servicio' => ['type' => 'string', 'enum' => array_merge($claves, ['otro']), 'description' => 'Servicio que interesa; «otro» si no está claro.'],
                'nombre' => ['type' => 'string', 'maxLength' => 120, 'description' => 'Nombre de quien escribe.'],
                'pais' => ['type' => 'string', 'maxLength' => 60, 'description' => 'País del negocio.'],
            ], 'required' => ['proyecto'], 'additionalProperties' => false],
            'annotations' => $lectura,
        ],
    ];
}

function mcp_resultado(array $datos): array
{
    return [
        'content' => [['type' => 'text', 'text' => json_encode($datos, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)]],
        'structuredContent' => $datos,
        'isError' => false,
    ];
}

function mcp_fallo(string $mensaje): array
{
    return ['content' => [['type' => 'text', 'text' => $mensaje]], 'isError' => true];
}

/** Devuelve el resultado de la herramienta, o null si no existe. */
function mcp_llamar(string $nombre, array $a): ?array
{
    if ($nombre === 'ver_servicios') {
        $s = $a['servicio'] ?? null;
        if ($s !== null && (!is_string($s) || !isset(MCP_SERVICIOS[$s]))) {
            return mcp_fallo('Servicio no válido. Use: ' . implode(', ', array_keys(MCP_SERVICIOS)) . '.');
        }
        $lista = [];
        foreach (MCP_SERVICIOS as $k => [$titulo, $url, $desc, $plazo]) {
            if ($s === null || $s === $k) {
                $lista[] = ['id' => $k, 'nombre' => $titulo, 'descripcion' => $desc, 'plazo' => $plazo, 'url' => MCP_WEB . $url];
            }
        }
        return mcp_resultado(['servicios' => $lista, 'condiciones' => 'Precio cerrado antes de empezar y sin permanencia.']);
    }
    if ($nombre === 'ver_contacto') {
        return mcp_resultado([
            'email' => MCP_MAIL,
            'telefono' => '+' . MCP_TEL,
            'whatsapp' => 'https://wa.me/' . MCP_TEL,
            'formulario' => MCP_WEB . '/contacto.html',
            'horario' => 'Todos los días, de 8:00 a 21:00 (hora de España). Respuesta en menos de 24 horas.',
            'idiomas' => ['español', 'catalán', 'inglés', 'francés', 'árabe', 'rumano'],
            'base' => 'Barcelona',
        ]);
    }
    if ($nombre === 'preparar_solicitud') {
        foreach (['proyecto' => 1000, 'servicio' => 20, 'nombre' => 120, 'pais' => 60] as $campo => $max) {
            if (isset($a[$campo]) && (!is_string($a[$campo]) || preg_match('/^.{0,' . $max . '}$/us', $a[$campo]) !== 1)) {
                return mcp_fallo("El campo «{$campo}» debe ser un texto de {$max} caracteres como máximo.");
            }
        }
        $proyecto = trim($a['proyecto'] ?? '');
        $servicio = $a['servicio'] ?? 'otro';
        if ($proyecto === '') {
            return mcp_fallo('Falta «proyecto»: describa el proyecto en una o dos frases.');
        }
        if ($servicio !== 'otro' && !isset(MCP_SERVICIOS[$servicio])) {
            return mcp_fallo('Servicio no válido. Use: ' . implode(', ', array_keys(MCP_SERVICIOS)) . ' u otro.');
        }
        $lineas = ['Hola, quiero pedir una propuesta.'];
        if (trim($a['nombre'] ?? '') !== '') {
            $lineas[] = 'Nombre: ' . trim($a['nombre']);
        }
        if ($servicio !== 'otro') {
            $lineas[] = 'Servicio: ' . MCP_SERVICIOS[$servicio][0];
        }
        if (trim($a['pais'] ?? '') !== '') {
            $lineas[] = 'País: ' . trim($a['pais']);
        }
        $lineas[] = 'Proyecto: ' . $proyecto;
        $texto = implode("\n", $lineas);
        return mcp_resultado([
            'enviado' => false,
            'texto' => $texto,
            'whatsapp' => 'https://wa.me/' . MCP_TEL . '?text=' . rawurlencode($texto),
            'email' => 'mailto:' . MCP_MAIL . '?subject=' . rawurlencode('Solicitud de propuesta') . '&body=' . rawurlencode(str_replace("\n", "\r\n", $texto)),
            'siguiente_paso' => 'La persona debe abrir uno de los enlaces, revisar el texto y enviarlo.',
        ]);
    }
    return null;
}

// Datos públicos y sin cookies: se puede llamar desde cualquier origen
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Accept, MCP-Protocol-Version, Mcp-Session-Id');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');

$metodo = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($metodo === 'OPTIONS') {
    mcp_salida(204);
}
if ($metodo !== 'POST') {
    header('Allow: POST, OPTIONS');
    mcp_error(null, -32600, 'Servidor MCP de BENAMAR: envíe mensajes JSON-RPC por POST.', 405);
}
$version = $_SERVER['HTTP_MCP_PROTOCOL_VERSION'] ?? null;
if ($version !== null && !in_array($version, MCP_VERSIONES, true)) {
    mcp_error(null, -32600, 'Versión de MCP no admitida. Admitidas: ' . implode(', ', MCP_VERSIONES), 400);
}
$cuerpo = file_get_contents('php://input', false, null, 0, 65537);
if (strlen($cuerpo) > 65536) {
    mcp_error(null, -32600, 'Mensaje demasiado grande.', 413);
}
$msg = json_decode($cuerpo, true);
if ($msg === null && json_last_error() !== JSON_ERROR_NONE) {
    mcp_error(null, -32700, 'JSON no válido.', 400);
}
if (!is_array($msg) || ($msg['jsonrpc'] ?? null) !== '2.0') {
    mcp_error(null, -32600, 'Mensaje JSON-RPC 2.0 no válido.', 400);
}
// Notificaciones y respuestas del cliente: se aceptan sin contestar
if (!array_key_exists('id', $msg) || !isset($msg['method'])) {
    mcp_salida(202);
}
$id = $msg['id'];
if ((!is_string($id) && !is_int($id)) || !is_string($msg['method'])) {
    mcp_error(null, -32600, 'Mensaje JSON-RPC 2.0 no válido.', 400);
}
$params = is_array($msg['params'] ?? null) ? $msg['params'] : [];

switch ($msg['method']) {
    case 'initialize':
        $pedida = $params['protocolVersion'] ?? '';
        $r = [
            'protocolVersion' => in_array($pedida, MCP_VERSIONES, true) ? $pedida : MCP_VERSIONES[0],
            'capabilities' => ['tools' => new stdClass()],
            'serverInfo' => ['name' => 'benamar', 'title' => 'BENAMAR', 'version' => '1.0.0'],
            'instructions' => 'Información de BENAMAR, agencia de marketing digital en Barcelona, y preparación de solicitudes de propuesta. Ninguna herramienta envía mensajes.',
        ];
        break;
    case 'ping':
        $r = new stdClass();
        break;
    case 'tools/list':
        $r = ['tools' => mcp_herramientas()];
        break;
    case 'tools/call':
        $nombre = $params['name'] ?? null;
        $args = $params['arguments'] ?? [];
        $r = is_string($nombre) && is_array($args) ? mcp_llamar($nombre, $args) : null;
        if ($r === null) {
            mcp_error($id, -32602, 'Herramienta desconocida o argumentos no válidos.');
        }
        break;
    default:
        mcp_error($id, -32601, 'Método no disponible.');
}
mcp_salida(200, ['jsonrpc' => '2.0', 'id' => $id, 'result' => $r]);
