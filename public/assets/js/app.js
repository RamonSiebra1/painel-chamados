// Painel de Chamados — interações simples (sem bibliotecas)
(function () {
  // Menu lateral no celular
  document.querySelectorAll('[data-toggle-sidebar]').forEach(function (b) {
    b.addEventListener('click', function () {
      document.getElementById('sidebar').classList.toggle('aberta');
    });
  });

  // Linhas de tabela clicáveis
  document.querySelectorAll('tr[data-href]').forEach(function (tr) {
    tr.addEventListener('click', function (ev) {
      if (ev.target.closest('a, button, input, select, form')) return;
      window.location = tr.dataset.href;
    });
  });

  // Data limite: definida x indefinida
  document.querySelectorAll('[data-prazo]').forEach(function (box) {
    var data = box.querySelector('[data-prazo-data]');
    function atualizar() {
      var def = box.querySelector('input[name=prazo_tipo]:checked');
      var ativo = def && def.value === 'definida';
      data.disabled = !ativo;
      data.required = ativo;
      data.style.display = ativo ? '' : 'none';
    }
    box.querySelectorAll('input[name=prazo_tipo]').forEach(function (r) { r.addEventListener('change', atualizar); });
    atualizar();
  });

  // Classificação: mostra campos de orçamento só quando "Orçamento novo"
  document.querySelectorAll('[data-classificar]').forEach(function (f) {
    var campos = f.querySelector('[data-orcamento]');
    function atualizar() {
      var sel = f.querySelector('input[name=cobranca]:checked');
      var orc = sel && sel.value === 'orcamento';
      campos.classList.toggle('oculto', !orc);
      campos.querySelector('[name=orc_valor]').required = orc;
      campos.querySelector('[name=orc_horas]').required = orc;
    }
    f.querySelectorAll('input[name=cobranca]').forEach(function (r) { r.addEventListener('change', atualizar); });
    atualizar();
  });

  // Recusas exigem descrição
  document.querySelectorAll('button[name=decisao][value=recusado]').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      var t = b.form.querySelector('textarea[name=mensagem]');
      if (t && !t.value.trim()) {
        ev.preventDefault();
        t.focus();
        t.setCustomValidity('Descreva o motivo da recusa.');
        t.reportValidity();
        t.addEventListener('input', function () { t.setCustomValidity(''); }, { once: true });
      }
    });
  });

  // Toggle switch salva na hora
  document.querySelectorAll('[data-autosubmit]').forEach(function (c) {
    c.addEventListener('change', function () { c.form.submit(); });
  });

  // Nome dos arquivos escolhidos
  document.querySelectorAll('[data-arquivos]').forEach(function (inp) {
    inp.addEventListener('change', function () {
      var alvo = inp.closest('form').querySelector('[data-arquivos-nomes]');
      if (alvo) alvo.textContent = Array.from(inp.files).map(function (f) { return f.name; }).join(', ') || '';
    });
  });

  // Perfil gestor: mostra setores adicionais
  document.querySelectorAll('[data-form-usuario]').forEach(function (f) {
    var sel = f.querySelector('[data-perfil]');
    var box = f.querySelector('[data-geridos]');
    function atualizar() { box.style.display = sel.value === 'gestor' ? '' : 'none'; }
    sel.addEventListener('change', atualizar);
    atualizar();
  });

  // Conversa: rola para a última mensagem
  var conv = document.getElementById('conversa');
  if (conv) conv.scrollTop = conv.scrollHeight;
})();
