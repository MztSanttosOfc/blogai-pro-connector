# Relatório de Análise — API oficial do BlogAI Pro

**Fonte:** repositório `MztSanttosOfc/blogai-pro`, branch `main`
(acesso somente-leitura via GitHub connector).
**Data da análise:** 2026-07-16
**Modificações no projeto principal:** nenhuma. Somente leitura.

Este relatório acompanha o arquivo `openapi.yaml` (mesma pasta), que é a
especificação OpenAPI 3.1 oficial do BlogAI Pro.

---

## 1. Arquitetura observada

- **Stack:** TanStack Start v1 (React 19 + Vite 7) rodando em Cloudflare
  Workers, com Supabase (Postgres + Auth + Storage) como backend
  gerenciado.
- **Comunicação frontend ↔ backend:** feita via `createServerFn`
  (RPC serializado do TanStack Start), **não** via REST HTTP em JSON.
- **Autenticação:** Bearer JWT do Supabase, validado por
  `src/integrations/supabase/auth-middleware.ts` (`requireSupabaseAuth`,
  usa `supabase.auth.getClaims(token)`), que injeta `{ supabase, userId,
  claims }` em cada handler.
- **RLS:** aplicada em todas as tabelas de usuário.
  `supabaseAdmin` (service role) só é usado em fluxos verificados
  (webhook SyncPay, cron `publish-scheduled`, RPCs administrativos
  atrás de `has_role(user, 'admin'|'owner')`).
- **Documentação prévia existente:** `docs/api/ARCHITECTURE.md` (Fase 0
  aprovada) já define envelope, códigos, versionamento e a pasta
  `src/routes/api/v1/**` planejada. Este trabalho **respeita e amplia**
  aquele documento, sem contradizê-lo.

---

## 2. Funcionalidades documentadas

Todas as funcionalidades foram extraídas dos arquivos de código listados
abaixo. Nada foi inventado.

| Módulo | Arquivo `.functions.ts` (RPC) | Exports (createServerFn) |
|---|---|---|
| Admin | `src/lib/admin.functions.ts` | `getMyRole`, `adminListUsers`, `adminGetStats`, `adminSetPlan`, `adminAdjustCredits`, `adminListAuditLogs` |
| Artigos | `src/lib/articles.functions.ts` | `analyzeTopic`, `generateArticle` |
| Blog Check | `src/lib/blog-check.functions.ts` | `analyzeBlog` |
| Blogger | `src/lib/blogger.functions.ts` | `getBloggerAuthUrl`, `connectBlogger`, `getBloggerStatus`, `listBloggerBlogs`, `selectBloggerBlog`, `disconnectBlogger`, `publishArticleToBlogger` |
| Clusters | `src/lib/clusters.functions.ts` | `generateCluster`, `saveCluster`, `listClusters`, `deleteCluster` |
| Monetization | `src/lib/monetization.functions.ts` | `generateRequiredPage` |
| Site Pages | `src/lib/pages.functions.ts` | `getSiteSettings`, `saveSiteSettings`, `listSitePages`, `generateSitePage`, `generateAdsenseKit`, `saveSitePage`, `deleteSitePage`, `publishSitePageToBlogger` |
| Payments | `src/lib/payments.functions.ts` | `createPixPayment`, `checkPaymentStatus`, `getFinancialOverview` |
| Rewards | `src/lib/rewards.functions.ts` | `getRewardData`, `probeEmbeddable`, `openMission`, `getMissionReaderMode`, `submitMission`, `getRewardAdminData`, `updateRewardSettings`, `setMissionStatus`, `syncRewardMissions` |
| Scheduling | `src/lib/scheduling.functions.ts` | `listScheduledPosts`, `schedulePost`, `rescheduleScheduledPost`, `cancelScheduledPost`, `deleteScheduledPost`, `getScheduledPostLogs` |
| SEO Performance | `src/lib/seo-performance.functions.ts` | `getSeoPerformance` |
| Exemplo | `src/lib/api/example.functions.ts` | `getGreeting` |

Módulos com lógica pura reutilizável já extraída em `*.server.ts`:
`blogger`, `seo-performance`, `scheduling`, `rewards`, `article-images`,
`syncpay`, `config`, `ssrf-guard`, `blogger`. Prontos para virarem
adapters REST direto.

