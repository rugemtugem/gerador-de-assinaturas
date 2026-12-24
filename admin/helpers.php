<?php
/**
 * Admin Helpers — Funções utilitárias do painel administrativo
 * @version 2.0 — Command Center
 */

// ===== PATHS =====
define('ADMIN_DIR', __DIR__);
// se o servidor não for Apache, aponto ASSINATURA_DATA_DIR para fora da pasta pública
define('DATA_DIR', rtrim(env_value('ASSINATURA_DATA_DIR') ?: ADMIN_DIR . '/data', '/\\') . '/');
define('UPLOADS_DIR', realpath(ADMIN_DIR . '/../uploads') . '/');
define('CONFIG_FILE', DATA_DIR . 'config.json');
// stats ficava na raiz e qualquer um baixava a lista dos uploads
define('STATS_FILE', DATA_DIR . 'stats.json');
define('ACTIVITY_LOG', DATA_DIR . 'activity.log');
// arquivo .php de propósito: pedido direto pelo navegador não devolve o hash
define('PASSWORD_FILE', DATA_DIR . 'admin-senha.php');
define('LIMITS_FILE', DATA_DIR . 'limites.json');
define('IMAGE_EXTENSIONS', ['jpg', 'jpeg', 'png', 'gif', 'webp']);

define('LOGIN_MAX_FAILS', 5);
define('LOGIN_WINDOW_SEC', 900);
define('UPLOAD_MAX_PER_HOUR', 30);

date_default_timezone_set('America/Sao_Paulo');

// Garante que data/ existe
if (!is_dir(DATA_DIR))
    mkdir(DATA_DIR, 0755, true);

// stats antigo da raiz vai junto para a pasta protegida
if (!file_exists(STATS_FILE) && file_exists(dirname(ADMIN_DIR) . '/stats.json')) {
    @rename(dirname(ADMIN_DIR) . '/stats.json', STATS_FILE);
}

function env_value($name)
{
    $v = getenv($name);
    if ($v === false || $v === '') {
        $v = $_SERVER[$name] ?? '';
    }
    return is_string($v) ? trim($v) : '';
}

/**
 * Hash da senha do admin. Vem do ambiente ou do arquivo criado na instalação, nunca do código.
 * Sem nenhum dos dois devolve '' e o login fica recusado.
 */
function get_password_hash()
{
    $hash = env_value('ADMIN_PASSWORD_HASH');
    if ($hash === '' && is_file(PASSWORD_FILE)) {
        $fromFile = include PASSWORD_FILE;
        $hash = is_string($fromFile) ? trim($fromFile) : '';
    }
    // só aceito hash de verdade, texto puro aqui seria senha em claro
    return (password_get_info($hash)['algo'] ?? null) ? $hash : '';
}

function password_from_env()
{
    return env_value('ADMIN_PASSWORD_HASH') !== '';
}

function save_password_hash($hash)
{
    $php = "<?php\nreturn " . var_export($hash, true) . ";\n";
    $ok = file_put_contents(PASSWORD_FILE, $php, LOCK_EX) !== false;
    @chmod(PASSWORD_FILE, 0600);
    if (function_exists('opcache_invalidate')) {
        @opcache_invalidate(PASSWORD_FILE, true);
    }
    return $ok;
}

/**
 * Contador simples por chave (login por IP, upload por IP), guardado em arquivo.
 */
function rate_hits($key, $windowSec, $add = false, $clear = false)
{
    $fp = fopen(LIMITS_FILE, 'c+');
    if (!$fp)
        return 0;
    flock($fp, LOCK_EX);
    $data = json_decode(stream_get_contents($fp) ?: '[]', true);
    if (!is_array($data))
        $data = [];

    $now = time();
    // aproveito para jogar fora o que já venceu (janela maior é de 1 hora)
    foreach ($data as $k => $times) {
        $data[$k] = array_values(array_filter((array) $times, fn($t) => $t > $now - 3600));
        if (!$data[$k])
            unset($data[$k]);
    }

    if ($clear)
        unset($data[$key]);
    if ($add)
        $data[$key][] = $now;

    $count = count(array_filter($data[$key] ?? [], fn($t) => $t > $now - $windowSec));

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    flock($fp, LOCK_UN);
    fclose($fp);
    return $count;
}

