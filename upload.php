<?php
/**
 * SISTEMA DE UPLOAD DE IMAGENS PARA GERADOR DE ASSINATURA
 *
 * Este script PHP processa uploads de imagens (foto do colaborador e logo da empresa)
 * para o sistema de geração de assinaturas de email da Rugemtugem.
 *
 * Funcionalidades:
 * - Upload seguro de imagens
 * - Validação de tipos de arquivo
 * - Geração de nomes únicos para evitar conflitos
 * - Retorno de URLs públicas das imagens
 *
 * @author Rugemtugem
 * @version 2.0
 */

// helpers traz caminhos, config do painel e o contador por IP
require_once __DIR__ . '/admin/helpers.php';

// ===== CONFIGURAÇÃO DE HEADERS =====
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

function upload_fail($message, $code = 400)
{
    http_response_code($code);
    echo json_encode(['error' => $message], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    upload_fail('Método não permitido', 405);
}

$config = get_config();

// o aviso de manutenção do painel agora vale aqui também
if (!empty($config['system']['maintenance_mode'])) {
    upload_fail('Upload em manutenção. Tente mais tarde.', 503);
}

// ===== CONFIGURAÇÃO DE DIRETÓRIOS =====
$uploadDir = __DIR__ . '/uploads/';
if (!is_dir($uploadDir)) {
    mkdir($uploadDir, 0755, true);
}

// ===== VALIDAÇÃO DE ARQUIVO ENVIADO =====
if (!isset($_FILES['image']) || !is_array($_FILES['image']) || is_array($_FILES['image']['error'])) {
    upload_fail('Nenhum arquivo enviado');
}
$f = $_FILES['image'];

if ($f['error'] !== UPLOAD_ERR_OK) {
    $tooBig = in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true);
    if (!$tooBig) {
        // o detalhe fica no log do servidor, o visitante não precisa ver caminho
        error_log('upload.php: erro de upload ' . $f['error']);
    }
    upload_fail($tooBig ? 'Arquivo acima do limite permitido.' : 'Falha no upload. Tente de novo.');
}

if (!is_uploaded_file($f['tmp_name'])) {
    upload_fail('Falha no upload. Tente de novo.');
}

// conta a tentativa antes de olhar o arquivo, senão dá para martelar com lixo
if (rate_hits('upload|' . client_ip(), 3600, true) > UPLOAD_MAX_PER_HOUR) {
    upload_fail('Muitos envios em pouco tempo. Tente de novo mais tarde.', 429);
}

$size = (int) filesize($f['tmp_name']);
if ($size <= 0) {
    upload_fail('Arquivo vazio.');
}

$maxMb = max(1, (int) ($config['uploads']['max_size_mb'] ?? 5));
if ($size > $maxMb * 1024 * 1024) {
    upload_fail("Arquivo acima de {$maxMb} MB.");
}

$maxTotalMb = max(1, (int) ($config['uploads']['max_total_mb'] ?? 500));
$used = 0;
foreach (glob($uploadDir . '*') ?: [] as $file) {
    if (is_file($file)) {
        $used += filesize($file);
    }
}
if ($used + $size > $maxTotalMb * 1024 * 1024) {
    error_log('upload.php: limite total de disco atingido');
    upload_fail('Espaço de imagens esgotado. Avise o administrador.', 507);
}

// ===== VALIDAÇÃO DE TIPO DE ARQUIVO =====
// o nome do arquivo não vale nada: quem decide é o conteúdo
$mimeToExt = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/gif' => 'gif',
    'image/webp' => 'webp',
];
$info = @getimagesize($f['tmp_name']);
$mime = $info['mime'] ?? '';
if (class_exists('finfo') && (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']) !== $mime) {
    $mime = '';
}
if (!isset($mimeToExt[$mime]) || empty($info[0]) || empty($info[1])) {
    upload_fail('Formato de arquivo inválido. Use JPG, WEBP, PNG ou GIF.');
}
// não procurar texto dentro do binário: foto comum tem '<?=' por acaso e era recusada.
// código colado atrás não roda: extensão vem do MIME, nome é nosso e uploads/.htaccess desliga o PHP
$ext = $mimeToExt[$mime];

$allowed = array_map('strtolower', (array) ($config['uploads']['allowed_extensions'] ?? IMAGE_EXTENSIONS));
if (!in_array($ext, $allowed, true) && !($ext === 'jpg' && in_array('jpeg', $allowed, true))) {
    upload_fail('Esse formato está desligado no painel.');
}

// ===== GERAÇÃO DE NOME ÚNICO =====
// nome sai do servidor, aleatório: uniqid dava para adivinhar pelo relógio
$new = bin2hex(random_bytes(8)) . '.' . $ext;
$to = $uploadDir . $new;

// ===== MOVIMENTAÇÃO DO ARQUIVO =====
if (!move_uploaded_file($f['tmp_name'], $to)) {
    error_log('upload.php: move_uploaded_file falhou para ' . $to);
    upload_fail('Falha no upload. Tente de novo.', 500);
}
@chmod($to, 0644);

// ===== TRACKING DE STATS =====
// só dois valores possíveis: esse campo ia cru para a tela do admin
$type = (($_POST['type'] ?? '') === 'logo') ? 'logo' : 'photo';

$fp = fopen(STATS_FILE, 'c+');
if ($fp) {
    flock($fp, LOCK_EX);
    $stats = json_decode(stream_get_contents($fp) ?: '', true);
    if (!is_array($stats)) {
        $stats = ['total_uploads' => 0, 'photos' => 0, 'logos' => 0, 'total_bytes' => 0, 'recent' => []];
    }

    $stats['total_uploads'] = (int) ($stats['total_uploads'] ?? 0) + 1;
    $stats['total_bytes'] = (int) ($stats['total_bytes'] ?? 0) + $size;
    if ($type === 'logo') {
        $stats['logos'] = (int) ($stats['logos'] ?? 0) + 1;
    } else {
        $stats['photos'] = (int) ($stats['photos'] ?? 0) + 1;
    }

    // Log dos últimos 50 uploads
    $recent = is_array($stats['recent'] ?? null) ? $stats['recent'] : [];
    array_unshift($recent, [
        'file' => $new,
        'type' => $type,
        'size' => $size,
        'date' => date('Y-m-d H:i:s')
    ]);
    $stats['recent'] = array_slice($recent, 0, 50);

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($stats, JSON_PRETTY_PRINT));
    flock($fp, LOCK_UN);
    fclose($fp);
}

echo json_encode([
    'success' => true,
    'url' => uploads_base_url() . $new,
    'filename' => $new,
    'message' => 'Upload realizado com sucesso'
], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