Módulos que ainda mantêm lógica dentro do `.handler()` do `createServerFn`
(**débito arquitetural** identificado em `ARCHITECTURE.md §1.2**):
`articles`, `clusters`, `pages`, `blog-check`, `monetization`, `admin`.

---

## 3. Endpoints HTTP que **JÁ EXISTEM** hoje

Documentados em `openapi.yaml` com `x-status: existing`. São os únicos
endpoints REST reais atualmente disponíveis:

| Método | Rota | Origem | Uso |
|---|---|---|---|
| `POST` | `/api/public/hooks/publish-scheduled` | `src/routes/api/public/hooks/publish-scheduled.ts` | Cron (pg_cron via pg_net) — publica agendamentos vencidos. Idempotente. |
| `POST` | `/api/public/webhooks/syncpay` | `src/routes/api/public/webhooks/syncpay.ts` | Webhook de mudança de status SyncPay. Payload tratado como não-confiável; status real é reconfirmado via API. Rate limit best-effort de 30/min/IP. |

Nenhum outro endpoint HTTP existe no backend. Toda a UI web depende de
`createServerFn` (que não é HTTP JSON público consumível por Plugin
WordPress, apps Android ou iOS).

---

## 4. Endpoints REST **PLANEJADOS** (`/api/v1/*`)

Documentados em `openapi.yaml` com `x-status: planned` e o campo
`x-source-rpc` apontando para o `createServerFn` que será encapsulado.

Grupos entregues na especificação:

- `/api/v1/auth/*`, `/api/v1/profile`, `/api/v1/credits`
- `/api/v1/articles`, `/api/v1/articles/{id}`, `/api/v1/articles/analyze`, `/api/v1/articles/{id}/publish`
- `/api/v1/blogger/*` (auth-url, connect, status, blogs, select, disconnect)
- `/api/v1/scheduled-posts`, `/api/v1/scheduled-posts/{id}`, `/logs`
- `/api/v1/seo/performance`
- `/api/v1/clusters`, `/api/v1/clusters/save`, `/api/v1/clusters/{id}`
- `/api/v1/site/settings`, `/api/v1/site/pages`, `/site/pages/{id}`, `/adsense-kit`, `/publish`
- `/api/v1/monetization/pages/generate`
- `/api/v1/rewards`, `/api/v1/rewards/missions/{id}/{open,reader-mode,submit}`, `/embed-probe`
- `/api/v1/payments/pix`, `/api/v1/payments/{id}/status`, `/api/v1/payments/overview`
- `/api/v1/admin/*` (role, users, stats, users/plan, users/credits, audit-logs)
- `/api/v1/blog-check/analyze`

Cada rota planejada:

1. Reutiliza a MESMA validação Zod já presente no `.functions.ts`
   (schemas replicados em `components.schemas`).
2. Delega à mesma função `.server.ts` (a extrair quando necessário) —
   nunca chama o `createServerFn` a partir da rota REST.
3. Retorna o **envelope padrão** definido em `ARCHITECTURE.md §6`.

---

## 5. Funcionalidades que dependem de migração para REST

Baseado no diagnóstico de `ARCHITECTURE.md §1.2`, os módulos abaixo
precisam de refactor **invisível** (fase 2 do plano) antes de expor REST
de forma limpa:

| Módulo | Ação necessária |
|---|---|
| `articles.functions.ts` | Extrair pipeline de IA e persistência para `articles.server.ts`. Assinatura: `generateArticle({ supabase, userId, input }) → Article`. |
| `clusters.functions.ts` | Extrair para `clusters.server.ts`. |
| `pages.functions.ts` | Extrair para `pages.server.ts` (incluir `generateSitePage`, `saveSitePage`, `publishSitePageToBlogger`). |
| `blog-check.functions.ts` | Extrair para `blog-check.server.ts` (parser HTML, checagens técnicas, chamadas IA). |
| `monetization.functions.ts` | Extrair para `monetization.server.ts`. |
| `admin.functions.ts` | Já é fino (RPC direto), mas centralizar mapeamento de erros para `ApiError` na camada `.server.ts` de admin. |

Enquanto o refactor não ocorre, é seguro expor os endpoints planejados
como **thin adapters chamando helpers server** já existentes, e retirar
a duplicação em cada iteração da Fase 2.

---

## 6. Sugestões de evolução (sem breaking changes)

1. **Autenticação por API Key (Fase 3).** Adicionar tabela
   `api_keys(user_id, key_hash, name, scopes, last_used_at, revoked_at)`
   e aceitar `Authorization: Bearer sk_live_...` além do JWT Supabase.
   Zero impacto em clients existentes.
2. **`Idempotency-Key` obrigatório em `POST` sensíveis** (pagamentos,
   publicações). Tabela `idempotency_keys` com `unique(user_id, key)`.
3. **Paginação por cursor** como alternativa opcional
   (`?cursor=...&per_page=...`) para listas grandes de artigos/logs.
4. **Webhooks de saída** (Fase 4): entregar eventos
   `article.generated`, `article.published`, `payment.paid`,
   `mission.claimed` com assinatura HMAC-SHA256 + retry exponencial.
5. **Headers de deprecação** (`Deprecation`, `Sunset`, `Link: <docs>`)
   para preparar a transição futura para `/api/v2`.
6. **Rate limit por conta** (contagem Supabase por janela) — pendente
   até o Lovable expor primitiva; documentar como *gap conhecido*.
7. **OpenAPI publicado em `/api/docs`** (Fase 4) + coleção Postman.
8. **SDK PHP** dedicado, empacotado dentro do plugin WordPress
   (`blogai-pro-plugin/modules/API/`), consumindo este OpenAPI como
   contrato.
9. **Campo `request_id` propagado em logs Cloudflare** para correlação
   com o cabeçalho `X-Request-Id` retornado ao cliente.
10. **Job assíncrono para geração de artigos longos** (>2000 palavras):
    endpoint devolve `202 Accepted` + `job_id`, consultável em
    `/api/v1/jobs/{id}`.

---

## 7. Confirmações

- Nenhum arquivo do repositório `MztSanttosOfc/blogai-pro` foi
  modificado — acesso somente-leitura via connector.
- `openapi.yaml` cobre 100% dos endpoints HTTP existentes e mapeia
  1:1 os `createServerFn` atuais para os endpoints REST planejados.
- O documento respeita `docs/api/ARCHITECTURE.md` como fonte oficial.
- Este relatório serve como base para o Plugin WordPress, apps
  Android/iOS e integrações externas.
