/* ===== RECORTE DA FOTO E DO LOGO ===== */
// A pessoa enquadra a imagem aqui e só o recorte vai para o upload.php.
// Foto de celular de 5 MB vira um JPEG de poucos KB, e o servidor continua validando tudo.
(function () {
  const FOTO_LADO = 300; // o dobro dos 150 px do modelo 1: fica nítida em tela retina
  const LOGO_MAX = 600;
  const ZOOM_MAX = 5; // vezes o tamanho que cabe na tela
  const PASSO = 10;

  const textos = {
    photo: { titulo: 'Enquadrar a foto', nome: 'foto.jpg' },
    logo: { titulo: 'Enquadrar o logo', nome: 'logo.png' },
  };

  // o recorte aplicado de cada campo; url é preenchida quando o upload dá certo
  const recortes = { photo: null, logo: null };

  let modal, cropper = null, tipo = null, arquivo = null, urlOrigem = null;
  let estado = 'fechada';
  const $ = (id) => document.getElementById(id);

  function areaDo(t) {
    return document.querySelector(t === 'logo' ? '.logo-upload' : '.photo-upload');
  }

  // modelo 1 usa foto quadrada; os outros três mostram redonda
  function fotoRedonda() {
    const t = $('template');
    return !!t && t.value !== 'modelo1';
  }

  function abrir(file, t) {
    if (!file) return;
    if (file.type && !file.type.startsWith('image/')) {
      showToast('Esse arquivo não é imagem. Use JPG, PNG ou WEBP.', 'error', 5000);
      return;
    }
    if (!modal) {
      guardarSemRecorte(file, t);
      return;
    }
    const url = URL.createObjectURL(file);
    // testa antes de abrir: HEIC no Chrome, por exemplo, não abre e a janela ficaria vazia
    const teste = new Image();
    teste.onload = () => {
      const mostrar = () => {
        tipo = t;
        arquivo = file;
        urlOrigem = url;
        prepararJanela();
        $('recorteImagem').src = url;
        modal.show();
      };
      // se a janela ainda está fechando, o Bootstrap ignora o show: espera ela sumir
      if (estado === 'fechando') $('recorteModal').addEventListener('hidden.bs.modal', mostrar, { once: true });
      else if (estado === 'fechada') mostrar();
      else URL.revokeObjectURL(url);
    };
    teste.onerror = () => {
      URL.revokeObjectURL(url);
      showToast('Não consegui abrir essa imagem. Use JPG, PNG ou WEBP.', 'error', 5000);
    };
    teste.src = url;
  }

  function prepararJanela() {
    const ehFoto = tipo === 'photo';
    const redonda = ehFoto && fotoRedonda();
    $('recorteTitulo').textContent = textos[tipo].titulo;
    $('recorteFormato').textContent = ehFoto
      ? (redonda ? 'No modelo escolhido a foto aparece redonda.' : 'No modelo escolhido a foto aparece quadrada.')
      : 'Escolha o formato ou deixe livre e ajuste pelos cantos.';
    $('recorteProporcao').hidden = ehFoto;
    $('recortePalco').classList.toggle('recorte-redondo', redonda);
    $('recortePalco').classList.toggle('recorte-logo', !ehFoto);
    const livre = document.querySelector('input[name="recorteProporcao"][value="livre"]');
    if (livre) livre.checked = true;
    $('recorteAplicar').disabled = false;
  }

  function proporcaoEscolhida() {
    if (tipo === 'photo') return 1;
    const v = (document.querySelector('input[name="recorteProporcao"]:checked') || {}).value;
    if (v === '1') return 1;
    if (v === '3') return 3;
    return NaN; // livre
  }

  // quanto de zoom faz a imagem caber inteira no palco
  function zoomQueCabe() {
    const c = cropper.getContainerData();
    const k = cropper.getCanvasData();
    return Math.min(c.width / k.naturalWidth, c.height / k.naturalHeight);
  }

  function marcarZoom(ratio) {
    const v = Math.min(ZOOM_MAX, Math.max(1, ratio / zoomQueCabe()));
    const r = $('recorteZoom');
    r.value = v.toFixed(2);
    r.setAttribute('aria-valuetext', Math.round(v * 100) + '%');
  }

  function zoomAtual() {
    const k = cropper.getCanvasData();
    return k.width / k.naturalWidth;
  }

  function criarCropper() {
    cropper = new Cropper($('recorteImagem'), {
      viewMode: 1,
      dragMode: 'move',
      // arrastar em qualquer ponto mexe a imagem, como no celular a gente espera; a moldura muda pelos cantos
      cropBoxMovable: false,
      aspectRatio: proporcaoEscolhida(),
      autoCropArea: tipo === 'photo' ? 0.85 : 1,
      // o navegador já gira a foto pelo EXIF; ligar isso aqui girava duas vezes
      checkOrientation: false,
      toggleDragModeOnDblclick: false,
      restore: false,
      background: tipo === 'logo', // o xadrez mostra onde o logo é transparente
      wheelZoomRatio: 0.1,
      ready() {
        marcarZoom(zoomAtual());
      },
      zoom(e) {
        const cabe = zoomQueCabe();
        // não deixa diminuir além de caber nem passar do máximo: o slider é a régua
        if (e.detail.ratio < cabe * 0.999 && e.detail.ratio < e.detail.oldRatio) {
          e.preventDefault();
          if (e.detail.oldRatio > cabe * 1.001) cropper.zoomTo(cabe);
          return;
        }
        if (e.detail.ratio > cabe * ZOOM_MAX * 1.001 && e.detail.ratio > e.detail.oldRatio) {
          e.preventDefault();
          return;
        }
        marcarZoom(e.detail.ratio);
      },
    });
  }

  function aplicar() {
    if (!cropper) return;
    const ehFoto = tipo === 'photo';
    const canvas = ehFoto
      ? cropper.getCroppedCanvas({
          width: FOTO_LADO,
          height: FOTO_LADO,
          fillColor: '#fff', // JPEG não tem transparência; canto vazio vira branco, não preto
          imageSmoothingEnabled: true,
          imageSmoothingQuality: 'high',
        })
      : cropper.getCroppedCanvas({
          maxWidth: LOGO_MAX,
          maxHeight: LOGO_MAX,
          imageSmoothingEnabled: true,
          imageSmoothingQuality: 'high',
        });
    if (!canvas || !canvas.width) {
      showToast('Não deu para recortar. Tente de novo.', 'error', 5000);
      return;
    }
    $('recorteAplicar').disabled = true;
    const t = tipo;
    const origem = arquivo;
    // foto em JPEG fica leve; logo em PNG guarda o fundo transparente
    canvas.toBlob((blob) => {
      if (!blob) {
        $('recorteAplicar').disabled = false;
        showToast('Não deu para recortar. Tente de novo.', 'error', 5000);
        return;
      }
      if (recortes[t] && recortes[t].previa) URL.revokeObjectURL(recortes[t].previa);
      recortes[t] = { blob, nome: textos[t].nome, origem, url: '', previa: URL.createObjectURL(blob) };
      mostrarPrevia(t);
      modal.hide();
      showToast(ehFoto ? 'Foto recortada.' : 'Logo recortado.', 'success', 2000);
    }, ehFoto ? 'image/jpeg' : 'image/png', 0.9);
  }

  // sem o Cropper (CDN fora do ar) vai o arquivo original, como era antes, e o servidor decide
  function guardarSemRecorte(file, t) {
    if (recortes[t] && recortes[t].previa) URL.revokeObjectURL(recortes[t].previa);
    recortes[t] = { blob: file, nome: file.name, origem: null, url: '', previa: URL.createObjectURL(file) };
    mostrarPrevia(t);
  }

  // miniatura na área de upload, montada sem innerHTML: o nome do arquivo vem de fora
  function mostrarPrevia(t) {
    const area = areaDo(t);
    const r = recortes[t];
    if (!area || !r) return;
    const velha = area.querySelector('.upload-preview-container');
    if (velha) velha.remove();

    const caixa = document.createElement('div');
    caixa.className = 'upload-preview-container';
    const img = document.createElement('img');
    img.src = r.previa;
    img.alt = t === 'logo' ? 'Logo recortado' : 'Foto recortada';
    img.className = 'upload-preview-img' + (t === 'logo' ? ' upload-preview-logo' : '');
    const faixa = document.createElement('div');
    faixa.className = 'upload-preview-overlay';
    const nome = document.createElement('span');
    nome.className = 'upload-preview-name';
    nome.textContent = r.origem ? r.origem.name : r.nome;
    const botoes = document.createElement('span');
    botoes.className = 'upload-preview-botoes';
    if (r.origem) {
      botoes.append(botao('bi-crop', t === 'logo' ? 'Ajustar o recorte do logo' : 'Ajustar o recorte da foto', 'upload-preview-ajustar', () => abrir(r.origem, t)));
    }
    botoes.append(
      botao('bi-x-circle-fill', t === 'logo' ? 'Remover o logo' : 'Remover a foto', 'upload-preview-remove', () => remover(t))
    );
    faixa.append(nome, botoes);
    caixa.append(img, faixa);

    area.querySelectorAll(':scope > *').forEach((el) => (el.style.display = 'none'));
    area.appendChild(caixa);
    area.classList.add('has-preview');
  }

  function botao(icone, rotulo, classe, acao) {
    const b = document.createElement('button');
    b.type = 'button';
    b.className = classe;
    b.setAttribute('aria-label', rotulo);
    b.title = rotulo;
    const i = document.createElement('i');
    i.className = 'bi ' + icone;
    i.setAttribute('aria-hidden', 'true');
    b.appendChild(i);
    b.addEventListener('click', (e) => {
      e.stopPropagation(); // senão o clique também abre o seletor de arquivo
      acao();
    });
    return b;
  }

  function remover(t) {
    const area = areaDo(t);
    if (recortes[t] && recortes[t].previa) URL.revokeObjectURL(recortes[t].previa);
    recortes[t] = null;
    if (area) {
      const p = area.querySelector('.upload-preview-container');
      if (p) p.remove();
      area.querySelectorAll(':scope > *').forEach((el) => (el.style.display = ''));
      area.classList.remove('has-preview');
      area.focus();
    }
    const input = $(t === 'logo' ? 'logo' : 'photo');
    if (input) input.value = '';
  }

  // teclado no palco: setas movem a imagem, + e - dão zoom
  function teclado(e) {
    if (!cropper) return;
    const passo = e.shiftKey ? PASSO * 5 : PASSO;
    const mapa = {
      ArrowLeft: () => cropper.move(-passo, 0),
      ArrowRight: () => cropper.move(passo, 0),
      ArrowUp: () => cropper.move(0, -passo),
      ArrowDown: () => cropper.move(0, passo),
      '+': () => cropper.zoom(0.1),
      '=': () => cropper.zoom(0.1),
      '-': () => cropper.zoom(-0.1),
      _: () => cropper.zoom(-0.1),
    };
    const acao = mapa[e.key];
    if (!acao) return;
    // no slider as setas já são dele; aqui só o + e o - valem em qualquer lugar da janela
    const noPalco = e.target === $('recortePalco');
    if (!noPalco && e.key.startsWith('Arrow')) return;
    e.preventDefault();
    acao();
  }

  function iniciarJanela() {
    const el = $('recorteModal');
    if (!el || typeof Cropper === 'undefined' || typeof bootstrap === 'undefined') return;
    modal = bootstrap.Modal.getOrCreateInstance(el, { backdrop: 'static', keyboard: true });

    el.addEventListener('show.bs.modal', () => (estado = 'abrindo'));
    el.addEventListener('hide.bs.modal', () => (estado = 'fechando'));
    el.addEventListener('shown.bs.modal', () => {
      estado = 'aberta';
      criarCropper();
      $('recortePalco').focus();
    });
    el.addEventListener('hidden.bs.modal', () => {
      estado = 'fechada';
      if (cropper) cropper.destroy();
      cropper = null;
      if (urlOrigem) URL.revokeObjectURL(urlOrigem);
      urlOrigem = null;
      $('recorteImagem').removeAttribute('src');
      // limpa o input para dar para escolher o mesmo arquivo de novo
      const input = $(tipo === 'logo' ? 'logo' : 'photo');
      if (input) input.value = '';
      // o foco volta para onde a pessoa estava
      const area = areaDo(tipo);
      if (area) area.focus();
    });

    el.addEventListener('keydown', (e) => {
      if (e.target.matches('input[type="range"]') && (e.key === '+' || e.key === '-')) return;
      teclado(e);
    });

    $('recorteZoom').addEventListener('input', (e) => {
      if (cropper) cropper.zoomTo(zoomQueCabe() * parseFloat(e.target.value));
    });
    $('recorteMenos').addEventListener('click', () => cropper && cropper.zoom(-0.1));
    $('recorteMais').addEventListener('click', () => cropper && cropper.zoom(0.1));
    $('recorteGirar').addEventListener('click', () => {
      if (!cropper) return;
      cropper.rotate(90);
      if (zoomAtual() < zoomQueCabe()) cropper.zoomTo(zoomQueCabe());
      marcarZoom(zoomAtual());
    });
    $('recorteRecomecar').addEventListener('click', () => {
      if (!cropper) return;
      cropper.reset();
      marcarZoom(zoomAtual());
    });
    document.querySelectorAll('input[name="recorteProporcao"]').forEach((r) =>
      r.addEventListener('change', () => cropper && cropper.setAspectRatio(proporcaoEscolhida()))
    );
    $('recorteAplicar').addEventListener('click', aplicar);
  }

  function iniciarAreas() {
    // as áreas de upload eram só clique de mouse; agora abrem por teclado também
    ['photo', 'logo'].forEach((t) => {
      const area = areaDo(t);
      const input = $(t === 'logo' ? 'logo' : 'photo');
      if (!area || !input) return;
      area.setAttribute('role', 'button');
      area.setAttribute('tabindex', '0');
      area.setAttribute('aria-label', t === 'logo' ? 'Escolher o logo da empresa' : 'Escolher a foto do colaborador');
      area.addEventListener('keydown', (e) => {
        if (e.target !== area) return;
        if (e.key === 'Enter' || e.key === ' ') {
          e.preventDefault();
          input.click();
        }
      });
      input.addEventListener('change', () => {
        if (input.files && input.files[0]) abrir(input.files[0], t);
      });
      area.addEventListener('dragover', (e) => {
        e.preventDefault();
        area.classList.add('dragover');
      });
      area.addEventListener('dragleave', () => area.classList.remove('dragover'));
      area.addEventListener('drop', (e) => {
        e.preventDefault();
        area.classList.remove('dragover');
        const f = e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files[0];
        if (f) abrir(f, t);
      });
    });
  }

  window.Recorte = {
    pegar: (t) => recortes[t],
  };

  document.addEventListener('DOMContentLoaded', () => {
    iniciarJanela();
    iniciarAreas();
  });
})();
