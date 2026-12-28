=== BlogAI Pro ===
Contributors: blogaipro
Tags: ai, content, blogging, seo, generator
Requires at least: 6.0
Tested up to: 6.8
Requires PHP: 8.0
Stable tag: 1.0.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Plugin oficial do BlogAI Pro para WordPress. Gere, gerencie e publique artigos com IA direto do painel.

== Description ==
Cliente oficial da API do BlogAI Pro (https://app.monzart.com.br). Toda a inteligência permanece no BlogAI Pro — o plugin apenas consome a API oficial em https://app.monzart.com.br/api/v1.

Recursos: geração de artigos com IA, biblioteca, publicação como rascunho/publicado/agendado, SEO e configurações, usando o API Token da sua conta BlogAI Pro.

== Installation ==
1. No painel do WordPress, acesse Plugins > Adicionar novo > Enviar plugin e selecione o arquivo `blogai-pro.zip`.
2. Clique em Instalar agora e depois em Ativar.
3. Acesse **BlogAI Pro** no menu lateral e cole o API Token gerado em app.monzart.com.br (Conta > API Keys).

Instalação manual: envie a pasta `blogai-pro/` para `/wp-content/plugins/` e ative pelo menu Plugins.

== Changelog ==
= 1.0.1 =
* Pacote instalável `blogai-pro.zip` com a pasta `blogai-pro/`.
* Geração de artigo com timeout maior e chave de idempotência, para uma nova tentativa não gerar nem cobrar duas vezes.
* API oficial em app.monzart.com.br.

= 1.0.0 =
* Versão inicial com arquitetura modular e integração com a API oficial.
