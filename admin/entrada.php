<?php
// Entrada do painel: senha e, com o segundo fator ligado, o código. Chamada pelo admin.php sem sessão aberta.
// Ver specs/componentes/painel-entrada.md.
if (!defined('ADMIN_DIR')) {
    http_response_code(404);
    exit;
}

function entrar($detalhe)
{
    // as falhas só zeram aqui, com a entrada completa: senha certa sozinha não devolve tentativas
    rate_hits(login_key(), LOGIN_WINDOW_SEC, false, true);
    // id novo no login, o de antes pode ter sido plantado
    session_regenerate_id(true);
    unset($_SESSION['senha_ok']);
    $_SESSION['admin'] = true;
    $_SESSION['admin_login_time'] = time();
    log_action('login', $detalhe, 'ok');
    header('Location: admin.php');
    exit;
}

$erro = '';
$passwordHash = get_password_hash();
$ehPost = $_SERVER['REQUEST_METHOD'] === 'POST';
$recuperacao = isset($_GET['recuperacao']) || isset($_POST['recuperacao']);

if (isset($_GET['recomecar'])) {
    unset($_SESSION['senha_ok']);
    header('Location: admin.php');
    exit;
}

try {
    $segundoFator = sf_ligado();
} catch (RuntimeException $e) {
    // na dúvida a porta fica fechada
    $segundoFator = true;
    $passwordHash = '';
    $erro = $e->getMessage();
}

$noCodigo = $segundoFator && (time() - ($_SESSION['senha_ok'] ?? 0)) < SF_JANELA_SENHA;

if ($passwordHash === '') {
    // sem senha definida na instalação ninguém entra, nem com senha "padrão"
    $noCodigo = false;
    $erro = $erro ?: 'Painel sem senha definida. Defina ADMIN_PASSWORD_HASH no servidor ou rode "php admin/definir-senha.php" (veja o README).';
    if ($ehPost) {
        log_action('login', 'Tentativa com o painel fechado', 'fail');
    }
} elseif ($ehPost && rate_hits(login_key(), LOGIN_WINDOW_SEC) >= LOGIN_MAX_FAILS) {
    http_response_code(429);
    $erro = 'Muitas tentativas. Aguarde 15 minutos e tente de novo.';
    log_action('login', 'Bloqueado por excesso de tentativas', 'fail');
} elseif ($ehPost && isset($_POST['codigo'])) {
    if (!$noCodigo) {
        $erro = 'O tempo para digitar o código acabou. Digite a senha de novo.';
    } elseif ($como = sf_usar($_POST['codigo'])) {
        entrar($como === 'recuperacao'
            ? 'Entrada com código de recuperação, restam ' . sf_codigos_restantes()
            : 'Entrada com segundo fator');
    } else {
        rate_hits(login_key(), LOGIN_WINDOW_SEC, true);
        $erro = $recuperacao ? 'Código de recuperação incorreto ou já usado.' : SF_ERRO;
        log_action('login', 'Código do segundo fator incorreto', 'fail');
    }
} elseif ($ehPost && isset($_POST['senha']) && is_string($_POST['senha'])) {
    if (password_verify($_POST['senha'], $passwordHash)) {
        if (!$segundoFator) {
            entrar('Login bem-sucedido');
        }
        session_regenerate_id(true);
        $_SESSION['senha_ok'] = time();
        header('Location: admin.php');
        exit;
    }
    rate_hits(login_key(), LOGIN_WINDOW_SEC, true);
    $erro = 'Senha incorreta.';
    log_action('login', 'Senha incorreta', 'fail');
}

$campo = $noCodigo ? 'codigo' : 'senha';
$ligaErro = $erro ? 'aria-invalid="true" aria-describedby="erroEntrada"' : '';
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="theme-color" content="#0a0a0f">
    <title><?= $noCodigo ? 'Código' : 'Entrar' ?> | Painel do gerador de assinaturas</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="stylesheet" href="<?= asset('admin.css') ?>">
    <link rel="icon" type="image/webp" href="../img/logo-nova.webp">
</head>

<body class="admin-body">
    <main class="login-wrapper">
        <div class="login-card <?= $erro ? 'shake' : '' ?>">
            <div class="text-center">
                <img src="../img/logo-nova.webp" alt="Rugemtugem" class="login-logo">
                <h1 class="login-titulo"><?= $noCodigo ? ($recuperacao ? 'Código de recuperação' : 'Código do aplicativo') : 'Painel administrativo' ?></h1>
                <p class="login-subtitle"><?= $noCodigo
                    ? ($recuperacao ? 'Digite um dos códigos que você guardou. Cada um vale uma vez.' : 'Abra o aplicativo autenticador e digite o código de Assinaturas.')
                    : 'Gerador de assinaturas' ?></p>
            </div>

            <?php if ($erro): ?>
                <p class="login-erro" id="erroEntrada" role="alert">
                    <i class="bi bi-exclamation-circle" aria-hidden="true"></i> <span><?= htmlspecialchars($erro) ?></span>
                </p>
            <?php endif; ?>

            <form method="post" action="admin.php">
                <?php if ($noCodigo): ?>
                    <label class="form-label" for="campoEntrada"><?= $recuperacao ? 'Código de recuperação' : 'Código de 6 números' ?></label>
                    <?php if ($recuperacao): ?>
                        <input type="hidden" name="recuperacao" value="1">
                        <input type="text" name="codigo" id="campoEntrada" class="form-control login-codigo" required autofocus autocomplete="off"
                            autocapitalize="characters" spellcheck="false" maxlength="20" <?= $ligaErro ?>>
                    <?php else: ?>
                        <input type="text" name="codigo" id="campoEntrada" class="form-control login-codigo" required autofocus inputmode="numeric"
                            autocomplete="one-time-code" maxlength="10" <?= $ligaErro ?>>
                    <?php endif; ?>
                <?php else: ?>
                    <label class="form-label" for="campoEntrada">Senha de acesso</label>
                    <div class="login-senha">
                        <input type="password" name="senha" id="campoEntrada" class="form-control" required autofocus
                            autocomplete="current-password" <?= $ligaErro ?>>
                        <button type="button" id="verSenha" aria-label="Mostrar senha"><i class="bi bi-eye" aria-hidden="true"></i></button>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn-login">Entrar</button>
            </form>

            <div class="login-links">
                <?php if ($noCodigo): ?>
                    <?php if ($recuperacao): ?>
                        <a href="admin.php">Usar o aplicativo</a>
                    <?php else: ?>
                        <a href="admin.php?recuperacao=1">Usar código de recuperação</a>
                    <?php endif; ?>
                    <a href="admin.php?recomecar=1">Voltar para a senha</a>
                <?php else: ?>
                    <a href="../"><i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar ao gerador</a>
                <?php endif; ?>
            </div>
        </div>
    </main>

    <script>
        const campo = document.getElementById('campoEntrada');
        <?php if ($erro): ?>campo.focus(); campo.select();<?php endif; ?>

        document.getElementById('verSenha')?.addEventListener('click', (e) => {
            const mostrar = campo.type === 'password';
            campo.type = mostrar ? 'text' : 'password';
            e.currentTarget.setAttribute('aria-label', mostrar ? 'Ocultar senha' : 'Mostrar senha');
            e.currentTarget.firstElementChild.className = mostrar ? 'bi bi-eye-slash' : 'bi bi-eye';
        });
    </script>
</body>

</html>
