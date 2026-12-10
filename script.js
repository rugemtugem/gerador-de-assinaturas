/* ===== TOAST NOTIFICATION SYSTEM ===== */
/**
 * Exibe uma notificação toast animada
 * @param {string} message - Mensagem a exibir
 * @param {'success'|'error'|'info'} type - Tipo de notificação
 * @param {number} duration - Duração em ms (padrão 3000)
 */
function showToast(message, type = 'success', duration = 3000) {
  const container = document.getElementById('toastContainer');
  const toast = document.createElement('div');
  toast.className = `toast-notification toast-${type}`;

  const icons = {
    success: 'bi-check-circle-fill',
    error: 'bi-exclamation-triangle-fill',
    info: 'bi-info-circle-fill'
  };

  toast.innerHTML = `<i class="bi ${icons[type] || icons.info}"></i> ${message}`;
  container.appendChild(toast);

  // Trigger animation
  requestAnimationFrame(() => {
    toast.classList.add('show');
  });

  setTimeout(() => {
    toast.classList.remove('show');
    setTimeout(() => toast.remove(), 400);
  }, duration);
}

/** Seleciona uma paleta e atualiza o preview */
function selectPalette(name) {
  // Atualiza UI
  document.querySelectorAll('.palette-card').forEach(c => c.classList.remove('active'));
  const card = document.querySelector(`[data-palette="${name}"]`);
  if (card) card.classList.add('active');

  // Mostra/esconde custom pickers
  const customPickers = document.getElementById('customColorPickers');
  customPickers.style.display = name === 'custom' ? 'block' : 'none';

  // Salva no localStorage
  localStorage.setItem('signaturePalette', name);

  // Atualiza preview com debounce
  if (typeof updatePreview === 'function') updatePreview();
}

// Inicializa paleta salva no load
document.addEventListener('DOMContentLoaded', () => {
  const saved = localStorage.getItem('signaturePalette') || 'rugemtugem';
  selectPalette(saved);

  // Custom color picker listeners
  const customPrimary = document.getElementById('customPrimary');
  const customSecondary = document.getElementById('customSecondary');
  if (customPrimary) {
    customPrimary.value = localStorage.getItem('signatureCustomPrimary') || '#992A2B';
    customPrimary.addEventListener('input', (e) => {
      localStorage.setItem('signatureCustomPrimary', e.target.value);
      if (typeof updatePreview === 'function') updatePreview();
    });
  }
  if (customSecondary) {
    customSecondary.value = localStorage.getItem('signatureCustomSecondary') || '#EE6936';
    customSecondary.addEventListener('input', (e) => {
      localStorage.setItem('signatureCustomSecondary', e.target.value);
      if (typeof updatePreview === 'function') updatePreview();
    });
  }
});

/* ===== ESCOLHA DAS IMAGENS ===== */
// clique, teclado, arrastar e recorte ficam em recorte.js: a imagem só vale depois de enquadrada

/* ===== FUNÇÃO DE UPLOAD DE IMAGEM ===== */
/**
 * Faz upload de uma imagem para o servidor
 * @param {string} inputId - ID do input file
 * @returns {Promise<string>} URL da imagem uploadada ou string vazia
 */
async function uploadImage(type) {
  const recorte = window.Recorte && window.Recorte.pegar(type);
  if (!recorte) return '';
  // o mesmo recorte não sobe de novo a cada clique em Gerar
  if (recorte.url) return recorte.url;

  const fd = new FormData();
  fd.append('image', recorte.blob, recorte.nome);
  fd.append('type', type || 'photo');

  try {
    const res = await fetch('upload.php', { method: 'POST', body: fd });
    const data = await res.json();
    // sem isso a recusa do servidor (tamanho, formato, limite) passava calada
    if (data.error) showToast(data.error, 'error', 5000);
    if (data.url) recorte.url = data.url;
    return data.url || '';
  } catch (error) {
    console.error('Erro no upload:', error);
    return '';
  }
}

