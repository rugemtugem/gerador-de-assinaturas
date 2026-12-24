<?php
// Define a senha do painel na instalação. Roda só no terminal do servidor:
//   php admin/definir-senha.php           grava o hash em data/admin-senha.php (fora do git)
//   php admin/definir-senha.php --hash    só mostra o hash, para pôr em ADMIN_PASSWORD_HASH
//   php admin/definir-senha.php --desligar-segundo-fator    perdeu o celular e os códigos de recuperação

// pelo navegador não faz nada, senão qualquer um definia a senha
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/helpers.php';

if (in_array('--desligar-segundo-fator', $argv, true)) {
    if (!is_file(SF_ARQUIVO)) {
        fwrite(STDOUT, "O segundo fator já estava desligado.\n");
        exit(0);
    }
    if (!unlink(SF_ARQUIVO)) {
        fwrite(STDERR, 'Não consegui apagar ' . SF_ARQUIVO . ". Confira a permissão da pasta.\n");
        exit(1);
    }
    log_action('config', 'Segundo fator desligado pelo terminal', 'ok');
    fwrite(STDOUT, "Segundo fator desligado. A senha continua a mesma.\n");
    exit(0);
}

$onlyHash = in_array('--hash', $argv, true);

function ask_hidden($label)
{
    // pergunta vai no stderr, assim o --hash sai limpo para copiar
    fwrite(STDERR, $label);
    $tty = stream_isatty(STDIN);
    if ($tty) {
        shell_exec('stty -echo');
    }
    $value = rtrim((string) fgets(STDIN), "\r\n");
    if ($tty) {
        shell_exec('stty echo');
        fwrite(STDOUT, "\n");
    }
    return $value;
}

$pass = ask_hidden('Nova senha do painel (mínimo 8 caracteres): ');
if (strlen($pass) < 8) {
    fwrite(STDERR, "Senha curta demais.\n");
    exit(1);
}
if (ask_hidden('Repita a senha: ') !== $pass) {
    fwrite(STDERR, "As senhas não batem.\n");
    exit(1);
}

$hash = password_hash($pass, PASSWORD_BCRYPT);

if ($onlyHash) {
    fwrite(STDOUT, $hash . "\n");
    exit(0);
}

if (password_from_env()) {
    fwrite(STDERR, "ADMIN_PASSWORD_HASH está definida no ambiente e vale por cima do arquivo. Troque lá.\n");
    exit(1);
}

if (!save_password_hash($hash)) {
    fwrite(STDERR, 'Não consegui gravar ' . PASSWORD_FILE . ". Confira a permissão da pasta.\n");
    exit(1);
}
fwrite(STDOUT, 'Senha gravada em ' . PASSWORD_FILE . "\n");
