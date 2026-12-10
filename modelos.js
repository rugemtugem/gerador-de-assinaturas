/* ===== MODELOS DA ASSINATURA ===== */
// Regras de e-mail que valem para os quatro: tabela, estilo inline, Arial, cor sólida em todo fundo,
// imagem com largura e altura no HTML e ícone em PNG (SVG o Gmail e o Outlook bloqueiam).
// Cada modelo define o próprio fundo: sem isso, no modo escuro o texto escuro fica sobre fundo escuro.

const FONTE = 'font-family:Arial,Helvetica,sans-serif;';

// tons fixos da marca; a paleta escolhida só troca a cor de destaque
const CLARO = { fundo: '#ffffff', suave: '#f7fafc', linha: '#e2e8f0', texto: '#2d3748', apoio: '#4a5568' };
const ESCURO = { fundo: '#1a202c', linha: '#4a5568', texto: '#f7fafc', contato: '#e2e8f0', apoio: '#cbd5e0', aviso: '#a0aec0' };

const PALETTES = {
  // acentoEscuro é o laranja claro da marca: o #EE6936 passa no escuro, mas a marca pede o #ff8a5b ali
  rugemtugem: { primary: '#992A2B', secondary: '#EE6936', acentoEscuro: '#ff8a5b', name: 'Rugemtugem' },
  ocean: { primary: '#0077B6', secondary: '#00B4D8', name: 'Ocean' },
  forest: { primary: '#2D6A4F', secondary: '#52B788', name: 'Forest' },
  midnight: { primary: '#7B2CBF', secondary: '#C77DFF', name: 'Midnight' },
  sunset: { primary: '#E63946', secondary: '#F4A261', name: 'Sunset' }
};

/** Retorna as cores ativas {primary, secondary} */
function getActiveColors() {
  const saved = localStorage.getItem('signaturePalette');
  if (saved === 'custom') {
    return {
      primary: localStorage.getItem('signatureCustomPrimary') || '#992A2B',
      secondary: localStorage.getItem('signatureCustomSecondary') || '#EE6936',
      neutro: true
    };
  }
  if (PALETTES[saved]) return { ...PALETTES[saved], neutro: saved !== 'rugemtugem' };
  return PALETTES.rugemtugem;
}

/* ----- contraste: a cor da paleta vira tinta legível no fundo onde ela cai ----- */
function rgb(hex) {
  const h = hex.replace('#', '');
  const n = parseInt(h.length === 3 ? h.replace(/./g, '$&$&') : h, 16);
  return [(n >> 16) & 255, (n >> 8) & 255, n & 255];
}
function luminancia(hex) {
  const [r, g, b] = rgb(hex).map(v => {
    v /= 255;
    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
  });
  return 0.2126 * r + 0.7152 * g + 0.0722 * b;
}
function contraste(a, b) {
  const [x, y] = [luminancia(a), luminancia(b)].sort((m, n) => n - m);
  return (x + 0.05) / (y + 0.05);
}
function misturar(a, b, t) {
  const [p, q] = [rgb(a), rgb(b)];
  return '#' + p.map((v, i) => Math.round(v + (q[i] - v) * t).toString(16).padStart(2, '0')).join('');
}
// branco ou tinta escura, o que der mais contraste sobre o fundo
function textoSobre(fundo) {
  return contraste('#ffffff', fundo) >= contraste('#1a202c', fundo) ? '#ffffff' : '#1a202c';
}
// escurece (ou clareia) a cor até chegar em 4,5:1, o mínimo AA para texto pequeno
function tintaSobre(cor, fundo, minimo = 4.5) {
  const alvo = luminancia(fundo) > 0.18 ? '#000000' : '#ffffff';
  for (let t = 0; t <= 1; t += 0.05) {
    const c = misturar(cor, alvo, t);
    if (contraste(c, fundo) >= minimo) return c;
  }
  return alvo;
}
// faixa colorida que segura texto pequeno: se nem branco nem escuro passam de 4,5:1, escurece a faixa
function faixaLegivel(cor) {
  for (let t = 0; t <= 1; t += 0.05) {
    const c = misturar(cor, '#000000', t);
    if (contraste(textoSobre(c), c) >= 4.5) return c;
  }
  return '#000000';
}
// texto de apoio sobre uma faixa colorida: um tom da própria cor, nunca rosa sobre vinho
function apoioSobre(fundo) {
  const texto = textoSobre(fundo);
  for (let t = 0.82; t < 1; t += 0.02) {
    const c = misturar(fundo, texto, t);
    if (contraste(c, fundo) >= 4.5) return c;
  }
  return texto;
}

