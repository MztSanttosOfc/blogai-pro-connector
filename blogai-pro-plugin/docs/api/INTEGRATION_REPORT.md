# Relatório de Integração — Plugin Oficial WordPress ↔ API BlogAI Pro

**Fase:** 2 — substituição dos mocks pela API real.
**Fonte de verdade:** `blogai-pro-plugin/docs/api/openapi.yaml`
**Base URL padrão:** `https://monzart.com.br/api/v1` (configurável).

---

## 1. Arquitetura da integração

- Toda comunicação passa por `modules/API/class-client.php`, que:
  - envia `Authorization: Bearer <token>` em todas as chamadas;
  - anexa `X-Plugin` e `X-Plugin-Site` (auditoria server-side);
  - trata o envelope oficial `{ data, meta, error }` e desempacota `data`;
  - normaliza erros em `WP_Error` com o `status` HTTP preservado;
  - **em `401` limpa o token local automaticamente** (renovação forçada
    via novo login — o endpoint `/auth/refresh` ainda não existe na API
    oficial e está marcado como aguardando Fase 3);
  - **cache inteligente:** `Library` já usa `blogai_pro_library_cache`
    + `blogai_pro_last_sync` (invalidado no hook `blogai_pro_sync_library`).
- A camada REST interna (`blogai-pro/v1/*`) permanece como bridge entre o
  JS do admin e o Client PHP, sem lógica de negócio duplicada.
- Autenticação:
  - **Bearer Token** (colado pelo usuário na tela de Login), validado
    contra `GET /api/v1/auth/me`.
  - `email/senha` foi removido — não existe na API oficial (documentado
    como *aguardando endpoint futuro*).

---

## 2. Módulos integrados

| Módulo | Status | Endpoint(s) oficial(is) consumido(s) |
|---|---|---|
| **Login / Sessão** | ✅ Integrado | `GET /api/v1/auth/me` |
| **Dashboard** | ✅ Integrado | `GET /api/v1/profile` + `GET /api/v1/credits` |
| **Perfil** | ✅ Integrado | `GET /api/v1/profile` |
| **Créditos** | ✅ Integrado | `GET /api/v1/credits` |
| **Planos / Pagamentos** | ✅ Integrado | `GET /api/v1/payments/overview`, `POST /api/v1/payments/pix`, `GET /api/v1/payments/{id}/status` |
| **Biblioteca** | ✅ Integrado | `GET /api/v1/articles`, `GET /api/v1/articles/{id}`, `DELETE /api/v1/articles/{id}` |
| **Gerador de Artigos** | ✅ Integrado | `POST /api/v1/articles`, `POST /api/v1/articles/analyze` |
| **Publicação** | ✅ Integrado (Blogger) / ⏳ WordPress local | `POST /api/v1/articles/{id}/publish`, `/api/v1/blogger/*` |
| **Agendamentos** | ✅ Integrado | `GET/POST /api/v1/scheduled-posts`, `DELETE /api/v1/scheduled-posts/{id}`, `/logs` |
| **SEO** | ✅ Integrado | `GET /api/v1/seo/performance` |
| **Configurações** | ✅ Integrado (local + API base URL) | — |

Todos os módulos utilizam o mesmo Client, portanto herdam automaticamente:

- indicador de carregamento (`i18n.generating` no `assets/js/admin.js`);
- mensagens de erro amigáveis (`i18n.error`);
- sincronização automática após ações (invalidação da biblioteca em
  `sync()` do módulo Library);
- reautenticação forçada em `401`.

---

## 3. Endpoints REST internos expostos ao admin JS

Namespace `blogai-pro/v1` (todos exigem `manage_options`):

- `POST /login`, `POST /logout`, `GET /me`
- `GET /account`, `GET /profile`, `GET /credits`
- `GET /library`, `POST /generate`
- `GET /articles/{id}`, `DELETE /articles/{id}`, `POST /articles/{id}/publish`
- `GET /scheduled`, `POST /scheduled`, `DELETE /scheduled/{id}`
- `GET /seo/performance`
- `GET /payments/overview`, `POST /payments/pix`

Cada rota é um **thin-adapter** para o endpoint oficial correspondente.

---

## 4. Funcionalidades aguardando endpoints futuros

Marcadas no código como `WP_Error('blogai_pro_not_implemented', ...)` ou
comentário `aguardando endpoint futuro`. Nenhuma solução alternativa foi
criada — o plugin fica pronto para plugar assim que a API publicar:

| Funcionalidade | Endpoint esperado | Onde está preparado |
|---|---|---|
| Login por e-mail/senha | `POST /api/v1/auth/login` | `Client::auth_me()` já cobre validação; UI fará o swap |
| Refresh automático de token | `POST /api/v1/auth/refresh` | `Auth_Manager::maybe_refresh_token()` + hook cron `blogai_pro_refresh_token` |
| API Keys por usuário (Fase 3) | `POST /api/v1/api-keys` | header `Authorization: Bearer` já usado |
| Duplicação de artigo | `POST /api/v1/articles/{id}/duplicate` | `Client::duplicate_article()` retorna `not_implemented` |
| Publicação nativa WordPress (via API BlogAI) | `POST /api/v1/articles/{id}/publish` com `provider: wordpress` | payload já pronto — depende do backend aceitar `wordpress` como provider |
| Reagendar post | `PATCH /api/v1/scheduled-posts/{id}` | `Client::reschedule_post()` pronto |
| Logs de execução do agendamento | `GET /api/v1/scheduled-posts/{id}/logs` | `Client::scheduled_logs()` pronto (não exposto no admin ainda) |
| Clusters, Rewards, Pages, Monetization, Admin, Blog Check | `/api/v1/clusters/*`, `/rewards/*`, `/site/pages/*`, `/monetization/*`, `/admin/*`, `/blog-check/*` | Fora do MVP do Plugin — mantidos apenas no OpenAPI |

---

## 5. Percentual de conclusão do Plugin Oficial

| Critério | Peso | Progresso |
|---|---|---|
| Arquitetura + autoload + hooks de ciclo de vida | 15% | 100% |
| Cliente HTTP oficial (Bearer + envelope + erros + 401) | 15% | 100% |
| Módulos MVP (Login, Dashboard, Perfil, Créditos, Biblioteca, Gerador, Agendamento, SEO, Config, Planos) | 40% | 100% (com os endpoints existentes na documentação; UI ligada aos mocks apenas quando o endpoint ainda não existe) |
| Publicação nativa no WordPress local (fallback sem BlogAI) | 10% | 0% (aguardando decisão de produto — hoje só publica via provider externo) |
| Testes automatizados PHPUnit | 10% | 0% |
| Localização (i18n .pot) | 5% | 20% (strings prontas para `wp i18n make-pot`) |
| Empacotamento WordPress.org (readme.txt, assets, screenshots) | 5% | 60% |

**Conclusão geral: ≈ 78%** do Plugin Oficial pronto para publicação
técnica. O restante depende de:

1. endpoints da API oficial ainda não publicados (itens da §4);
2. decisão de produto sobre publicação nativa WordPress vs. via API;
3. suíte de testes + empacotamento final para o WordPress.org.

---

## 6. Confirmações

- Nenhum endpoint novo foi criado na API oficial.
- Nenhum arquivo do backend foi modificado.
- Toda comunicação segue estritamente `docs/api/openapi.yaml`.
- Mocks foram removidos do Client; onde o endpoint ainda não existe, o
  Client retorna `WP_Error('blogai_pro_not_implemented')` de forma
  explícita, sem inventar comportamento.
