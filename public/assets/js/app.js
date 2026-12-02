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

  // Classificação: campos de orçamento + prévia de acréscimo/substituição
  function moeda(v) { return v.toLocaleString('pt-BR', { style: 'currency', currency: 'BRL' }); }
  function numero(s) {
    s = (s || '').replace(/[R$\s]/g, '');
    if (s.indexOf(',') >= 0) s = s.replace(/\./g, '').replace(',', '.');
    var n = parseFloat(s);
    return isNaN(n) ? null : n;
  }
  document.querySelectorAll('[data-classificar]').forEach(function (f) {
    var campos = f.querySelector('[data-orcamento]');
    var previa = f.querySelector('[data-previa]');
    var vigValor = parseFloat(f.dataset.vigValor || '0');
    var vigManut = f.dataset.vigManut === '1';
    var temVig = f.dataset.temVigente === '1';
    function atualizar() {
      var sel = f.querySelector('input[name=cobranca]:checked');
      var mod = f.querySelector('input[name=modalidade]:checked');
      var orc = sel && sel.value === 'orcamento';
      campos.classList.toggle('oculto', !orc);
      campos.querySelector('[name=orc_valor]').required = orc;
      campos.querySelector('[name=orc_horas]').required = orc;
      var txt = '';
      if (sel && temVig && mod) {
        if (orc) {
          var v = numero(campos.querySelector('[name=orc_valor]').value);
          if (v !== null) {
            if (mod.value === 'acrescimo') {
              txt = 'Após aprovação: ' + moeda(vigValor) + ' + ' + moeda(v) + ' = ' + moeda(vigValor + v) + (vigManut ? ' (a parte da manutenção continua valendo)' : '') + '.';
            } else {
              var d = v - vigValor;
              if (vigValor === 0 && vigManut) {
                txt = 'Após aprovação: passa a valer ' + moeda(v) + ' e deixa de ser coberto pela manutenção.';
              } else txt = 'Após aprovação: passa a valer ' + moeda(v) + ' no lugar de ' + moeda(vigValor) + ' (diferença ' + (d >= 0 ? '+' : '−') + moeda(Math.abs(d)) + ')' + (vigManut ? ' e deixa de ser coberto pela manutenção' : '') + '.';
            }
          }
        } else {
          txt = mod.value === 'substituicao'
            ? 'Imediato: o que está valendo é substituído e o chamado passa a ser coberto só pela manutenção' + (vigValor > 0 ? ' (redução de ' + moeda(vigValor) + ')' : '') + '.'
            : 'Imediato: a parte nova fica coberta pela manutenção, sem custo extra. O que já foi aprovado continua valendo.';
        }
      }
      previa.textContent = txt;
      previa.hidden = !txt;
    }
    f.querySelectorAll('input[name=cobranca], input[name=modalidade]').forEach(function (r) { r.addEventListener('change', atualizar); });
    campos.querySelector('[name=orc_valor]').addEventListener('input', atualizar);
    atualizar();
  });

  // Recusas exigem descrição
  document.querySelectorAll('button[name=decisao][value=recusado], button[name=decisao][value=recusar_encerrar]').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      var t = b.form.querySelector('textarea[name=mensagem]');
      if (t && !t.value.trim()) {
        ev.preventDefault();
        t.focus();
        t.setCustomValidity('Descreva o motivo da recusa.');
        t.reportValidity();
        t.addEventListener('input', function () { t.setCustomValidity(''); }, { once: true });
        return;
      }
      if (b.dataset.confirma && !window.confirm(b.dataset.confirma)) ev.preventDefault();
    });
  });

  // Confirmação genérica (botões com data-confirma, exceto os de decisão, tratados acima)
  document.querySelectorAll('[data-confirma]:not([name=decisao])').forEach(function (b) {
    b.addEventListener('click', function (ev) {
      if (!window.confirm(b.dataset.confirma)) ev.preventDefault();
    });
  });

  // Imprimir
  document.querySelectorAll('[data-imprimir]').forEach(function (b) {
    b.addEventListener('click', function () { window.print(); });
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