/**
 * Quem está do outro lado. No contêiner todo pedido chega pelo proxy, então o endereço vem do cabeçalho dele.
 * Só acredito no cabeçalho se quem conecta é da rede interna, e só no último valor: os da esquerda o visitante inventa.
 */
function client_ip()
{
    $direto = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $deFora = filter_var($direto, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    $lista = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR'] ?? '');
    $ultimo = trim(end($lista));
    return !$deFora && filter_var($ultimo, FILTER_VALIDATE_IP) ? $ultimo : $direto;
}

/** Endereço para contar limite. Em IPv6 uma casa só tem milhões deles, então conto o bloco. */
function limit_ip()
{
    $ip = client_ip();
    return strpos($ip, ':') === false ? $ip : bin2hex(substr((string) inet_pton($ip), 0, 8));
}

function login_key()
{
    return 'login|' . limit_ip();
}

/** Arquivo do painel com a versão junto: o navegador guarda por uma semana. */
function asset($file)
{
    return 'assets/' . $file . '?v=' . substr(md5_file(ADMIN_DIR . '/assets/' . $file), 0, 8);
}

function is_https()
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || strtolower($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
}

/**
 * Caminho público da pasta do projeto ('' na raiz do domínio), calculado de onde o script está.
 */
function base_path()
{
    $root = realpath(dirname(ADMIN_DIR));
    $script = realpath($_SERVER['SCRIPT_FILENAME'] ?? '');
    $name = $_SERVER['SCRIPT_NAME'] ?? '';
    if ($root && $script && strpos($script, $root) === 0) {
        $rel = str_replace('\\', '/', substr($script, strlen($root)));
        if ($rel !== '' && substr($name, -strlen($rel)) === $rel) {
            return rtrim(substr($name, 0, -strlen($rel)), '/');
        }
    }
    return '';
}

function uploads_base_url()
{
    return (is_https() ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . base_path() . '/uploads/';
}

function start_session()
{
    if (session_status() === PHP_SESSION_ACTIVE)
        return;
    // cookie fechado: script da página não lê e outro site não manda junto
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    session_start();
}

function csrf_token()
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

/**
 * Todo POST do painel passa aqui. Sem o token da sessão e sem JSON declarado, não executa.
 */
function csrf_check()
{
    $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $isJson = stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') === 0;
    if (!$isJson || empty($_SESSION['csrf']) || !is_string($sent) || !hash_equals($_SESSION['csrf'], $sent)) {
        log_action('config', 'Pedido recusado: token CSRF ausente ou inválido', 'fail');
        json_response(['error' => 'Pedido recusado. Recarregue o painel e tente de novo.'], 403);
    }
}

/**
 * Verifica autenticação. Se não autenticado, redireciona ou retorna 401.
 * @param bool $isApi — Se true, retorna JSON 401 ao invés de redirecionar
 */
function auth_check($isApi = false)
{
    start_session();

    // o timeout vale para as APIs também, antes só a página conferia
    if (isset($_SESSION['admin'])) {
        $timeout = (int) (get_config()['auth']['session_timeout_min'] ?? 60) * 60;
        if ($timeout > 0 && (time() - ($_SESSION['admin_login_time'] ?? 0)) > $timeout) {
            log_action('logout', 'Timeout de sessão', 'ok');
            $_SESSION = [];
            session_destroy();
        } else {
            $_SESSION['admin_login_time'] = time(); // refresh
        }
    }

    if (!isset($_SESSION['admin'])) {
        if ($isApi) {
            json_response(['error' => 'Não autenticado'], 401);
        }
        header('Location: admin.php');
        exit;
    }
}

/**
 * Retorna configuração do sistema
 */
function get_config()
{
    if (!file_exists(CONFIG_FILE)) {
        $default = [
            'auth' => [
                'session_timeout_min' => 60
            ],
            'uploads' => [
                'max_size_mb' => 5,
                'allowed_extensions' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
                'storage_path' => '../uploads/',
                'max_total_mb' => 500
            ],
            'system' => [
                'site_name' => 'Rugemtugem Assinaturas',
                'admin_email' => 'admin@rugemtugem.dev',
                'maintenance_mode' => false
            ]
        ];
        save_config($default);
        return $default;
    }
    $config = json_decode(file_get_contents(CONFIG_FILE), true);
    // hash que sobrou de instalação antiga não vale mais (podia ser o da senha padrão)
    unset($config['auth']['password_hash']);
    return $config;
}

/**
 * Salva configuração (com backup)
 */
function save_config($config)
{
    unset($config['auth']['password_hash']);
    if (file_exists(CONFIG_FILE)) {
        copy(CONFIG_FILE, CONFIG_FILE . '.bak');
    }
    file_put_contents(CONFIG_FILE, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * Registra ação no activity log (JSONL, rotação 500)
 */
function log_action($action, $detail = '', $status = 'ok')
{
    $entry = json_encode([
        'ts' => date('c'),
        'action' => $action,
        'user' => 'admin',
        'detail' => $detail,
        'ip' => client_ip(),
        'status' => $status
    ], JSON_UNESCAPED_UNICODE);

    // Append
    file_put_contents(ACTIVITY_LOG, $entry . "\n", FILE_APPEND);
    // no terminal quem roda é o root: sem devolver o dono, o site não escreve mais no log e a entrada quebra
    if (PHP_SAPI === 'cli')
        @chown(ACTIVITY_LOG, fileowner(DATA_DIR));

    // Rotação: manter apenas 500 linhas
    if (file_exists(ACTIVITY_LOG)) {
        $lines = file(ACTIVITY_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if (count($lines) > 500) {
            $lines = array_slice($lines, -500);
            file_put_contents(ACTIVITY_LOG, implode("\n", $lines) . "\n");
        }
    }
}

/**
 * Retorna todos os logs como array
 */
function get_logs($limit = 100)
{
    if (!file_exists(ACTIVITY_LOG))
        return [];
    $lines = file(ACTIVITY_LOG, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    $logs = [];
    foreach (array_reverse($lines) as $line) {
        $entry = json_decode($line, true);
        if ($entry)
            $logs[] = $entry;
        if (count($logs) >= $limit)
            break;
    }
    return $logs;
}

/**
 * Resposta JSON padronizada
 */
function json_response($data, $code = 200)
{
    http_response_code($code);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

/**
 * Deleção segura de arquivo (com validação de path traversal)
 */
function safe_delete($filename)
{
    $filename = basename($filename); // strip path
    $filePath = UPLOADS_DIR . $filename;
    $realPath = realpath($filePath);

    // Path traversal check
    if (!$realPath || strpos($realPath, realpath(UPLOADS_DIR)) !== 0) {
        return ['success' => false, 'error' => 'Caminho inválido'];
    }

    if (!file_exists($realPath)) {
        return ['success' => false, 'error' => 'Arquivo não encontrado'];
    }

    // só imagem: sem isso dava para apagar o index.html e o .htaccess da pasta
    if (!in_array(strtolower(pathinfo($realPath, PATHINFO_EXTENSION)), IMAGE_EXTENSIONS, true)) {
        return ['success' => false, 'error' => 'Tipo de arquivo não permitido'];
    }

    $size = filesize($realPath);
    if (unlink($realPath)) {
        log_action('delete', "$filename ({$size}b)", 'ok');
        return ['success' => true, 'file' => $filename, 'size' => $size];
    }
    return ['success' => false, 'error' => 'Falha ao deletar'];
}

/**
 * Lista todos os uploads com metadados
 */
function get_all_uploads()
{
    $uploads = [];
    $files = glob(UPLOADS_DIR . '*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE);
    if (!$files)
        return $uploads;

    $baseUrl = uploads_base_url();

    foreach ($files as $file) {
        $name = basename($file);
        $size = filesize($file);
        $mtime = filemtime($file);
        $uploads[] = [
            'filename' => $name,
            'type' => detect_upload_type($name),
            'size' => $size,
            'size_kb' => round($size / 1024, 1),
            'date' => date('Y-m-d H:i:s', $mtime),
            'timestamp' => $mtime,
            'url' => $baseUrl . $name,
            'is_new' => (time() - $mtime) < 86400 // <24h
        ];
    }

    // Ordenar por data (mais recente primeiro)
    usort($uploads, fn($a, $b) => $b['timestamp'] - $a['timestamp']);
    return $uploads;
}

/**
 * Detecta tipo do upload pelo nome (heurística)
 */
function detect_upload_type($filename)
{
    // Check stats.json for type info
    if (file_exists(STATS_FILE)) {
        $stats = json_decode(file_get_contents(STATS_FILE), true);
        if (!empty($stats['recent'])) {
            foreach ($stats['recent'] as $r) {
                if (($r['file'] ?? '') === $filename) {
                    // nunca devolvo o texto gravado, ele veio do visitante
                    return ($r['type'] ?? '') === 'logo' ? 'logo' : 'foto';
                }
            }
        }
    }
    return 'foto'; // default
}

/**
 * Recalcula e grava stats.json a partir dos arquivos reais
 */
function update_stats()
{
    $uploads = get_all_uploads();
    $totalBytes = 0;
    $photos = 0;
    $logos = 0;
    $recent = [];

    foreach ($uploads as $u) {
        $totalBytes += $u['size'];
        if ($u['type'] === 'logo')
            $logos++;
        else
            $photos++;
    }

    // Manter recent do stats existente se disponível
    if (file_exists(STATS_FILE)) {
        $existing = json_decode(file_get_contents(STATS_FILE), true);
        $recent = $existing['recent'] ?? [];
    }

    $stats = [
        'total_uploads' => count($uploads),
        'photos' => $photos,
        'logos' => $logos,
        'total_bytes' => $totalBytes,
        'recent' => array_slice($recent, 0, 50)
    ];

    file_put_contents(STATS_FILE, json_encode($stats, JSON_PRETTY_PRINT));
    return $stats;
}

/**
 * Calcula uploads por dia nos últimos 7 dias
 */
function get_uploads_7d()
{
    $days = [];
    for ($i = 6; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-{$i} days"));
        $days[$date] = 0;
    }

    $files = glob(UPLOADS_DIR . '*.{jpg,jpeg,png,gif,webp}', GLOB_BRACE);
    if ($files) {
        foreach ($files as $file) {
            $date = date('Y-m-d', filemtime($file));
            if (isset($days[$date])) {
                $days[$date]++;
            }
        }
    }

    return array_values($days);
}

/**
 * Informações de saúde do sistema
 */
function get_system_status()
{
    return [
        'uploads_writable' => is_writable(UPLOADS_DIR),
        'php_version' => phpversion(),
        'free_mb' => round(disk_free_space(UPLOADS_DIR) / (1024 * 1024), 1),
        'max_upload_mb' => min(
            (int) ini_get('upload_max_filesize'),
            (int) ini_get('post_max_size')
        ),
        'stats_updated' => file_exists(STATS_FILE) ? date('c', filemtime(STATS_FILE)) : null
    ];
}

/**
 * Formata bytes para leitura humana
 */
function format_bytes($bytes)
{
    if ($bytes >= 1048576)
        return round($bytes / 1048576, 1) . ' MB';
    if ($bytes >= 1024)
        return round($bytes / 1024, 1) . ' KB';
    return $bytes . ' B';
}

require_once __DIR__ . '/segundo-fator.php';
