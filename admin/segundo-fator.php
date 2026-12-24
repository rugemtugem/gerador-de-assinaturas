<?php
// Segundo fator do painel: código do aplicativo autenticador (RFC 6238). Ver specs/componentes/painel-entrada.md.
// Nada aqui vai para o log nem para o backup.

// pedido direto pelo navegador não faz nada
if (!defined('ADMIN_DIR')) {
    http_response_code(404);
    exit;
}

define('SF_ARQUIVO', DATA_DIR . 'admin-segundo-fator.php');
define('SF_JANELA_SENHA', 900);
define('SF_ERRO', 'Código incorreto. Confira se a hora do celular está certa.');
define('SF_BASE32', 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567');

/**
 * Lê e, se $mudar devolver um array, grava, tudo com o arquivo travado: sem isso dois pedidos
 * juntos usariam o mesmo código. Devolver false apaga. O "exit" na primeira linha é para quem
 * abrir o arquivo pelo navegador num servidor que não lê .htaccess.
 */
function sf_dados($mudar = null)
{
    if ($mudar === null && !is_file(SF_ARQUIVO))
        return null;
    $fp = @fopen(SF_ARQUIVO, 'c+');
    if (!$fp)
        throw new RuntimeException('Não consegui abrir o arquivo do segundo fator. Confira a permissão da pasta de dados.');
    @chmod(SF_ARQUIVO, 0600);
    flock($fp, LOCK_EX);
    $dados = json_decode(substr((string) strstr((string) stream_get_contents($fp), "\n"), 1), true);
    $dados = is_array($dados) && !empty($dados['chave']) ? $dados : null;
    if ($mudar !== null) {
        $novo = $mudar($dados);
        if ($novo === false) {
            unlink(SF_ARQUIVO);
            $dados = null;
        } elseif ($novo !== null) {
            ftruncate($fp, 0);
            rewind($fp);
            fwrite($fp, "<?php exit; ?>\n" . json_encode($novo));
            fflush($fp);
            $dados = $novo;
        }
    }
    flock($fp, LOCK_UN);
    fclose($fp);
    return $dados;
}

function sf_ligado()
{
    if (!is_file(SF_ARQUIVO))
        return false;
    // arquivo vazio ou ilegível é problema (disco cheio, permissão), e não "desligado": a entrada fecha
    if (sf_dados() === null)
        throw new RuntimeException('O arquivo do segundo fator está estragado. No servidor, rode "php admin/definir-senha.php --desligar-segundo-fator".');
    return true;
}

function sf_nova_chave()
{
    $chave = '';
    for ($i = 0; $i < 32; $i++)
        $chave .= SF_BASE32[random_int(0, 31)];
    return $chave;
}

function sf_codigo($chave, $passo)
{
    $bits = '';
    foreach (str_split($chave) as $letra)
        $bits .= str_pad(decbin((int) strpos(SF_BASE32, $letra)), 5, '0', STR_PAD_LEFT);
    $bin = '';
    foreach (str_split($bits, 8) as $byte)
        if (strlen($byte) === 8)
            $bin .= chr(bindec($byte));
    $h = hash_hmac('sha1', pack('J', $passo), $bin, true);
    $n = unpack('N', substr($h, ord($h[19]) & 15, 4))[1] & 0x7fffffff;
    return str_pad((string) ($n % 1000000), 6, '0', STR_PAD_LEFT);
}

/** Passo de 30 segundos em que o código vale, ou null. $ultimo barra o código já usado e os mais velhos. */
function sf_passo($chave, $codigo, $ultimo = 0, $agora = null)
{
    $codigo = preg_replace('/\s+/', '', (string) $codigo);
    $atual = intdiv($agora ?? time(), 30);
    foreach ([$atual, $atual - 1, $atual + 1] as $passo)
        if ($passo > $ultimo && hash_equals(sf_codigo($chave, $passo), $codigo))
            return $passo;
    return null;
}

function sf_resumo($codigo)
{
    // o código tem 50 bits de sorteio, então um hash simples basta
    return hash('sha256', strtoupper(preg_replace('/[^a-z0-9]/i', '', (string) $codigo)));
}

function sf_novos_codigos()
{
    $lista = [];
    for ($i = 0; $i < 8; $i++) {
        $c = substr(sf_nova_chave(), 0, 10);
        $lista[] = substr($c, 0, 5) . '-' . substr($c, 5);
    }
    return $lista;
}

/** Confere e gasta. Devolve 'aplicativo', 'recuperacao' ou null. */
function sf_usar($codigo)
{
    if (!is_string($codigo) || !is_file(SF_ARQUIVO))
        return null;
    $como = null;
    sf_dados(function ($d) use ($codigo, &$como) {
        if (!$d)
            return null;
        $passo = sf_passo($d['chave'], $codigo, $d['ultimo'] ?? 0);
        if ($passo !== null) {
            $como = 'aplicativo';
            $d['ultimo'] = $passo;
            return $d;
        }
        $i = array_search(sf_resumo($codigo), $d['codigos'] ?? [], true);
        if ($i !== false) {
            $como = 'recuperacao';
            array_splice($d['codigos'], $i, 1);
            return $d;
        }
        return null;
    });
    return $como;
}

function sf_codigos_restantes()
{
    return count(sf_dados()['codigos'] ?? []);
}

function sf_link($chave)
{
    $quem = rawurlencode('Assinaturas') . ':' . rawurlencode('painel');
    return "otpauth://totp/$quem?secret=$chave&issuer=" . rawurlencode('Assinaturas') . '&algorithm=SHA1&digits=6&period=30';
}

/** Ações de Configurações. Sempre responde e termina. */
function sf_api($input)
{
    $passo = $input['passo'] ?? '';
    $codigo = $input['codigo'] ?? '';
    $limite = login_key();
    $campo = fn($nome, $erro, $http = 400) => json_response(['error' => $erro, 'campo' => $nome], $http);
    // erro aqui conta no mesmo limite da entrada
    $errou = function ($nome, $erro, $log) use ($limite, $campo) {
        rate_hits($limite, LOGIN_WINDOW_SEC, true);
        log_action('config', $log, 'fail');
        $campo($nome, $erro);
    };
    if (in_array($passo, ['provar', 'codigos', 'desligar'], true) && rate_hits($limite, LOGIN_WINDOW_SEC) >= LOGIN_MAX_FAILS)
        $campo('codigo', 'Muitas tentativas. Aguarde 15 minutos e tente de novo.', 429);

    if (in_array($passo, ['iniciar', 'provar', 'ligar'], true) && sf_ligado())
        json_response(['error' => 'O segundo fator já está ligado. Recarregue a página.'], 409);
    if (in_array($passo, ['codigos', 'desligar'], true) && !sf_ligado())
        json_response(['error' => 'O segundo fator já está desligado. Recarregue a página.'], 409);

    switch ($passo) {
        case 'iniciar':
            // só vale depois de "Ligar agora"; até lá mora na sessão
            $chave = sf_nova_chave();
            $_SESSION['sf_novo'] = ['chave' => $chave];
            json_response(['success' => true, 'chave' => trim(chunk_split($chave, 4, ' ')), 'link' => sf_link($chave)]);

        case 'provar':
            $chave = $_SESSION['sf_novo']['chave'] ?? '';
            if ($chave === '')
                json_response(['error' => 'Comece de novo: a chave desta tela venceu.'], 409);
            $visto = sf_passo($chave, is_string($codigo) ? $codigo : '');
            if ($visto === null)
                $errou('codigo', SF_ERRO, 'Segundo fator: código incorreto ao ligar');
            $codigos = sf_novos_codigos();
            $_SESSION['sf_novo'] = ['chave' => $chave, 'ultimo' => $visto, 'codigos' => array_map('sf_resumo', $codigos)];
            json_response(['success' => true, 'codigos' => $codigos]);

        case 'ligar':
            $novo = $_SESSION['sf_novo'] ?? [];
            if (empty($novo['codigos']) || ($input['guardei'] ?? false) !== true)
                json_response(['error' => 'Confira o código e guarde os códigos de recuperação antes de ligar.'], 400);
            sf_dados(fn() => $novo);
            unset($_SESSION['sf_novo']);
            log_action('config', 'Segundo fator ligado', 'ok');
            json_response(['success' => true]);

        case 'codigos':
            // só com o aplicativo: um código de recuperação não pode gerar outros oito
            if (!is_string($codigo) || !preg_match('/^\s*\d{3}\s*\d{3}\s*$/', $codigo) || sf_usar($codigo) !== 'aplicativo')
                $errou('codigo', SF_ERRO, 'Segundo fator: código incorreto ao gerar códigos');
            $codigos = sf_novos_codigos();
            sf_dados(function ($d) use ($codigos) {
                if (!$d)
                    return null;
                $d['codigos'] = array_map('sf_resumo', $codigos);
                return $d;
            });
            log_action('config', 'Códigos de recuperação trocados', 'ok');
            json_response(['success' => true, 'codigos' => $codigos]);

        case 'desligar':
            if (!is_string($input['senha'] ?? null) || !password_verify($input['senha'], get_password_hash()))
                $errou('senha', 'Senha incorreta.', 'Segundo fator: senha incorreta ao desligar');
            if (!sf_usar($codigo))
                $errou('codigo', SF_ERRO, 'Segundo fator: código incorreto ao desligar');
            sf_dados(fn() => false);
            log_action('config', 'Segundo fator desligado', 'ok');
            json_response(['success' => true]);
    }
    json_response(['error' => 'Ação desconhecida'], 400);
}
