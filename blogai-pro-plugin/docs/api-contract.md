# BlogAI Pro — contrato de API esperado pelo plugin WordPress v1.1.1

Base: `https://app.monzart.com.br/api/v1` · Auth: `Authorization: Bearer <API key>`
Envelope: `{ "data": ..., "error": null, "meta": { ... } }`
O plugin é tolerante: endpoint ausente (404/405) aciona fallback local
descrito abaixo, sem quebrar tela. Quando o app implementar o endpoint,
o plugin passa a usá-lo automaticamente.

## GET /dashboard?site_url=
Plano, créditos, contagens e tráfego (Search Console) do site.
```json
{ "data": {
  "plan": "premium", "credits": 1234, "credits_used": 56,
  "articles": { "total": 40, "draft": 28, "published": 12, "wordpress": 9 },
  "pages": { "total": 4, "published": 4 }, "scheduling": { "pending": 2 },
  "renews_at": "2027-01-26T00:00:00Z",
  "traffic": { "clicks": 10, "impressions": 200, "ctr": 0.05, "position": 8.4 }
} }
```
`traffic: null` quando o Search Console não está conectado (plugin mostra
estado honesto, sem estimar). **Fallback atual:** compõe de
`GET /profile` + `GET /credits` + contagem de `GET /articles`, tráfego null.

## Artigos
- `GET /articles?page&per_page&search&status` → `data: [ {id,title,keyword,status,updated_at,...} ]`, `meta.pagination.total`
- `GET /articles/{id}` → artigo completo: `id,title,content,excerpt,meta_title,meta_description,slug,keyword,category,tags[],featured_image_url,status`
- `POST /articles` gerar. Campos: `topic|keyword,tone,language,length|wordCount,category,secondaryKeywords[],slug,metaHint,includeImages`. Header `Idempotency-Key`. Resposta `data.article` ou artigo direto.
- `PATCH /articles/{id}` editar (mesmos campos do artigo). **Fallback atual:** edição salva localmente no WP (option `blogai_pro_article_overrides`) e aplicada ao publicar.
- `POST /articles/{id}/duplicate` → novo artigo (cópia, sem custo de geração). **Fallback atual:** cópia como rascunho nativo do WP, avisado na tela.
- `DELETE /articles/{id}`
- `POST /articles/{id}/wordpress` callback de publicação no WP:
```json
{ "wordpress_post_id": 123, "wordpress_post_url": "https://site/post/",
  "status": "publish|draft|future", "site_url": "https://site",
  "published_at": "2027-01-01T12:00:00Z|null" }
```
  Aliases `wp_post_id`/`wp_url`/`wp_status`/`scheduled_at` também são aceitos pelo app; o plugin envia os dois conjuntos. Header `Idempotency-Key: wp-pub-{article_id}-{post_id}-{status}-{hash}`.
  Esperado: marcar artigo como publicado/agendado e guardar o vínculo.
  **Fallback atual:** pendência guardada no post meta
  `_blogai_pro_callback_pending` com nova tentativa automática (cron).

## Páginas
- `GET /pages` → lista de páginas do app (mesmo formato de artigo).
- `POST /pages` gerar página com IA (campos do POST /articles + `type:"page"`).
  **Fallback atual:** gera via `POST /articles` e cria página nativa no WP.
- `POST /pages/{type|id}/wordpress` callback com `wordpress_page_id`/`wordpress_page_url`/`status` (aliases `wp_*` aceitos).

## Agendamento
- `GET /scheduling` → `data: [ {id,article_id,title,status,scheduled_at} ]`
- `POST /scheduling { article_id, scheduled_at }` — ISO 8601 ou `Y-m-d H:i:s` (UTC); formato inválido é 422, nunca agenda/publica na hora.
- `DELETE /scheduling/{id}`
O agendamento que publica de verdade é o post `future` nativo do WP;
o registro no app é espelho para a Biblioteca do app refletir o estado.

## Desempenho
`GET /seo/performance?site_url=https://site`
```json
{ "data": {
  "connected": true,
  "metrics": { "clicks": 10, "impressions": 200, "ctr": 0.05, "position": 8.4 },
  "period": "últimos 28 dias",
  "top_pages": [ { "page": "https://site/post/", "clicks": 5, "impressions": 90, "position": 6.2 } ]
} }
```
Sem Search Console conectado: `{ "connected": false, "metrics": null }`.
**Fallback atual:** `GET /seo/status` (propriedades conectadas) e tela
honesta sem métricas.

## Erros
`{ "error": { "message": "..." } }` com HTTP adequado. 401 = chave
inválida/revogada (plugin limpa o token e pede reconexão).
