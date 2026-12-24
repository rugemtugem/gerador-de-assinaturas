# Entrada do painel com segundo fator

Versão 1.0 (24/12/2026), **aprovada e no código**, provada em local. Ainda não foi para a produção. Código:
`admin/entrada.php`, `admin/segundo-fator.php`, `admin/helpers.php`, `admin/sections/settings.php`, `admin/api/stats.php`,
`admin/assets/admin.js` e `admin.css`.

## Para que serve

Pedir um código do aplicativo autenticador depois da senha. O painel apaga as fotos e os logos que as assinaturas já
enviadas mostram, então uma senha vazada estraga e-mail de gente que nem usa o painel.

Entra junto o conserto do limite de tentativas: no servidor, o endereço contado era o do proxy. Cinco erros de qualquer
pessoa trancavam o dono por 15 minutos, e o limite de 30 envios por hora valia para todos somados.

## Variantes

| Variante | Quando |
|---|---|
| Código do aplicativo | Segundo passo, com o segundo fator ligado |
| Código de recuperação | No lugar do aplicativo, por "Usar código de recuperação" |
| Segundo fator, em Configurações | Ligar, gerar outros códigos e desligar |

## Estados

| Estado | Como aparece |
|---|---|
| Ligando | Chave em texto com "Copiar a chave", link "Abrir no aplicativo" e campo do código |
| Códigos na tela | Os 8, uma vez só; "Ligar agora" espera a caixa "Guardei os códigos" |
| Código errado | "Código incorreto. Confira se a hora do celular está certa." |
| Muitas tentativas | A frase que a entrada já usa |
| Dois códigos ou menos | Aviso em texto, com a contagem |

## Comportamento

- Senha certa não abre a sessão: guarda por 15 minutos que a senha passou e pede o código.
- Código de 6 dígitos que muda a cada 30 segundos. Vale o atual e um vizinho de cada lado. O mesmo código não entra duas
  vezes.
- Erro de código conta no mesmo limite da senha, e as falhas só zeram ao terminar a entrada.
- Para ligar: digitar um código certo prova o aplicativo, e só então aparecem os 8 códigos de recuperação.
- Desligar pede a senha e um código, do aplicativo ou de recuperação.
- Nasce desligado. A chave fica num arquivo da pasta de dados, fora do repositório, fora do backup em ZIP e nunca no log.
- Perdeu tudo: `php admin/definir-senha.php --desligar-segundo-fator`, no terminal do servidor.
- O endereço do visitante só vem do cabeçalho do proxy quando quem conecta é da rede interna do contêiner, e só o último
  valor dele. Em IPv6 o limite conta o bloco da casa.
- Arquivo do segundo fator vazio ou estragado fecha a entrada, em vez de contar como desligado.
- Gerar outros códigos de recuperação pede o código do aplicativo; um de recuperação não serve.
- A pasta de dados responde 404 pelo navegador, por regra na raiz do site.

## Foco

Senha certa: campo do código. Erro: volta ao campo, com o texto selecionado. Códigos na tela: título do bloco.

## Acessibilidade

- Campos com rótulo ligado, inclusive o da senha, que hoje tem rótulo solto. "Mostrar senha" com nome e pelo teclado.
- Código do aplicativo com `inputmode="numeric"` e `autocomplete="one-time-code"`; o de recuperação troca para texto.
- Erro anunciado e ligado ao campo. Sem tremida no cartão com "reduzir movimento" ligado.

## Medidas

O cartão e os botões que já existem. Alvos de 44 px.

## Texto

"Segundo fator" e "aplicativo autenticador". Sem "Command Center" na entrada.

## Como conferir

- Teste em PHP com os valores de exemplo da RFC 6238: código certo, vizinho, vencido, repetido e limite.
- Backup em ZIP e log não trazem a chave.
- Dois visitantes pelo proxy: o erro de um não tranca o outro; cabeçalho inventado de fora não engana.
- Navegador, em 375 e 1280 px: ligar, entrar dos dois jeitos e desligar.

## Hoje no código

Tudo acima. Testes: `php tests/painel-entrada.test.php`. Falta ver no ar se o log mostra o endereço de verdade.

## Decisões

Aprovadas pelo dono em 24/12/2026:

1. **Aplicativo autenticador, e não código por e-mail.** O gerador não manda e-mail, e assim ele
   não passa a guardar senha de caixa nenhuma, que foi o que falhou no Calcula Imóveis em 24/12/2026.
2. **Sem QR na tela.** Chave em texto e link, que no celular abre o aplicativo. QR pediria uma biblioteca a mais.

## Versão

- 0.1, 24/12/2026: proposta.
- 1.0, 24/12/2026: aprovada e no código. Entrou o bloqueio da pasta de dados, que estava aberta no servidor.
