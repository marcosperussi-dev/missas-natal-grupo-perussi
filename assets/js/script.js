/* Missas de Natal e Ano Novo — Grupo Perussi */
(function () {
  'use strict';

  /* Cidades do IBGE conforme o estado escolhido */
  document.querySelectorAll('[data-mnatal-uf]').forEach(function (selectUf) {
    var form = selectUf.closest('form');
    var selectCidade = form ? form.querySelector('[data-mnatal-cidade]') : null;
    if (!selectCidade) return;

    function carregar() {
      var uf = selectUf.value;
      var selecionada = selectCidade.getAttribute('data-valor') || '';
      selectCidade.innerHTML = '<option value="">Carregando cidades do IBGE...</option>';
      selectCidade.disabled = true;
      var url = mnatalGp.ajaxUrl + '?action=mnatal_gp_cidades&nonce=' +
        encodeURIComponent(mnatalGp.nonce) + '&uf=' + encodeURIComponent(uf);
      fetch(url)
        .then(function (r) { return r.json(); })
        .then(function (resposta) {
          if (!resposta.success) throw new Error('IBGE');
          selectCidade.innerHTML = '<option value="">Selecione a cidade</option>';
          resposta.data.cidades.forEach(function (cidade) {
            var opcao = document.createElement('option');
            opcao.value = cidade;
            opcao.textContent = cidade;
            if (cidade === selecionada) opcao.selected = true;
            selectCidade.appendChild(opcao);
          });
          selectCidade.disabled = false;
        })
        .catch(function () {
          selectCidade.innerHTML = '<option value="">Não foi possível carregar as cidades. Recarregue a página.</option>';
          selectCidade.disabled = false;
        });
    }

    selectUf.addEventListener('change', function () {
      selectCidade.setAttribute('data-valor', '');
      carregar();
    });
    carregar();
  });

  /* Busca e filtro por cidade na exibição */
  document.querySelectorAll('.mnatal-gp').forEach(function (raiz) {
    var busca = raiz.querySelector('[data-mnatal-busca]');
    var filtro = raiz.querySelector('[data-mnatal-filtro-cidade]');
    var filtroTipo = raiz.querySelector('[data-mnatal-filtro-tipo]');
    var filtroForania = raiz.querySelector('[data-mnatal-filtro-forania]');
    if (!busca && !filtro && !filtroTipo && !filtroForania) return;
    var cards = raiz.querySelectorAll('.mnatal-gp-card');
    var vazio = raiz.querySelector('[data-mnatal-vazio]');

    function normalizar(texto) {
      return texto.toLowerCase().normalize('NFD').replace(/[\u0300-\u036f]/g, '');
    }
    function aplicar() {
      var termo = busca ? normalizar(busca.value.trim()) : '';
      var cidade = filtro ? filtro.value : '';
      var tipo = filtroTipo ? filtroTipo.value : '';
      var forania = filtroForania ? filtroForania.value : '';
      var visiveis = 0;
      cards.forEach(function (card) {
        var okBusca = !termo || card.getAttribute('data-mnatal-texto').indexOf(termo) !== -1;
        var okCidade = !cidade || card.getAttribute('data-mnatal-cidade') === cidade;
        var okTipo = !tipo || card.getAttribute('data-mnatal-tipo') === tipo;
        var okForania = !forania || card.getAttribute('data-mnatal-forania') === forania;
        var mostrar = okBusca && okCidade && okTipo && okForania;
        card.style.display = mostrar ? '' : 'none';
        if (mostrar) visiveis++;
      });
      if (vazio) vazio.hidden = visiveis !== 0;
    }
    if (busca) busca.addEventListener('input', aplicar);
    if (filtro) filtro.addEventListener('change', aplicar);
    if (filtroTipo) filtroTipo.addEventListener('change', aplicar);
    if (filtroForania) filtroForania.addEventListener('change', aplicar);
  });
})();