/* ===== MANIPULADOR DO FORMULÁRIO ===== */
document.getElementById('sigForm').addEventListener('submit', async e => {
  e.preventDefault();

  const loadingSpinner = document.getElementById('loadingSpinner');
  const submitBtn = e.target.querySelector('button[type="submit"]');

  loadingSpinner.style.display = 'inline-block';
  submitBtn.disabled = true;

  try {
    // Upload paralelo das duas imagens
    const [photoURL, logoURL] = await Promise.all([
      uploadImage('photo'),
      uploadImage('logo'),
    ]);

    const d = lerFormulario();
    if (!d.siteValido) {
      showToast('Por favor, insira uma URL válida para o website!', 'error');
      document.getElementById('website').focus();
      return;
    }
    document.getElementById('website').value = d.siteBruto;
    d.foto = photoURL;
    if (logoURL) {
      // a medida sai do recorte local; o HTML precisa dela para o Outlook não esticar o logo
      const r = window.Recorte && window.Recorte.pegar('logo');
      const medida = r && (r.medida || (r.medida = await medirImagem(r.previa)));
      if (medida) d.logo = { url: logoURL, ...medida };
    }
    const html = montarAssinatura(document.getElementById('template').value, d, getActiveColors());

    // Atualiza o preview com animação
    const previewElement = document.getElementById('sigPreview');
    previewElement.innerHTML = html;
    previewElement.classList.add('fade-in');

    // Popula o textarea com o código HTML
    document.getElementById('sigHTML').value = html;

    // Toast de sucesso
    showToast('Assinatura gerada com sucesso!', 'success');

  } catch (error) {
    console.error('Erro ao gerar assinatura:', error);
    showToast('Erro ao gerar assinatura. Tente novamente.', 'error');
  } finally {
    loadingSpinner.style.display = 'none';
    submitBtn.disabled = false;
  }
});

/* ===== FUNÇÃO PARA COPIAR HTML ===== */
function copyHTML() {
  const textarea = document.getElementById('sigHTML');
  const copyBtn = document.getElementById('copyBtn');

  if (textarea.value.trim() === '') {
    showToast('Gere uma assinatura antes de copiar!', 'error');
    return;
  }

  textarea.select();
  document.execCommand('copy');

  // Feedback visual
  copyBtn.innerHTML = '<i class="bi bi-check me-1"></i>Copiado!';
  copyBtn.classList.remove('btn-secondary');
  copyBtn.classList.add('btn-success');
  showToast('Código HTML copiado!', 'success');

  setTimeout(() => {
    copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i>Copiar';
    copyBtn.classList.remove('btn-success');
    copyBtn.classList.add('btn-secondary');
  }, 3000);
}

/* ===== LIVE PREVIEW EM TEMPO REAL ===== */
// as redes também mudam a prévia: só aparece o ícone da rede preenchida
const formInputs = ['name', 'role', 'departamento', 'company', 'email', 'address', 'website', 'phone', 'linkedin', 'instagram', 'twitter'];

formInputs.forEach(inputId => {
  const el = document.getElementById(inputId);
  if (el) {
    el.addEventListener('input', debounce(updatePreview, 400));
  }
});

// Também monitora mudança de template para live preview
document.getElementById('template').addEventListener('change', updatePreview);

/**
 * Função debounce para otimizar chamadas
 */
function debounce(func, wait) {
  let timeout;
  return function executedFunction(...args) {
    const later = () => {
      clearTimeout(timeout);
      func(...args);
    };
    clearTimeout(timeout);
    timeout = setTimeout(later, wait);
  };
}

/** Prévia em tempo real; foto e logo aparecem depois do primeiro Gerar */
function updatePreview() {
  const d = lerFormulario();
  if (!d.nome) return; // precisa de pelo menos o nome
  const html = montarAssinatura(document.getElementById('template').value, imagensJaEnviadas(d), getActiveColors());
  document.getElementById('sigPreview').innerHTML = html;
}

/**
 * Detecta o cliente de email mais provável pelo user-agent
 * @returns {string} ID da tab a ativar: 'gmail', 'outlook', 'apple', 'outros'
 */
function detectEmailClient() {
  const ua = navigator.userAgent.toLowerCase();
  if (ua.includes('mac') || ua.includes('iphone') || ua.includes('ipad')) return 'apple';
  if (ua.includes('outlook') || ua.includes('microsoft') || ua.includes('msie') || ua.includes('edge')) return 'outlook';
  if (ua.includes('chrome') || ua.includes('firefox')) return 'gmail';
  return 'outros';
}

/**
 * Abre o modal de guia de instalação com a tab correta ativa
 */