/* ----- peças comuns ----- */
const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

function icone(nome, cores, tamanho, alt) {
  const pasta = cores.neutro ? 'neutro' : 'marca';
  const src = new URL(`img/icones/${pasta}/${nome}.png`, location.href).href;
  return `<img src="${src}" width="${tamanho}" height="${tamanho}" alt="${alt}" style="display:block;border:0;width:${tamanho}px;height:${tamanho}px;">`;
}

// cabe o logo numa caixa sem deformar; o HTML leva a medida, senão o Outlook mostra no tamanho original
function caixa(logo, maxL, maxA) {
  const k = Math.min(maxL / logo.w, maxA / logo.h, 1);
  return { w: Math.round(logo.w * k), h: Math.round(logo.h * k) };
}
function imgLogo(d, maxL, maxA) {
  const { w, h } = caixa(d.logo, maxL, maxA);
  return `<a href="${d.site}" target="_blank" style="text-decoration:none;"><img src="${d.logo.url}" width="${w}" height="${h}" alt="${d.empresa || 'Logo'}" style="display:block;border:0;width:${w}px;height:${h}px;"></a>`;
}
function imgFoto(d, lado, redonda, borda) {
  const raio = redonda ? '50%' : '8px';
  return `<img src="${d.foto}" width="${lado}" height="${lado}" alt="${d.nome}" style="display:block;border:0;width:${lado}px;height:${lado}px;border-radius:${raio};${borda ? `border:2px solid ${borda};` : ''}">`;
}

function linha(texto, cor, tamanho, extra = '') {
  return texto ? `<p style="margin:0;${FONTE}font-size:${tamanho}px;line-height:${tamanho <= 14 ? 20 : 24}px;color:${cor};${extra}">${texto}</p>` : '';
}

// lista de contato; ícone e texto na mesma linha de 20 px para alinhar sem depender do cliente
function contatos(d, c, { cores, comIcone }) {
  const itens = [];
  if (d.email) itens.push(['email', `<a href="mailto:${d.email}" style="color:${c.texto};text-decoration:none;">${d.email}</a>`, c.texto]);
  if (d.telefone) itens.push(['telefone', `<a href="tel:${d.telefoneDigitos}" style="color:${c.texto};text-decoration:none;">${d.telefone}</a>`, c.texto]);
  if (d.endereco) itens.push(['local', `<a href="https://www.google.com/maps/search/?api=1&amp;query=${d.enderecoBusca}" style="color:${c.apoio};text-decoration:none;">${d.endereco}</a>`, c.apoio]);
  if (d.site) itens.push(['site', `<a href="${d.site}" target="_blank" style="color:${c.destaque};text-decoration:none;font-weight:700;">${d.siteTexto}</a>`, c.destaque]);
  if (!itens.length) return '';
  const linhas = itens.map(([nome, html, cor]) => `
      <tr>
        ${comIcone ? `<td width="16" valign="middle" style="width:16px;padding:2px 8px 2px 0;vertical-align:middle;">${icone(nome, cores, 16, '')}</td>` : ''}
        <td valign="middle" style="padding:2px 0;vertical-align:middle;${FONTE}font-size:13px;line-height:20px;color:${cor};">${html}</td>
      </tr>`).join('');
  return `<table cellpadding="0" cellspacing="0" border="0" role="presentation">${linhas}
    </table>`;
}

// só entram as redes preenchidas; rótulo e ícones na mesma altura de 20 px
function redes(d, corRotulo, cores) {
  if (!d.redes.length) return '';
  const icones = d.redes.map((r) => `
        <td width="20" valign="middle" style="width:20px;padding:0 8px 0 0;vertical-align:middle;"><a href="${r.url}" target="_blank" style="text-decoration:none;">${icone(r.icone, cores, 20, r.rotulo)}</a></td>`).join('');
  return `<table cellpadding="0" cellspacing="0" border="0" role="presentation">
      <tr>
        <td valign="middle" style="padding:0 8px 0 0;vertical-align:middle;${FONTE}font-size:12px;line-height:20px;color:${corRotulo};">Siga-nos</td>${icones}
      </tr>
    </table>`;
}

