<?php
// public/api/banco-temas.php — Lead magnet "Banco de temas de tesis 2027-2030".
// 1) Valida el formulario (nombre, WhatsApp, correo, carrera, situación de la tesis).
// 2) Guarda el registro en api/data/banco-temas-registros.csv, lo envía a la pestaña "Banco de temas" de la
//    hoja de Google (la misma del sorteo; ver docs/navidad/google-sheets-participantes.md) y avisa a BT_AVISO
//    (informes@asesorestesisperu.com).
// 3) Responde con un acceso temporal (token). Con él, GET ?carrera=…&t=…&modo=ver|descargar entrega el
//    brochure (api/data/banco-temas/<carrera>.pdf, bloqueado a la web). Un registro sirve para todas las carreras.
require_once __DIR__ . '/config.php';
date_default_timezone_set('America/Lima');
// URL y clave de la hoja de Google: las mismas del sorteo, en api/sheets-config.php (fuera del repositorio).
// Si no existe, el registro queda solo en el CSV.
if (is_file(__DIR__ . '/sheets-config.php')) require_once __DIR__ . '/sheets-config.php';
if (!defined('NAV_SHEETS_URL')) define('NAV_SHEETS_URL', '');
if (!defined('NAV_SHEETS_CLAVE')) define('NAV_SHEETS_CLAVE', '');

const BT_CSV = __DIR__ . '/data/banco-temas-registros.csv';
const BT_PDFS = __DIR__ . '/data/banco-temas';
// Correo que recibe el aviso de cada descarga (distinto al de los demás formularios)
const BT_AVISO = 'informes@asesorestesisperu.com';
const BT_CARRERAS = [
    'administracion' => 'Administración de Empresas', 'contabilidad' => 'Contabilidad',
    'marketing-negocios-internacionales' => 'Marketing y Negocios Internacionales', 'ingenieria-civil' => 'Ingeniería Civil',
    'ingenieria-industrial' => 'Ingeniería Industrial', 'ingenieria-sistemas' => 'Ingeniería de Sistemas / Cómputo',
    'ingenieria-ambiental' => 'Ingeniería Ambiental', 'psicologia' => 'Psicología', 'medicina-humana' => 'Medicina Humana',
    'enfermeria' => 'Enfermería', 'derecho' => 'Derecho', 'educacion' => 'Educación (Inicial / Primaria)',
    'ciencias-comunicacion' => 'Ciencias de la Comunicación',
];
const BT_SITUACIONES = ['En cero, recién iniciando', 'Plan de tesis aprobado', 'Plan aprobado y avanzando el informe', 'Levantamiento de observaciones'];
const BT_COLUMNAS = ['Fecha', 'Nombre', 'WhatsApp', 'Correo', 'Carrera', 'Situación de la tesis', 'Acepta privacidad', 'Acepta promociones'];
const BT_SECRETO = __DIR__ . '/data/.banco-secreto'; // se crea solo en el servidor (carpeta bloqueada)
const BT_VIGENCIA = 2592000; // 30 días

/** Clave para firmar los accesos. Se genera en el primer uso. */
function bt_secreto(): string
{
    if (!is_file(BT_SECRETO)) {
        if (!is_dir(dirname(BT_SECRETO))) @mkdir(dirname(BT_SECRETO), 0750, true);
        $f = @fopen(BT_SECRETO, 'x'); // 'x': solo el primero escribe
        if ($f) { fwrite($f, bin2hex(random_bytes(32))); fclose($f); }
    }
    $k = trim((string)@file_get_contents(BT_SECRETO));
    if (strlen($k) < 32) json_response(500, ['ok' => false, 'error' => 'No pudimos preparar tu acceso. Inténtalo en unos minutos.']);
    return $k;
}
function bt_firmar(int $vence): string { return $vence . '.' . hash_hmac('sha256', (string)$vence, bt_secreto()); }
function bt_valido(string $t): bool
{
    $p = explode('.', $t, 2);
    return count($p) === 2 && ctype_digit($p[0]) && (int)$p[0] > time() && hash_equals(bt_firmar((int)$p[0]), $t);
}

