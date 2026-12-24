<?php
// php tests/painel-entrada.test.php   (sobe um php -S com dados descartáveis; precisa de curl e zip)
$dados = sys_get_temp_dir() . '/assinaturas-teste-' . getmypid();
mkdir($dados, 0700);
putenv("ASSINATURA_DATA_DIR=$dados");
putenv('ADMIN_PASSWORD_HASH=' . password_hash('senha-de-teste', PASSWORD_BCRYPT, ['cost' => 4]));
$raiz = dirname(__DIR__);
require "$raiz/admin/helpers.php";
$ruim = 0;
function ok($certo, $nome)
{
    global $ruim;
    echo ($certo ? 'ok    ' : 'FALHA ') . $nome . "\n";
    $ruim += $certo ? 0 : 1;
}

// ---- código: exemplos da RFC 6238 (SHA1, os 6 últimos dígitos)
$rfc = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
foreach ([59 => '287082', 1111111109 => '081804', 1111111111 => '050471', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $t => $c)
    ok(sf_codigo($rfc, intdiv($t, 30)) === $c, "RFC 6238 em $t");
$t = 1234567890;
$p = intdiv($t, 30);
ok(sf_passo($rfc, sf_codigo($rfc, $p - 1), 0, $t) === $p - 1 && sf_passo($rfc, sf_codigo($rfc, $p + 1), 0, $t) === $p + 1, 'vale um vizinho de cada lado');
ok(sf_passo($rfc, sf_codigo($rfc, $p - 2), 0, $t) === null && sf_passo($rfc, sf_codigo($rfc, $p + 2), 0, $t) === null, 'dois passos de distância não valem');
ok(sf_passo($rfc, '005 924', 0, $t) === $p, 'aceita espaço no meio');
ok(sf_passo($rfc, '005924', $p, $t) === null && sf_passo($rfc, '', 0, $t) === null, 'repetido e vazio não valem');

// ---- endereço do visitante
$ip = function ($direto, $cab) {
    $_SERVER['REMOTE_ADDR'] = $direto;
    $_SERVER['HTTP_X_FORWARDED_FOR'] = $cab;
    return client_ip();
};
ok($ip('172.18.0.5', '203.0.113.7') === '203.0.113.7', 'pelo proxy: endereço do visitante');
ok($ip('172.18.0.5', '1.1.1.1, 203.0.113.7') === '203.0.113.7', 'pelo proxy: o que o visitante inventou à esquerda não conta');
ok($ip('8.8.8.8', '203.0.113.7') === '8.8.8.8', 'de fora direto: cabeçalho não conta');
ok($ip('172.18.0.5', 'lixo') === '172.18.0.5' && $ip('172.18.0.5', '') === '172.18.0.5', 'cabeçalho estragado ou ausente: fica o direto');
$ip('172.18.0.5', '2001:db8:1:2:3::1');
$a = limit_ip();
$ip('172.18.0.5', '2001:db8:1:2:9::9');
ok($a === limit_ip(), 'IPv6 da mesma casa conta junto');

// ---- entrada, por HTTP
$porta = 20000 + getmypid() % 20000;
$srv = proc_open([PHP_BINARY, '-S', "127.0.0.1:$porta", '-t', $raiz], [['file', '/dev/null', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']], $canos);
register_shutdown_function(function () use ($srv, $dados) {
    proc_terminate($srv);
    array_map('unlink', glob("$dados/*"));
    rmdir($dados);
});
for ($i = 0; $i < 50 && !@fsockopen('127.0.0.1', $porta); $i++)
    usleep(100000);

class Visita
{
    public $cookies = [], $http, $corpo, $csrf = '';
    function __construct(public $ip)
    {
    }
    function pede($url, $post = null, $json = false)
    {
        global $porta;
        $c = curl_init("http://127.0.0.1:$porta/admin/$url");
        $cab = ["X-Forwarded-For: {$this->ip}", 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($this->cookies), $this->cookies))];
        if ($json)
            array_push($cab, 'Content-Type: application/json', "X-CSRF-Token: {$this->csrf}");
        curl_setopt_array($c, [CURLOPT_RETURNTRANSFER => true, CURLOPT_HTTPHEADER => $cab, CURLOPT_HEADERFUNCTION => function ($c, $l) {
            if (preg_match('/^Set-Cookie: ([^=]+)=([^;]*)/i', $l, $m))
                $this->cookies[$m[1]] = $m[2];
            return strlen($l);
        }]);
        if ($post !== null)
            curl_setopt($c, CURLOPT_POSTFIELDS, $json ? json_encode($post) : http_build_query($post));
        $this->corpo = curl_exec($c);
        $this->http = curl_getinfo($c, CURLINFO_RESPONSE_CODE);
        if (preg_match('/name="csrf-token" content="(\w+)"/', $this->corpo, $m))
            $this->csrf = $m[1];
        return $this;
    }
    function senha($s = 'senha-de-teste')
    {
        $this->pede('admin.php', ['senha' => $s]);
        return $this->http === 302 ? $this->pede('admin.php') : $this;
    }
    function codigo($c, $mais = [])
    {
        $this->pede('admin.php', ['codigo' => $c] + $mais);
        return $this->http === 302 ? $this->pede('admin.php') : $this;
    }
    function sf($passo, $mais = [])
    {
        return json_decode($this->pede('api/stats.php', ['action' => 'segundo_fator', 'passo' => $passo] + $mais, true)->corpo, true);
    }
    function dentro()
    {
        return strpos($this->corpo, 'admin-sidebar') !== false;
    }
    function pedeCodigo()
    {
        return strpos($this->corpo, 'name="codigo"') !== false && !$this->dentro();
    }
}
$agora = fn($chave, $d = 0) => sf_codigo($chave, intdiv(time(), 30) + $d);
$zera = fn() => @unlink("$dados/limites.json");

$dono = new Visita('203.0.113.1');
ok($dono->senha()->dentro(), 'desligado: a senha basta');
$r = $dono->sf('iniciar');
$chave = str_replace(' ', '', $r['chave']);
ok(strlen($chave) === 32 && strpos($r['link'], "secret=$chave") !== false, 'chave nova, e o link traz a mesma');
ok(isset($dono->sf('ligar', ['guardei' => true])['error']), 'não liga sem provar o aplicativo');
ok($dono->sf('provar', ['codigo' => '000000'])['campo'] === 'codigo', 'código errado não prova');
$cod = $dono->sf('provar', ['codigo' => $agora($chave, -1)])['codigos'];
ok(count($cod) === 8 && count(array_unique($cod)) === 8, '8 códigos de recuperação');
ok(isset($dono->sf('ligar')['error']) && !is_file(SF_ARQUIVO), 'não liga sem a caixa marcada');
ok(!empty($dono->sf('ligar', ['guardei' => true])['success']) && sf_ligado(), 'liga');
ok((fileperms(SF_ARQUIVO) & 0777) === 0600, 'arquivo só do dono');
$bruto = file_get_contents(SF_ARQUIVO);
ok(!array_filter($cod, fn($c) => strpos($bruto, $c) !== false || strpos($bruto, str_replace('-', '', $c)) !== false), 'códigos de recuperação guardados só em resumo');

$zera();
$v = new Visita('203.0.113.2');
ok($v->senha()->pedeCodigo(), 'ligado: senha certa pede o código');
ok($v->pede('api/stats.php')->http === 401, 'só com a senha a API recusa');
ok($v->pede('api/export.php?type=backup')->http === 401, 'e o backup também');
ok(!$v->codigo($agora($chave, -1))->dentro(), 'o código usado para ligar não entra');
$usado = $agora($chave);
ok($v->codigo($usado)->dentro(), 'senha e código: entra');
$v2 = new Visita('203.0.113.3');
$v2->senha();
ok(!$v2->codigo($usado)->dentro(), 'o mesmo código não entra duas vezes');
ok(strpos($v2->corpo, 'Código incorreto. Confira se a hora do celular está certa.') !== false && strpos($v2->corpo, 'aria-describedby="erroEntrada"') !== false, 'erro com a frase certa, ligado ao campo');
ok($v2->codigo(strtolower($cod[0]), ['recuperacao' => 1])->dentro(), 'código de recuperação entra, em minúsculas também');
$v3 = new Visita('203.0.113.4');
$v3->senha();
ok(!$v3->codigo($cod[0], ['recuperacao' => 1])->dentro() && sf_codigos_restantes() === 7, 'e só uma vez');
ok(!(new Visita('203.0.113.5'))->codigo($cod[1], ['recuperacao' => 1])->dentro() && sf_codigos_restantes() === 7, 'código sem a senha não entra nem gasta');

// ---- limite
$zera();
$m = new Visita('203.0.113.66');
for ($i = 0; $i < 4; $i++) {
    $m->senha();
    $m->codigo('000000');
}
$m->senha();
$m->codigo('000000');
ok($m->senha()->http === 429, 'senha certa no meio não devolve tentativas: 5 códigos errados travam');
ok((new Visita('203.0.113.7'))->senha()->pedeCodigo(), 'o erro de um não tranca o outro');
ok((new Visita('9.9.9.9, 203.0.113.66'))->senha()->http === 429, 'inventar endereço à esquerda não destranca');

// ---- backup e log
$zera();
$v->pede('api/export.php?type=backup');
file_put_contents("$dados/b.zip", $v->corpo);
$zip = new ZipArchive();
ok($zip->open("$dados/b.zip") === true, 'backup abre');
$tudo = '';
for ($i = 0; $i < $zip->numFiles; $i++)
    $tudo .= $zip->getNameIndex($i) . $zip->getFromIndex($i);
$tudo .= file_get_contents("$dados/activity.log");
ok(strpos($tudo, $chave) === false && strpos($tudo, 'segundo-fator') === false && strpos($tudo, $cod[1]) === false, 'backup e log sem a chave e sem os códigos');
ok(strpos($tudo, '203.0.113.66') !== false, 'o log mostra o endereço do visitante');

// ---- trocar códigos, desligar, resgate
ok($v->sf('codigos', ['codigo' => $cod[1]])['campo'] === 'codigo' && sf_codigos_restantes() === 7, 'código de recuperação não gera outros');
sf_dados(function ($d) {
    $d['ultimo'] = 0; // só para não esperar 30 segundos no teste
    return $d;
});
$novos = $v->sf('codigos', ['codigo' => $agora($chave)])['codigos'];
$v4 = new Visita('203.0.113.8');
$v4->senha();
ok(count($novos) === 8 && !$v4->codigo($cod[2], ['recuperacao' => 1])->dentro(), 'códigos novos, e os antigos param de valer');
ok($v->sf('desligar', ['senha' => 'errada', 'codigo' => $novos[0]])['campo'] === 'senha' && sf_codigos_restantes() === 8, 'desligar com senha errada não gasta o código');
ok($v->sf('desligar', ['senha' => 'senha-de-teste', 'codigo' => 'AAAAA-AAAAA'])['campo'] === 'codigo', 'desligar com código errado recusa');
file_put_contents(SF_ARQUIVO, '');
$z = new Visita('203.0.113.9');
ok(!$z->senha()->dentro() && !$z->pedeCodigo(), 'arquivo estragado fecha a entrada, não abre');
exec(PHP_BINARY . " $raiz/admin/definir-senha.php --desligar-segundo-fator", $s, $cod2);
clearstatcache();
ok($cod2 === 0 && !is_file(SF_ARQUIVO) && $z->senha()->dentro(), 'resgate pelo terminal desliga');
$zera();
$k = str_replace(' ', '', $z->sf('iniciar')['chave']);
$n = $z->sf('provar', ['codigo' => $agora($k)])['codigos'];
$z->sf('ligar', ['guardei' => true]);
ok(!empty($z->sf('desligar', ['senha' => 'senha-de-teste', 'codigo' => $n[3]])['success']) && !is_file(SF_ARQUIVO), 'desliga com senha e código de recuperação');

echo $ruim ? "$ruim FALHAS\n" : "tudo certo\n";
exit($ruim ? 1 : 0);