function aviso(texto, cor) {
  return `<p style="margin:0;${FONTE}font-size:11px;line-height:16px;color:${cor};">${texto}</p>`;
}

const AVISO_LONGO = 'O conteúdo deste e-mail é confidencial e destina-se apenas ao destinatário especificado na mensagem. É proibido compartilhar qualquer parte desta mensagem com terceiros, sem o consentimento do remetente. Se você recebeu esta mensagem por engano, responda a esta mensagem e prossiga com sua exclusão, para podermos garantir que tal erro não ocorra no futuro.';
const AVISO_MEDIO = 'Este e-mail é confidencial e destinado exclusivamente ao destinatário. É proibido compartilhar sem autorização. Se recebido por engano, apague esta mensagem.';
const AVISO_CURTO = 'Confidencial. Uso restrito ao destinatário.';

/* ----- os quatro modelos ----- */
function montarAssinatura(modelo, d, cores) {
  const destaque = tintaSobre(cores.primary, CLARO.fundo); // vinho no branco: 7,72:1
  const claro = { ...CLARO, destaque };
  const tabela = (estilo, corpo, bg) =>
    `<table cellpadding="0" cellspacing="0" border="0" role="presentation"${bg ? ` bgcolor="${bg}"` : ''} style="${bg ? `background-color:${bg};` : ''}border-collapse:separate;max-width:100%;${estilo}">${corpo}</table>`;

  if (modelo === 'modelo2') {
    // Horizontal: faixa de cor sólida no topo. Saiu o gradiente: o Outlook ignora,
    // e o branco não passa de 3,13:1 sobre a ponta laranja.
    const topo = faixaLegivel(cores.primary);
    const noTopo = textoSobre(topo);
    const apoioTopo = apoioSobre(topo);
    const destaqueSuave = tintaSobre(cores.primary, CLARO.suave);
    const cabecalho = `
  <tr>
    <td bgcolor="${topo}" style="background-color:${topo};padding:20px 24px;border-radius:12px 12px 0 0;">
      <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>
        ${d.foto ? `<td width="72" valign="middle" style="width:72px;padding:0 16px 0 0;vertical-align:middle;">${imgFoto(d, 72, true, noTopo)}</td>` : ''}
        <td valign="middle" style="vertical-align:middle;">
          ${linha(d.nome, noTopo, 18, 'font-weight:700;')}
          ${linha(d.cargo, apoioTopo, 14)}
          ${linha(d.departamento, apoioTopo, 13)}
          ${linha(d.empresa, apoioTopo, 13)}
        </td>
      </tr></table>
    </td>
  </tr>`;
    const meio = contatos(d, { ...claro, destaque: destaqueSuave }, { cores, comIcone: true });
    const rodape = (d.redes.length || d.logo) ? `
  <tr>
    <td bgcolor="${CLARO.fundo}" style="background-color:${CLARO.fundo};padding:12px 24px;border:1px solid ${CLARO.linha};border-top:0;border-radius:0 0 12px 12px;">
      <table cellpadding="0" cellspacing="0" border="0" role="presentation" width="100%" style="width:100%;"><tr>
        <td valign="middle" style="vertical-align:middle;">${redes(d, CLARO.apoio, cores)}</td>
        <td align="right" valign="middle" style="vertical-align:middle;">${d.logo ? `<table cellpadding="0" cellspacing="0" border="0" role="presentation" align="right"><tr><td>${imgLogo(d, 120, 40)}</td></tr></table>` : ''}</td>
      </tr></table>
    </td>
  </tr>` : '';
    // a margem branca de 16 px em volta segura o cartão quando a caixa de entrada é escura
    return tabela('', `<tr><td style="padding:16px;">
<table cellpadding="0" cellspacing="0" border="0" role="presentation" width="448" style="width:448px;max-width:100%;border-collapse:separate;">
  ${cabecalho}
  ${meio ? `<tr>
    <td bgcolor="${CLARO.suave}" style="background-color:${CLARO.suave};padding:16px 24px;border-left:1px solid ${CLARO.linha};border-right:1px solid ${CLARO.linha};${rodape ? '' : `border-bottom:1px solid ${CLARO.linha};border-radius:0 0 12px 12px;`}">${meio}</td>
  </tr>` : ''}
  ${rodape}
  <tr><td style="padding:12px 0 0;">${aviso(AVISO_MEDIO, CLARO.apoio)}</td></tr>
</table>
</td></tr>`, CLARO.fundo);
  }

  if (modelo === 'modelo3') {
    // Minimalista: sem ícone, um fio curto de cor separa quem é de como falar
    const fundo = (d.redes.length || d.foto || d.logo) ? `
  <tr>
    <td style="padding:16px 0 0;">
      <table cellpadding="0" cellspacing="0" border="0" role="presentation" width="100%" style="width:100%;"><tr>
        <td valign="middle" style="vertical-align:middle;">${redes(d, CLARO.apoio, cores)}</td>
        ${d.foto ? `<td width="48" valign="middle" style="width:48px;vertical-align:middle;">${imgFoto(d, 48, true)}</td>` : ''}
        ${d.logo ? `<td valign="middle" style="padding:0 0 0 12px;vertical-align:middle;">${imgLogo(d, 96, 32)}</td>` : ''}
      </tr></table>
    </td>
  </tr>` : '';
    return tabela('', `
  <tr><td style="padding:16px;">
    <table cellpadding="0" cellspacing="0" border="0" role="presentation" width="400" style="width:400px;max-width:100%;">
      <tr><td>
        ${linha(d.nome, CLARO.texto, 20, 'font-weight:700;')}
        ${linha(d.cargo, destaque, 14)}
        ${linha(d.departamento, CLARO.apoio, 13)}
        ${linha(d.empresa, CLARO.apoio, 13)}
      </td></tr>
      <tr><td style="padding:12px 0;">
        <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>
          <td width="40" height="2" bgcolor="${cores.primary}" style="width:40px;height:2px;background-color:${cores.primary};font-size:0;line-height:0;">&nbsp;</td>
        </tr></table>
      </td></tr>
      <tr><td>${contatos(d, claro, { cores, comIcone: false })}</td></tr>
      ${fundo}
      <tr><td style="padding:16px 0 0;">${aviso(AVISO_CURTO, CLARO.apoio)}</td></tr>
    </table>
  </td></tr>`, CLARO.fundo);
  }

  if (modelo === 'modelo4') {
    // Corporate Dark: fundo noite definido aqui mesmo, então o texto claro não depende do cliente
    const acento = cores.acentoEscuro || tintaSobre(cores.secondary, ESCURO.fundo);
    const escuro = { texto: ESCURO.contato, apoio: ESCURO.apoio, destaque: acento };
    return tabela('width:520px;max-width:100%;border-radius:8px;', `
  <tr>
    <td width="4" bgcolor="${cores.primary}" style="width:4px;background-color:${cores.primary};border-radius:8px 0 0 8px;font-size:0;line-height:0;">&nbsp;</td>
    <td style="padding:24px;">
      <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>
        ${d.foto ? `<td width="72" valign="middle" style="width:72px;padding:0 16px 0 0;vertical-align:middle;">${imgFoto(d, 72, true, ESCURO.linha)}</td>` : ''}
        <td valign="middle" style="vertical-align:middle;">
          ${linha(d.nome, ESCURO.texto, 18, 'font-weight:700;')}
          ${linha(d.cargo, acento, 14)}
          ${linha(d.departamento, ESCURO.apoio, 13)}
          ${linha(d.empresa, ESCURO.apoio, 13)}
        </td>
      </tr></table>
      <table cellpadding="0" cellspacing="0" border="0" role="presentation" width="100%" style="width:100%;"><tr>
        <td style="padding:16px 0;"><table cellpadding="0" cellspacing="0" border="0" role="presentation" width="100%" style="width:100%;"><tr><td height="1" bgcolor="${ESCURO.linha}" style="height:1px;background-color:${ESCURO.linha};font-size:0;line-height:0;">&nbsp;</td></tr></table></td>
      </tr></table>
      ${contatos(d, escuro, { cores, comIcone: true })}
      ${d.redes.length ? `<table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:12px 0 0;">${redes(d, ESCURO.apoio, cores)}</td></tr></table>` : ''}
      ${d.logo ? `<table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:16px 0 0;">
        <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>
          <td bgcolor="#ffffff" style="background-color:#ffffff;padding:8px;border-radius:8px;">${imgLogo(d, 104, 32)}</td>
        </tr></table>
      </td></tr></table>` : ''}
      <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:16px 0 0;">${aviso(AVISO_CURTO, ESCURO.aviso)}</td></tr></table>
    </td>
  </tr>`, ESCURO.fundo);
  }

  // modelo1, Clássico: foto e logo à esquerda, fio vertical na cor da paleta, dados à direita
  const temImagem = d.foto || d.logo;
  return tabela('', `
  <tr><td style="padding:16px;">
    <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr>
      ${temImagem ? `<td valign="top" style="padding:0 24px 0 0;vertical-align:top;">
        ${d.foto ? imgFoto(d, 120, false) : ''}
        ${d.logo ? `<table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:${d.foto ? 16 : 0}px 0 0;">${imgLogo(d, 120, 48)}</td></tr></table>` : ''}
      </td>
      <td width="2" bgcolor="${cores.primary}" style="width:2px;background-color:${cores.primary};font-size:0;line-height:0;">&nbsp;</td>` : ''}
      <td valign="top" width="${temImagem ? 300 : 276}" style="width:276px;padding:0 0 0 ${temImagem ? 24 : 0}px;vertical-align:top;">
        ${linha(d.nome, destaque, 16, 'font-weight:700;')}
        ${linha(d.cargo, CLARO.texto, 13)}
        ${linha(d.departamento, CLARO.apoio, 13)}
        ${linha(d.empresa, CLARO.apoio, 13)}
        <table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:12px 0 0;">${contatos(d, claro, { cores, comIcone: true })}</td></tr></table>
        ${d.redes.length ? `<table cellpadding="0" cellspacing="0" border="0" role="presentation"><tr><td style="padding:12px 0 0;">${redes(d, CLARO.apoio, cores)}</td></tr></table>` : ''}
      </td>
    </tr></table>
  </td></tr>
  <tr><td style="padding:0 16px 16px;">
    <table cellpadding="0" cellspacing="0" border="0" role="presentation" width="448" style="width:448px;max-width:100%;"><tr><td>${aviso(AVISO_LONGO, CLARO.apoio)}</td></tr></table>
  </td></tr>`, CLARO.fundo);
}

/* ----- leitura do formulário, a mesma para a prévia e para o Gerar ----- */
function sanitizeUsername(user) {
  if (!user) return '';
  return user.replace(/^.*[\/@]/, '').replace(/[^a-zA-Z0-9_.-]/g, '');
}

function lerFormulario() {
  const v = (id) => (document.getElementById(id)?.value || '').trim();
  let site = v('website');
  if (site && !/^https?:\/\//i.test(site)) site = 'https://' + site;
  let siteValido = false;
  try { siteValido = !!site && !!new URL(site).hostname.includes('.'); } catch (_) { /* fica inválido */ }
  const endereco = v('address');
  const redesPreenchidas = [
    ['linkedin', 'https://linkedin.com/in/', 'linkedin', 'LinkedIn'],
    ['instagram', 'https://instagram.com/', 'instagram', 'Instagram'],
    ['twitter', 'https://x.com/', 'x', 'X'],
  ].map(([campo, base, nome, rotulo]) => {
    const user = sanitizeUsername(v(campo));
    return user ? { url: esc(base + user), icone: nome, rotulo } : null;
  }).filter(Boolean);
  return {
    nome: esc(v('name')),
    cargo: esc(v('role')),
    departamento: esc(v('departamento')),
    empresa: esc(v('company')),
    email: esc(v('email')),
    telefone: esc(v('phone')),
    telefoneDigitos: v('phone').replace(/\D/g, ''),
    endereco: esc(endereco).replace(/\n/g, '<br>'),
    enderecoBusca: encodeURIComponent(endereco),
    siteBruto: site,
    siteValido,
    site: siteValido ? esc(site) : '',
    siteTexto: esc(site.replace(/^https?:\/\//i, '').replace(/\/$/, '')),
    redes: redesPreenchidas,
    foto: '',
    logo: null,
  };
}

function medirImagem(src) {
  return new Promise((ok) => {
    const i = new Image();
    i.onload = () => ok({ w: i.naturalWidth, h: i.naturalHeight });
    i.onerror = () => ok(null);
    i.src = src;
  });
}

// foto e logo só entram depois do upload: a prévia não mostra endereço que ainda não existe
function imagensJaEnviadas(d) {
  const foto = window.Recorte && window.Recorte.pegar('photo');
  const logo = window.Recorte && window.Recorte.pegar('logo');
  if (foto && foto.url) d.foto = foto.url;
  if (logo && logo.url && logo.medida) d.logo = { url: logo.url, ...logo.medida };
  return d;
}
