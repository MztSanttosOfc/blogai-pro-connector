=== BlogAI Pro ===
Contributors: blogaipro
Tags: ai, blog, seo, content generator, wordpress
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.1.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plugin oficial do BlogAI Pro para WordPress. Gere, gerencie e publique artigos e páginas com IA direto do painel.

== Description ==
Cliente oficial da API do BlogAI Pro (https://app.monzart.com.br). Toda a inteligência permanece no BlogAI Pro — o plugin apenas consome a API oficial em https://app.monzart.com.br/api/v1.

Recursos: dashboard com plano/créditos/tráfego, gerador com categoria/tags/imagem/SEO, biblioteca com editar/duplicar/excluir/publicar/agendar, páginas nativas, agendamentos reais, desempenho do Search Console e configurações aplicadas ao publicar, usando a API Key da sua conta BlogAI Pro.

== Installation ==
1. No painel do WordPress, acesse Plugins > Adicionar novo > Enviar plugin e selecione o arquivo `blogai-pro.zip`.
2. Clique em Instalar agora e depois em Ativar.
3. Acesse **BlogAI Pro** no menu lateral e cole a API Key gerada em app.monzart.com.br (Conectar WordPress).

Instalação manual: envie a pasta `blogai-pro/` para `/wp-content/plugins/` e ative pelo menu Plugins.

== Changelog ==
= 1.1.1 =
* Callback de publicação alinhado ao app (wordpress_post_id/wordpress_post_url/status, com aliases wp_* aceitos dos dois lados); vínculo aparece na Biblioteca.
* Dashboard lê as contagens aninhadas da API (articles.total/published/wordpress).
* Agendamento: formatos ISO e "Y-m-d H:i:s" (UTC) normalizados; formato inválido ou status ambíguo é rejeitado (422), nunca publica na hora.
* Geração: resposta vazia/502 não duplica — antes de repetir, confere a biblioteca e reaproveita o artigo já criado, com a mesma Idempotency-Key.

= 1.1.0 =
* Botões do Gerador e da Biblioteca ligados: editar, duplicar, excluir, salvar rascunho, publicar e agendar.
* Publicação idempotente: o mesmo artigo atualiza o mesmo post, sem duplicar; callback ao app ao publicar.
* Nova tela Páginas: gerar com IA e criar página nativa do WordPress.
* Nova tela Desempenho: dados do Search Console via API, estado honesto sem conexão.
* Agendamentos reais (posts futuros do WP + app) com cancelamento.
* Gerador com categoria, tags, imagem destacada e campos de SEO; configurações (status/categoria/imagem/SEO) aplicadas ao publicar.
* Dashboard com tráfego quando conectado e sem erro fatal quando a API falha.
* Segurança: prévia e biblioteca sem innerHTML com dados da API (anti-XSS).
* Contrato de API documentado em docs/api-contract.md, com fallbacks locais enquanto endpoints não existem no app.

= 1.0.1 =
* Pacote instalável `blogai-pro.zip` com a pasta `blogai-pro/`.
* Geração de artigo com timeout maior e chave de idempotência.
* API oficial em app.monzart.com.br.

= 1.0.0 =
* Versão inicial com arquitetura modular e integração com a API oficial.
