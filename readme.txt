=== Missas de Natal e Ano Novo (Grupo Perussi) ===
Contributors: Grupo Perussi
Tags: missas, natal, ano novo, paróquias, arquidiocese
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.4.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Formulário para as paróquias cadastrarem os horários das Missas de Natal e Ano Novo, e página de exibição em ordem alfabética de paróquia e cidade.

== Description ==

As paróquias preenchem o formulário com:

* Nome e tipo de cadastro (Santuário, Paróquia, Capela ou Novas Comunidades)
* Cidade/Estado (automático via IBGE: escolhe o estado e a lista de cidades carrega sozinha)
* Horário da Missa de 24/12
* Horário da Missa de 25/12
* Horário da Missa de 31/12
* Horário da Missa de 01/01

As datas mostram o ano automaticamente: 24, 25 e 31 de dezembro do ano atual e 01 de janeiro do ano seguinte, tanto no formulário quanto na exibição.

A página de exibição lista os cadastros em **ordem alfabética de paróquia e cidade**, com busca por paróquia/cidade e filtro por cidade. Se a mesma paróquia enviar de novo, o cadastro é atualizado em vez de duplicar.

Desenvolvido por **Grupo Perussi — https://grupoperussi.cloud**

== Installation ==

1. No painel do WordPress, vá em Plugins > Adicionar novo > Enviar plugin.
2. Envie o arquivo ZIP e ative o plugin.
3. Crie a página do formulário para as paróquias e cole `[missas_natal_formulario]`.
4. Crie a página de exibição dos horários e cole `[missas_natal]`.
5. Opcional: em Configurações > Missas de Natal, escolha se os cadastros precisam de aprovação e o estado padrão do formulário.

== Frequently Asked Questions ==

= A paróquia precisa de login para cadastrar? =
Não. O formulário é público, com proteção anti-spam. Se preferir, ative a aprovação em Configurações > Missas de Natal e os cadastros só aparecem depois que a Arquidiocese aprovar, no menu Missas de Natal do painel.

= E se a paróquia tiver mais de uma Missa no mesmo dia? =
É só separar os horários por vírgula no mesmo campo, por exemplo: 18h, 20h.

= Onde edito ou excluo um cadastro? =
No painel, no menu **Missas de Natal**.

== Changelog ==

= 1.4.4 =
* Aviso por e-mail a cada cadastro, igual ao do WhatsApp e com a prévia completa: em Missas de Natal > Configurações, cadastre um ou mais e-mails (separados por vírgula ou um por linha) para mais de uma pessoa monitorar. Botão de e-mail de teste incluído.

= 1.4.3 =
* Depois de enviar, o formulário pergunta "Deseja fazer um novo cadastro?" com Sim (reabre o formulário limpo, sem cache) e Não (finaliza com mensagem de agradecimento).

= 1.4.2 =
* Na mensagem do WhatsApp, o link do painel foi trocado pelo link da página de exibição (detectado automaticamente pelo shortcode [missas_natal] ou cadastrado nas configurações).

= 1.4.1 =
* A página do formulário de cadastro sai com noindex/nofollow automaticamente, para os robôs dos buscadores não indexarem a página de cadastro das paróquias. A página de exibição continua indexável.

= 1.4.0 =
* Campo Forania no cadastro, logo abaixo do nome, com opções cadastradas em Missas de Natal > Configurações (uma por linha).
* Exibição com filtro de Forania e ordenação inicial por Forania, Cidade, Santuário, Paróquia, Capela e Comunidade, em ordem alfabética dentro de cada grupo.

= 1.3.2 =
* Mensagem de aviso no WhatsApp com prévia completa do cadastro: tipo, nome, cidade/estado, os quatro horários com as datas, telefone de contato, observações, dados de quem cadastrou e situação (publicado ou aguardando aprovação).

= 1.3.1 =
* Telefone do aviso normalizado antes do envio: aceita com ou sem +55, sem duplicar o código do país quando o navegador preenche o número.

= 1.3.0 =
* Aviso por WhatsApp pela API do CRM Grupo Perussi (POST em atendimento.grupoperussi.cloud/backend/api/messages/send, com token Bearer): informe número que recebe o aviso e token em Missas de Natal > Configurações.
* Página de configurações agora também dentro do menu do plugin (Missas de Natal > Configurações).

= 1.2.0 =
* Aviso por WhatsApp a cada cadastro (novo ou atualizado), pela API gratuita do CallMeBot: em Configurações > Missas de Natal, ative, informe o número que recebe o aviso e a chave de API, e use o botão de mensagem de teste. Webhook opcional para outros serviços de WhatsApp.

= 1.1.0 =
* Verificação anti-robô com conta matemática no envio do formulário.
* Novos campos: tipo de cadastro (Santuário, Paróquia, Capela ou Novas Comunidades) com selo e filtro na exibição; telefone de contato para os fiéis tirarem dúvidas, exibido no cartão; nome, e-mail e telefone de quem cadastrou, só para controle no painel (não aparecem na página).

= 1.0.0 =
* Primeira versão: formulário de cadastro das paróquias com cidade/estado via IBGE, datas com ano automático (01/01 do ano seguinte), exibição em ordem alfabética de paróquia e cidade com busca e filtro, atualização sem duplicar, aprovação opcional e página de configurações.
