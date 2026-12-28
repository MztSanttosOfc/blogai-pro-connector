# BlogAI Pro — Plugin oficial para WordPress

Plugin cliente da API oficial do **BlogAI Pro** (https://app.monzart.com.br).
Toda a inteligência de IA permanece no BlogAI Pro; este plugin apenas consome a API.

## Requisitos
- WordPress 6.0+
- PHP 8.0+

## Instalação (dev)
1. Envie `blogai-pro.zip` em Plugins > Adicionar novo > Enviar plugin (ou copie esta pasta como `wp-content/plugins/blogai-pro/`).
2. Ative o plugin no painel do WordPress.
3. Acesse **BlogAI Pro** no menu lateral e faça login.

## Arquitetura

```
blogai-pro/
├── blogai-pro.php            # Bootstrap
├── uninstall.php             # Limpeza ao desinstalar
├── includes/                 # Autoloader, Plugin (singleton), Helpers, Activator/Deactivator
├── modules/
│   ├── Admin/                # Menu + enqueue de assets
│   ├── API/                  # Client HTTP + REST controller interno
│   ├── Authentication/       # Login, logout, refresh de token
│   ├── Dashboard/            # Estatísticas do plano
│   ├── Generator/            # Geração de artigos
│   ├── Library/              # Sincronização da biblioteca
│   ├── Publisher/            # Cria posts nativos (rascunho / publicar / agendar)
│   ├── SEO/                  # Yoast, Rank Math e fallback próprio
│   ├── Scheduler/            # wp-cron
│   └── Settings/             # Página de opções
├── admin/views/              # Templates PHP das telas do admin
├── assets/{css,js,images}/   # Estáticos do admin
└── languages/                # i18n
```

### Estado atual
- Cliente ligado à API oficial em `https://app.monzart.com.br/api/v1` (constante `BLOGAI_PRO_API_BASE_URL`).
- Autenticação por API Token gerado em app.monzart.com.br (Conta > API Keys); login por e-mail/senha não é usado.
- Geração de artigo com timeout de 180s e `Idempotency-Key`, para retry não gerar nem cobrar duas vezes.
- Pacote instalável: `blogai-pro.zip` contendo a pasta `blogai-pro/` (sem `docs/` nem arquivos de desenvolvimento).

## Segurança
- Nonces (`wp_create_nonce('wp_rest')` + `X-WP-Nonce`) em todas as chamadas do admin JS.
- Sanitização (`sanitize_text_field`, `sanitize_email`, `esc_url_raw`, `wp_kses_post`).
- Escape em todas as views (`esc_html`, `esc_attr`, `esc_url`).
- `current_user_can('manage_options')` em cada rota REST e página admin.
- Token armazenado em option com `autoload = false`; **senha nunca persistida**.
- `uninstall.php` remove todas as opções e eventos cron.

## Compatibilidade futura já prevista
- WooCommerce, Elementor, Google Search Console, Google Analytics, Web Stories, IA para atualização automática de artigos — pontos de extensão via `do_action('blogai_pro_after_publish', ...)` e módulos independentes.

## Atualizações
Estrutura pronta para publicação no diretório do WordPress.org — usa a versão declarada em `blogai-pro.php` e no header do arquivo principal.
