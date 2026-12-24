# 📧 Gerador de Assinatura de E-mail

![PHP](https://img.shields.io/badge/PHP-7.4+-777BB4?logo=php&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3.3-7952B3?logo=bootstrap&logoColor=white)
![JavaScript](https://img.shields.io/badge/Vanilla_JS-ES6+-F7DF1E?logo=javascript&logoColor=black)
![License](https://img.shields.io/badge/Licença-Proprietária-red)

**No ar:** [assinaturas.rugemtugem.dev](https://assinaturas.rugemtugem.dev)

Ferramenta web profissional para criação de assinaturas de e-mail corporativas com **4 templates**, live preview em tempo real, sistema de paletas de cores, upload de imagens, guia de instalação integrado e painel administrativo completo.

---

## ✨ Features

- 🎨 **4 Templates** — Clássico, Horizontal, Minimalista, Corporate Dark
- 🎭 **Sistema de Paletas** — 5 paletas pré-definidas + cores customizáveis
- 👁️ **Live Preview** — Atualização em tempo real com debounce (400ms)
- 📋 **Copiar & Colar** — Cópia direta para clipboard compatível com email clients
- 📖 **Guia de Instalação** — Modal com instruções para Gmail, Outlook, Apple Mail
- 📤 **Upload de Imagens** — Drag & drop para foto e logo com validação
- ✂️ **Recorte antes do envio**: janela para enquadrar foto e logo (arrastar, zoom, girar), feita com Cropper.js 1.6.2; só o recorte sobe, em tamanho de assinatura
- **Ícones próprios em PNG**, servidos pelo próprio site (img/icones/), no traço da biblioteca da marca
- 🌙 **Dark Theme** — Glassmorphism com gradients animados
- 📱 **Responsivo** — Layout adaptável para mobile e desktop
- 🔔 **Toast Notifications** — Feedback visual animado (sucesso/erro/info)
- 🛡️ **Painel Admin** — Dashboard de métricas, galeria de uploads, logs e configurações

---

## 📸 Templates

| Template | Estilo | Foto | Logo | Ícones |
|----------|--------|:----:|:----:|:------:|
| **Modelo 1**, Clássico | Fio vertical na cor da paleta, fundo branco | 120px | Abaixo da foto | E-mail, telefone, endereço, site |
| **Modelo 2**, Horizontal | Faixa de cor sólida no topo, contato em fundo claro | 72px redonda | Rodapé direito | E-mail, telefone, endereço, site |
| **Modelo 3**, Minimalista | Só texto, fio curto na cor da paleta | 48px redonda | Rodapé | Só redes |
| **Modelo 4**, Corporate Dark | Fundo noite (#1a202c), barra lateral na cor da paleta | 72px redonda | Em placa branca | E-mail, telefone, endereço, site |

**Todos incluem:** aviso de confidencialidade, links clicáveis (e-mail, telefone, Google Maps) e as redes preenchidas (LinkedIn, Instagram, X), com o rótulo "Siga-nos" na mesma linha dos ícones.

**Regras de e-mail que os quatro seguem** (estão em `modelos.js`): tabela, estilo inline, Arial, cada modelo com o próprio fundo em cor sólida (o texto não depende do fundo do cliente no modo escuro), nenhum gradiente nem SVG, imagem com largura e altura no HTML. A cor da paleta passa por uma conta de contraste antes de virar texto: se não chega a 4,5:1 sobre o fundo onde cai, ela escurece ou clareia até chegar.

---

## 🏗️ Arquitetura

```
assinatura/
├── index.html              # Frontend — formulário e preview
├── style.css               # Design system (CSS custom properties)
├── modelos.js              # Os quatro modelos da assinatura e a conta de contraste
├── script.js               # Formulário, paletas, prévia e cópia
├── recorte.js              # Janela de recorte da foto e do logo (Cropper.js)
├── upload.php              # Backend de upload com validação
├── htaccess                # Config Apache (cache, GZIP, segurança)
│
├── img/                    # Assets estáticos
│   ├── logo-nova.webp      # Logo Rugemtugem
│   └── modelo[1-3].png     # Previews dos templates
│
├── uploads/                # Fotos e logos uploadados
│   ├── index.html          # Redirect de segurança
│   └── .htaccess           # Bloqueia script e listagem na pasta
│
└── admin/                  # 🛡️ Painel Command Center
    ├── admin.php            # Router (login + sidebar layout)
    ├── helpers.php          # Utilitários (auth, logging, config)
    ├── entrada.php          # Tela de entrada: senha e código
    ├── segundo-fator.php    # Código do aplicativo autenticador
    ├── definir-senha.php    # Define a senha do painel (só no terminal)
    ├── data/                # config, log, stats e senha (fora do git)
    ├── assets/
    │   ├── admin.css        # Design system do admin (800+ linhas)
    │   └── admin.js         # Client-side logic (500+ linhas)
    ├── api/
    │   ├── stats.php        # Métricas e ações (GET/POST)
    │   ├── delete.php       # Deleção em lote segura
    │   └── export.php       # CSV + ZIP backup
    ├── sections/
    │   ├── dashboard.php    # KPIs, chart, saúde do sistema
    │   ├── uploads.php      # Galeria com filtros e preview
    │   ├── logs.php         # Auditoria com filtros
    │   └── settings.php     # Segurança, config, danger zone
    └── data/                # Auto-gerado
        ├── config.json      # Configuração centralizada
        ├── activity.log     # Log JSONL rotativo
        └── .htaccess        # Bloqueia acesso HTTP
```

---

## 🚀 Setup

### Pré-requisitos
- **Apache** com **PHP 7.4+** (XAMPP, WAMP, MAMP, ou similar)
- Extensões PHP: `json`, `session`, `zip` (para backups)

### Instalação

```bash
# Clone o repositório
git clone https://github.com/rugemtugem/gerador-de-assinaturas.git

# Mova para o diretório do servidor web
cp -r gerador-de-assinaturas/ /caminho/do/htdocs/

# Garanta permissão de escrita no diretório de uploads
chmod 755 uploads/

# (Opcional) Ative cache e segurança no Apache
cp htaccess .htaccess
```

### Acesso

| Recurso | URL |
|---------|-----|
| **Gerador** | `http://localhost/assinatura/` |
| **Admin** | `http://localhost/assinatura/admin/admin.php` |
| **Senha** | Não existe senha padrão: defina na instalação (abaixo) |

### Senha do painel

O painel não vem com senha. Enquanto nenhuma for definida, o login fica fechado. Escolha um dos jeitos:

```bash
# 1) Arquivo fora do git, criado no servidor
php admin/definir-senha.php
# grava admin/data/admin-senha.php (já no .gitignore)

# 2) Variável de ambiente (vale por cima do arquivo)
php admin/definir-senha.php --hash
# copie o hash para ADMIN_PASSWORD_HASH no servidor (veja .env.example)
```

### Segundo fator

Em **Admin → Configurações → Segundo fator**. Depois da senha, o painel pede o código de um aplicativo autenticador (Google Authenticator, Authy, 1Password). Nasce desligado. Ao ligar, guarde os 8 códigos de recuperação.

Perdeu o celular e os códigos? No terminal do servidor: `php admin/definir-senha.php --desligar-segundo-fator`.

A chave fica em `admin/data/admin-segundo-fator.php`, fora do git e do backup em ZIP. Testes: `php tests/painel-entrada.test.php`.

### Trocar a senha

Com o arquivo, dá para trocar a senha depois em **Admin → Configurações → Segurança**. Com a variável, troque no servidor.

Em servidor que não lê `.htaccess` (Nginx, por exemplo), aponte `ASSINATURA_DATA_DIR` para uma pasta fora da raiz pública.

---

## 🎨 Design System

### Paletas de Cores

| Paleta | Primária | Secundária |
|--------|----------|------------|
| **Rugemtugem** | `#992A2B` | `#EE6936` |
| **Ocean** | `#0077B6` | `#00B4D8` |
| **Forest** | `#2D6A4F` | `#52B788` |
| **Midnight** | `#7B2CBF` | `#C77DFF` |
| **Sunset** | `#E63946` | `#F4A261` |
| **Custom** | 🎨 Color picker | 🎨 Color picker |

### Ícones da assinatura

PNG de 48 px (mostrado em 16 e 20 px), fundo transparente, em `img/icones/marca/` (traço cinza com um trecho laranja, para a paleta Rugemtugem) e `img/icones/neutro/` (só cinza, para as outras paletas). Desenho da Lucide (ISC) e o X da Tabler (MIT), grade 24 e traço 2, como a biblioteca da marca.

O traço é `#718096` porque passa de 3:1 no branco (4,02) e no fundo escuro (4,06): o ícone continua visível quando o Gmail do celular inverte as cores.

Para gerar de novo: `SHARP_DE=/caminho/de/um/projeto/com/sharp node ferramentas/gerar-icones.mjs`.

---

## 🛡️ Painel Admin — Command Center

O painel administrativo foi construído como um **Command Center** com tema escuro e arquitetura modular.

### Módulos

| Módulo | Descrição |
|--------|-----------|
| **Dashboard** | 4 KPIs (total, fotos, logos, storage), chart SVG 7 dias, saúde do sistema |
| **Uploads** | Galeria com grid, filtros (tipo/busca/sort), preview modal, deleção em lote |
| **Logs** | Auditoria JSONL com filtros por ação/status/IP, export CSV |
| **Settings** | Password bcrypt, limites de upload, modo manutenção, danger zone |
| **Export** | CSV (UTF-8 BOM para Excel BR), ZIP backup completo |

### Segurança

- 🔐 **Bcrypt** para hash de senhas
- ⏱️ **Session timeout** configurável (30min–2h)
- 🛑 **Path traversal protection** via `basename()` + `realpath()`
- 🔒 **API auth guard** — todos os endpoints verificam sessão
- 📁 **Data directory** protegido por `.htaccess`
- 🧹 **XSS prevention** — `htmlspecialchars()` em todas as saídas

---

## 🔧 Stack Técnica

| Tecnologia | Versão | Uso |
|------------|--------|-----|
| **Bootstrap** | 5.3.3 | Grid, componentes, modal |
| **Bootstrap Icons** | 1.11.3 | Ícones da interface |
| **Google Fonts** (Inter) | — | Tipografia do formulário |
| **Flaticon CDN** | — | Ícones nos templates de email |
| **PHP** | 7.4+ | Upload, admin, APIs |
| **Vanilla JS** | ES6+ | Toda a lógica frontend |

---

## 📝 Licença

© 2026 [Rugemtugem](https://rugemtugem.dev) — Todos os direitos reservados.

Desenvolvido por **Fábio Soares** — [LinkedIn](https://www.linkedin.com/in/fabio-soares-dev/) · [GitHub](https://github.com/rugemtugem)

---

## Publicar

1. Suba os arquivos para a raiz do subdomínio (ex.: `assinaturas.rugemtugem.dev`). O endereço das imagens se ajusta sozinho.
2. Defina a senha do painel no servidor, uma vez: `php admin/definir-senha.php`. Sem isso o painel fica fechado de propósito.
3. Confira que o servidor lê `.htaccess` (Apache ou LiteSpeed). Em Nginx, aponte `ASSINATURA_DATA_DIR` para fora da pasta pública.
4. Teste um upload de foto e veja se ela aparece no painel.