function showInstallGuideModal() {
  const detectedClient = detectEmailClient();

  // Ativa a tab do cliente detectado
  const tabBtn = document.getElementById(`${detectedClient}-tab`);
  if (tabBtn) {
    const tabInstance = new bootstrap.Tab(tabBtn);
    tabInstance.show();
  }

  // Abre o modal
  const modal = new bootstrap.Modal(document.getElementById('installGuideModal'));
  modal.show();
}

/**
 * Copia o HTML visível do preview para a área de transferência
 * @param {boolean} skipModal - Se true, não abre o modal (usado pelo botão "Copiar Novamente")
 */
function copyVisibleHTMLFromPreview(skipModal) {
  const sigPreview = document.getElementById('sigPreview');

  const isInitialState = sigPreview.querySelector('.text-center.text-muted.py-4') !== null;
  if (isInitialState) {
    showToast('Gere uma assinatura antes de copiar!', 'error');
    return;
  }

  const htmlContent = sigPreview.innerHTML;

  if (navigator.clipboard && window.ClipboardItem) {
    navigator.clipboard.write([
      new ClipboardItem({
        'text/html': new Blob([htmlContent], { type: 'text/html' }),
        'text/plain': new Blob([sigPreview.innerText], { type: 'text/plain' }),
      })
    ]).then(() => {
      showCopyFeedback('copySignatureBtn');
      if (!skipModal) showInstallGuideModal();
    }).catch(err => {
      fallbackCopyHTML(htmlContent);
      showCopyFeedback('copySignatureBtn');
      if (!skipModal) showInstallGuideModal();
    });
  } else {
    fallbackCopyHTML(htmlContent);
    showCopyFeedback('copySignatureBtn');
    if (!skipModal) showInstallGuideModal();
  }
}

function fallbackCopyHTML(html) {
  const container = document.createElement('div');
  container.innerHTML = html;
  container.style.position = 'fixed';
  container.style.pointerEvents = 'none';
  container.style.opacity = '0';
  container.style.zIndex = '-1';

  document.body.appendChild(container);

  const range = document.createRange();
  range.selectNode(container);

  const selection = window.getSelection();
  selection.removeAllRanges();
  selection.addRange(range);

  try {
    document.execCommand('copy');
  } catch (err) {
    console.error('Fallback copy failed:', err);
  }

  document.body.removeChild(container);
}

function showCopyFeedback(buttonId) {
  const copyBtn = document.getElementById(buttonId);

  showToast('Assinatura copiada com sucesso!', 'success');

  copyBtn.innerHTML = '<i class="bi bi-check me-1"></i>Copiado!';
  copyBtn.classList.remove('btn-secondary');
  copyBtn.classList.add('btn-success');

  setTimeout(() => {
    copyBtn.innerHTML = '<i class="bi bi-clipboard me-1"></i>Copiar';
    copyBtn.classList.remove('btn-success');
    copyBtn.classList.add('btn-secondary');
  }, 3000);
}

/** Seleciona um template via card visual */
function selectTemplate(templateId) {
  // Atualiza cards visuais
  document.querySelectorAll('.template-card').forEach(card => {
    card.classList.remove('active');
  });
  const activeCard = document.querySelector(`.template-card[data-template="${templateId}"]`);
  if (activeCard) {
    activeCard.classList.add('active');
    // Animação de seleção
    activeCard.style.transform = 'scale(0.95)';
    setTimeout(() => { activeCard.style.transform = ''; }, 150);
  }
  // Sincroniza o select hidden
  const select = document.getElementById('template');
  if (select) {
    select.value = templateId;
    select.dispatchEvent(new Event('change'));
  }
  // Atualiza o preview da assinatura
  updatePreview();
}

//Data = Ano atual
const yearElement = document.getElementById('current-year');
if (yearElement) {
  yearElement.textContent = new Date().getFullYear();
}

/* ===== P3: SMART FORM UX ===== */

/** Máscara de Telefone — auto-formata (99) 99999-9999 */
function applyPhoneMask(input) {
    input.addEventListener('input', function () {
        let v = this.value.replace(/\D/g, '');
        if (v.length > 11) v = v.slice(0, 11);
        if (v.length > 6) {
            this.value = `(${v.slice(0, 2)}) ${v.slice(2, 7)}-${v.slice(7)}`;
        } else if (v.length > 2) {
            this.value = `(${v.slice(0, 2)}) ${v.slice(2)}`;
        } else if (v.length > 0) {
            this.value = `(${v}`;
        }
    });
}