/**
 * Envía el registro a la pestaña "Banco de temas" de la hoja de Google. Va en el campo "banco" (no "fila"),
 * así el Apps Script lo separa de las inscripciones del sorteo. Si falla, solo se anota: el registro ya está en el CSV.
 */
function bt_enviar_a_hoja(array $fila): void
{
    if (NAV_SHEETS_URL === '') return;
    $cuerpo = json_encode(['clave' => NAV_SHEETS_CLAVE, 'banco' => $fila], JSON_UNESCAPED_UNICODE);
    $res = false;
    if (function_exists('curl_init')) {
        $c = curl_init(NAV_SHEETS_URL);
        curl_setopt_array($c, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $cuerpo, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json'], CURLOPT_TIMEOUT => 6, CURLOPT_FOLLOWLOCATION => true]);
        $res = curl_exec($c);
        curl_close($c);
    } else {
        $res = @file_get_contents(NAV_SHEETS_URL, false, stream_context_create(['http' => ['method' => 'POST',
            'header' => "Content-Type: application/json\r\n", 'content' => $cuerpo, 'timeout' => 6]]));
    }
    if ($res === false || strpos((string)$res, '"ok":true') === false) {
        @file_put_contents(sys_get_temp_dir() . '/sheets_errors.log', '[' . date('c') . '] FAIL hoja banco ' . $fila[0] . PHP_EOL, FILE_APPEND);
    }
}

// ---- Ver o descargar un brochure con un acceso válido
if ($_SERVER['REQUEST_METHOD'] === 'GET' || $_SERVER['REQUEST_METHOD'] === 'HEAD') {
    $carrera = is_string($_GET['carrera'] ?? null) ? $_GET['carrera'] : '';
    $t = is_string($_GET['t'] ?? null) ? $_GET['t'] : '';
    $pdf = BT_PDFS . '/' . $carrera . '.pdf';
    if (!isset(BT_CARRERAS[$carrera]) || !is_file($pdf)) json_response(404, ['ok' => false, 'error' => 'Brochure no encontrado.']);
    if (!bt_valido($t)) {
        http_response_code(403);
        header('Content-Type: text/html; charset=utf-8');
        header('Cache-Control: no-store');
        echo '<!doctype html><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>Completa el formulario</title>'
            . '<body style="font-family:Arial,sans-serif;text-align:center;padding:60px 20px;color:#0B1D3A"><h1>Completa el formulario para ver este brochure</h1>'
            . '<p><a target="_top" href="' . SITE_URL . '/banco-temas-tesis/#descargar" style="display:inline-block;margin-top:12px;background:#fbbf24;color:#0B1D3A;padding:14px 26px;border-radius:999px;font-weight:bold;text-decoration:none">Ir al formulario</a></p>';
        exit;
    }
    $disp = ($_GET['modo'] ?? '') === 'descargar' ? 'attachment' : 'inline';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . $disp . '; filename="brochure-temas-tesis-' . $carrera . '.pdf"');
    header('Content-Length: ' . filesize($pdf));
    header('Cache-Control: private, max-age=3600');
    header('X-Robots-Tag: noindex');
    if ($_SERVER['REQUEST_METHOD'] === 'GET') readfile($pdf);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') json_response(204, []);
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_response(405, ['ok' => false, 'error' => 'Método no permitido.']);
$in = $_POST;
if (!empty($in[HONEYPOT_FIELD])) json_response(422, ['ok' => false, 'error' => 'No pudimos procesar el formulario.']);

$clean = function ($v, int $max): string {
    return mb_substr(trim((string)preg_replace('/\s+/u', ' ', strip_tags(is_string($v) ? $v : ''))), 0, $max);
};
$nombre = $clean($in['nombre'] ?? '', 120);
$correo = mb_strtolower($clean($in['correo'] ?? '', 160));
$celular = preg_replace('/\D/', '', $clean($in['celular'] ?? '', 30));
if (strlen($celular) === 11 && strpos($celular, '51') === 0) $celular = substr($celular, 2);
$carrera = $clean($in['carrera'] ?? '', 60);
$situacion = $clean($in['situacion'] ?? '', 60);
$promos = !empty($in['promos']);

$err = [];
if (mb_strlen($nombre) < 5 || strpos($nombre, ' ') === false) $err['nombre'] = 'Escribe tus nombres y apellidos.';
if (!preg_match('/^9\d{8}$/', $celular)) $err['celular'] = 'Celular peruano inválido.';
if (!is_valid_email($correo)) $err['correo'] = 'Correo inválido.';
if (!isset(BT_CARRERAS[$carrera])) $err['carrera'] = 'Selecciona tu carrera.';
if (!in_array($situacion, BT_SITUACIONES, true)) $err['situacion'] = 'Selecciona la situación de tu tesis.';
if (empty($in['privacidad'])) $err['privacidad'] = 'Debes aceptar la política de privacidad.';
if ($err) json_response(422, ['ok' => false, 'error' => 'Revisa los campos marcados.', 'fields' => $err]);

$pdf = BT_PDFS . '/' . $carrera . '.pdf';
if (!is_file($pdf)) json_response(500, ['ok' => false, 'error' => 'El archivo de tu carrera no está disponible. Escríbenos a informes@tesis-ia.com.']);

if (ENABLE_RATE_LIMIT) {
    $lock = sys_get_temp_dir() . '/bt_' . md5($_SERVER['REMOTE_ADDR'] ?? '0') . '.lock';
    if (is_file($lock) && (time() - (int)filemtime($lock)) < 10) json_response(429, ['ok' => false, 'error' => 'Espera unos segundos antes de volver a intentar.']);
    @touch($lock);
}

// ---- Registro en el CSV del hosting. Cada descarga queda registrada.
$fila = [date('Y-m-d H:i:s'), $nombre, $celular, $correo, BT_CARRERAS[$carrera], $situacion, 'si', $promos ? 'si' : 'no'];
$fila = array_map(function ($v) { return preg_match('/^[=+\-@\t\r]/', $v) ? "'" . $v : $v; }, $fila);
if (!is_dir(dirname(BT_CSV))) @mkdir(dirname(BT_CSV), 0750, true);
$fh = @fopen(BT_CSV, 'a');
if (!$fh || !flock($fh, LOCK_EX)) json_response(500, ['ok' => false, 'error' => 'No pudimos registrar tus datos. Inténtalo en unos minutos.']);
if (filesize(BT_CSV) === 0) fputcsv($fh, BT_COLUMNAS, ',', '"', '');
fputcsv($fh, $fila, ',', '"', '');
fflush($fh);
flock($fh, LOCK_UN);
fclose($fh);
bt_enviar_a_hoja($fila);

// ---- Aviso a BT_AVISO (si falla, el registro igual quedó en el CSV)
$html = '<table style="font-family:Arial,sans-serif;border-collapse:collapse">';
foreach (array_combine(BT_COLUMNAS, $fila) as $k => $v) {
    $html .= '<tr><td style="padding:6px 12px;color:#64748b">' . $k . '</td><td style="padding:6px 12px"><strong>'
        . htmlspecialchars($v, ENT_QUOTES, 'UTF-8') . '</strong></td></tr>';
}
enviar_correo(BT_AVISO, '[Banco de temas] ' . $nombre . ' — ' . BT_CARRERAS[$carrera], $html . '</table>', $correo);

// ---- Acceso a los brochures
$vence = time() + BT_VIGENCIA;
json_response(200, ['ok' => true, 'token' => bt_firmar($vence), 'vence' => $vence]);