/** Validação visual nos campos */
function setupFieldValidation() {
    const fields = document.querySelectorAll('#sigForm .form-control, #sigForm .form-select');
    fields.forEach(field => {
        field.addEventListener('blur', function () {
            if (this.value.trim()) {
                this.classList.add('is-filled');
                this.classList.remove('is-empty');
            } else {
                this.classList.remove('is-filled');
            }
        });
        field.addEventListener('input', function () {
            if (this.value.trim()) {
                this.classList.add('is-filled');
            } else {
                this.classList.remove('is-filled');
            }
            updateFieldCounter();
        });
    });
}

/** Contador de campos preenchidos */
function updateFieldCounter() {
    const fields = ['name', 'role', 'departamento', 'company', 'email', 'website', 'phone', 'address', 'linkedin', 'instagram', 'twitter'];
    let filled = 0;
    fields.forEach(id => {
        const el = document.getElementById(id);
        if (el && el.value.trim()) filled++;
    });
    const counter = document.getElementById('fieldCounter');
    if (counter) {
        counter.textContent = `${filled}/${fields.length}`;
        counter.classList.toggle('counter-active', filled > 0);
    }
}

/** Auto-save para localStorage */
const STORAGE_KEY = 'assinatura_form_data';

function saveFormData() {
    const fields = ['name', 'role', 'departamento', 'company', 'email', 'website', 'phone', 'address', 'linkedin', 'instagram', 'twitter'];
    const data = {};
    fields.forEach(id => {
        const el = document.getElementById(id);
        if (el) data[id] = el.value;
    });
    data._template = document.getElementById('template')?.value || 'modelo1';
    try {
        localStorage.setItem(STORAGE_KEY, JSON.stringify(data));
    } catch (e) { /* quota exceeded, ignore */ }
}

function restoreFormData() {
    try {
        const raw = localStorage.getItem(STORAGE_KEY);
        if (!raw) return;
        const data = JSON.parse(raw);
        const fields = ['name', 'role', 'departamento', 'company', 'email', 'website', 'phone', 'address', 'linkedin', 'instagram', 'twitter'];
        let hasData = false;
        fields.forEach(id => {
            const el = document.getElementById(id);
            if (el && data[id]) {
                el.value = data[id];
                el.classList.add('is-filled');
                hasData = true;
            }
        });
        if (data._template) {
            selectTemplate(data._template);
        }
        if (hasData) {
            updateFieldCounter();
            updatePreview();
            showToast('Dados anteriores restaurados', 'info', 2500);
        }
    } catch (e) { /* corrupted data, ignore */ }
}

/* ===== INICIALIZAÇÃO GERAL ===== */
document.addEventListener('DOMContentLoaded', function () {
    // P3: Máscara de telefone
    const phoneInput = document.getElementById('phone');
    if (phoneInput) applyPhoneMask(phoneInput);

    // P3: Validação visual
    setupFieldValidation();

    // P3: Auto-save (salvar a cada alteração, com debounce)
    let saveTimeout;
    document.querySelectorAll('#sigForm .form-control, #sigForm .form-select').forEach(field => {
        field.addEventListener('input', function () {
            clearTimeout(saveTimeout);
            saveTimeout = setTimeout(saveFormData, 1000);
        });
    });

    // P3: Restaurar dados salvos
    restoreFormData();

    // P3: Contador inicial
    updateFieldCounter();

    // P5: Scroll suave para preview em mobile ao gerar
    const form = document.getElementById('sigForm');
    if (form) {
        form.addEventListener('submit', function () {
            if (window.innerWidth <= 992) {
                setTimeout(() => {
                    const preview = document.querySelector('.signature-preview');
                    if (preview) {
                        preview.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }, 500);
            }
        });
    }
});

/* ===== FUNDO DA PRÉVIA: CLARO OU ESCURO ===== */
function alternarFundoPreview() {
  const preview = document.getElementById('sigPreview');
  const btn = document.getElementById('fundoPreviewBtn');
  const escuro = preview.classList.toggle('fundo-escuro');
  btn.setAttribute('aria-pressed', String(escuro));
  btn.textContent = escuro ? 'Ver em fundo claro' : 'Ver em fundo escuro';
}
