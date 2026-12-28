/* BlogAI Pro v1.1.0 — admin scripts.
   Segurança: nenhum dado da API entra via innerHTML. Texto vai por
   textContent; HTML de artigo passa por sanitização DOM (remove
   script/iframe/object, atributos on* e URLs javascript:). */
(function () {
	'use strict';
	const cfg = window.BlogAIPro || {};
	const restUrl = cfg.restUrl || '';
	const nonce = cfg.nonce || '';
	const i18n = cfg.i18n || {};

	async function api(path, options = {}) {
		const res = await fetch(restUrl + path, {
			method: options.method || 'GET',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': nonce },
			body: options.body ? JSON.stringify(options.body) : undefined,
		});
		let data = null;
		try { data = await res.json(); } catch (e) { /* corpo vazio */ }
		if (!res.ok) {
			throw new Error((data && data.message) || ('HTTP ' + res.status));
		}
		return data || {};
	}

	function el(tag, text, className) {
		const node = document.createElement(tag);
		if (text != null) node.textContent = String(text);
		if (className) node.className = className;
		return node;
	}

	function setMessage(node, text, ok) {
		if (!node) return;
		node.className = 'blogai-pro-form__message ' + (ok ? 'blogai-pro-form__message--ok' : 'blogai-pro-form__message--err');
		node.textContent = text || '';
	}

	function safeUrl(url) {
		try {
			const u = new URL(String(url || ''), window.location.origin);
			return ['http:', 'https:'].includes(u.protocol) ? u.href : '';
		} catch (e) { return ''; }
	}

	/* Sanitiza HTML de artigo e devolve um DocumentFragment seguro. */
	function sanitizeHtml(html) {
		const doc = new DOMParser().parseFromString(String(html || ''), 'text/html');
		doc.querySelectorAll('script,iframe,object,embed,form,link,meta,style,base').forEach((n) => n.remove());
		doc.body.querySelectorAll('*').forEach((node) => {
			[...node.attributes].forEach((attr) => {
				const name = attr.name.toLowerCase();
				if (name.startsWith('on') || name === 'srcdoc' || name === 'formaction') {
					node.removeAttribute(attr.name);
				} else if ((name === 'href' || name === 'src') && !safeUrl(attr.value)) {
					node.removeAttribute(attr.name);
				}
			});
		});
		const frag = document.createDocumentFragment();
		[...doc.body.childNodes].forEach((n) => frag.appendChild(document.importNode(n, true)));
		return frag;
	}

	/* Renderiza conteúdo (HTML ou markdown simples) sem XSS. */
	function renderContent(container, title, content) {
		container.replaceChildren();
		if (title) container.appendChild(el('h3', title));
		const text = String(content || '');
		if (/<(p|h2|h3|ul|ol|blockquote|div)[\s>]/i.test(text)) {
			container.appendChild(sanitizeHtml(text));
			return;
		}
		text.split(/\n{2,}/).forEach((block) => {
			const line = block.trim();
			if (!line) return;
			const h = line.match(/^(#{1,3})\s+(.*)$/);
			if (h) {
				container.appendChild(el(h[1].length >= 3 ? 'h3' : 'h2', h[2].replace(/\*\*/g, '')));
			} else {
				container.appendChild(el('p', line.replace(/\*\*/g, '')));
			}
		});
	}

	function fmtDate(value) {
		if (!value) return '—';
		const d = new Date(value);
		return Number.isNaN(d.getTime()) ? String(value) : d.toLocaleString();
	}

	function actionButton(label, action, id, primary) {
		const b = el('button', label, 'button' + (primary ? ' button-primary' : ''));
		b.type = 'button';
		b.dataset.action = action;
		if (id != null) b.dataset.id = String(id);
		return b;
	}

	function editLink(url, label) {
		const href = safeUrl(url);
		if (!href) return null;
		const a = el('a', label || 'Abrir no WP', 'button');
		a.href = href;
		return a;
	}

	// ------------------------------------------------------------- Login
	const loginForm = document.getElementById('blogai-pro-login-form');
	if (loginForm) {
		const msg = loginForm.querySelector('.blogai-pro-form__message');
		loginForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(loginForm);
			try {
				const r = await api('/login', { method: 'POST', body: { email: fd.get('email'), password: fd.get('password') } });
				if (r.ok) window.location.reload();
				else setMessage(msg, r.message || i18n.error, false);
			} catch (err) { setMessage(msg, err.message || i18n.error, false); }
		});
	}

	const logoutBtn = document.getElementById('blogai-pro-logout');
	if (logoutBtn) {
		logoutBtn.addEventListener('click', async () => {
			try { await api('/logout', { method: 'POST' }); } catch (e) { /* sai mesmo assim */ }
			window.location.reload();
		});
	}

	// --------------------------------------------------- Publicar (comum)
	async function publishArticle(id, status, extra, messageNode, buttons) {
		(buttons || []).forEach((b) => { b.disabled = true; });
		try {
			const body = Object.assign({ status }, extra || {});
			const r = await api('/articles/' + encodeURIComponent(id) + '/wordpress', { method: 'POST', body });
			const label = r.status === 'future' ? 'Agendado' : (r.status === 'publish' ? 'Publicado' : 'Rascunho salvo');
			setMessage(messageNode, label + (r.reused ? ' (post existente atualizado, sem duplicar)' : '') + (r.callback_ok === false ? '. Aviso ao app pendente, nova tentativa automática.' : '.'), true);
			if (r.edit_url && messageNode) {
				messageNode.appendChild(document.createTextNode(' '));
				const a = editLink(r.edit_url, 'Editar no WordPress');
				if (a) messageNode.appendChild(a);
			}
			return r;
		} catch (err) {
			setMessage(messageNode, err.message || i18n.error, false);
			return null;
		} finally {
			(buttons || []).forEach((b) => { b.disabled = false; });
		}
	}

	function scheduleValue(input) {
		if (!input || !input.value) return '';
		const d = new Date(input.value);
		return Number.isNaN(d.getTime()) ? '' : d.toISOString();
	}

	// ----------------------------------------------------------- Gerador
	const genForm = document.getElementById('blogai-pro-generator-form');
	if (genForm) {
		const preview = document.getElementById('blogai-pro-preview');
		const actions = document.getElementById('blogai-pro-preview-actions');
		const message = document.getElementById('blogai-pro-preview-message');
		const formMessage = genForm.querySelector('.blogai-pro-form__message');
		let current = null;

		genForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const submit = genForm.querySelector('[type="submit"]');
			submit.disabled = true;
			preview.replaceChildren(el('p', i18n.generating || 'Gerando artigo...', 'blogai-pro-muted'));
			actions.hidden = true;
			setMessage(message, '', true);
			const fd = new FormData(genForm);
			const body = Object.fromEntries(fd.entries());
			body.include_images = fd.get('include_images') ? 1 : 0;
			try {
				current = await api('/generate', { method: 'POST', body });
				renderContent(preview, current.title, current.content);
				if (current.featured_image_url && safeUrl(current.featured_image_url)) {
					const img = document.createElement('img');
					img.src = safeUrl(current.featured_image_url);
					img.alt = current.title || '';
					img.className = 'blogai-pro-preview__image';
					preview.prepend(img);
				}
				actions.hidden = !current.id;
				if (!current.id) setMessage(message, 'Artigo gerado sem ID retornado pela API; publique pela Biblioteca.', false);
			} catch (err) {
				preview.replaceChildren(el('p', err.message || i18n.error, 'blogai-pro-form__message--err'));
			} finally { submit.disabled = false; }
		});

		actions.addEventListener('click', async (e) => {
			const btn = e.target.closest('button[data-action]');
			if (!btn || !current || !current.id) return;
			const buttons = [...actions.querySelectorAll('button')];
			const extra = {
				category: current.category || '',
				tags: current.tags || [],
				slug: current.slug || '',
				meta_title: current.meta_title || '',
				meta_description: current.meta_description || '',
				featured_image_url: current.featured_image_url || '',
			};
			if (btn.dataset.action === 'schedule') {
				const when = scheduleValue(document.getElementById('blogai-pro-schedule-at'));
				if (!when) { setMessage(message, 'Escolha a data e hora do agendamento.', false); return; }
				extra.publish_at = when;
				await publishArticle(current.id, 'future', extra, message, buttons);
			} else {
				await publishArticle(current.id, btn.dataset.action === 'publish' ? 'publish' : 'draft', extra, message, buttons);
			}
		});
	}

	// --------------------------------------------------------- Biblioteca
	const libraryTbody = document.getElementById('blogai-pro-library-tbody');
	const libraryMessage = document.getElementById('blogai-pro-library-message');
	const editor = document.getElementById('blogai-pro-editor');
	const editorForm = document.getElementById('blogai-pro-editor-form');

	async function loadLibrary() {
		if (!libraryTbody) return;
		libraryTbody.replaceChildren(rowMessage('Carregando...', 5));
		try {
			const data = await api('/library');
			const items = data.items || [];
			if (!items.length) {
				libraryTbody.replaceChildren(rowMessage('Nenhum artigo ainda. Gere o primeiro no Gerador.', 5));
				return;
			}
			libraryTbody.replaceChildren(...items.map(libraryRow));
		} catch (err) {
			libraryTbody.replaceChildren(rowMessage(err.message || i18n.error, 5, true));
		}
	}

	function rowMessage(text, cols, isError) {
		const tr = document.createElement('tr');
		const td = el('td', text, isError ? 'blogai-pro-form__message--err' : 'blogai-pro-muted');
		td.colSpan = cols;
		tr.appendChild(td);
		return tr;
	}

	function libraryRow(it) {
		const tr = document.createElement('tr');
		tr.appendChild(el('td', it.title || '(sem título)'));
		tr.appendChild(el('td', it.status || '—'));
		tr.appendChild(el('td', it.wp_status ? ('#' + it.wp_post_id + ' · ' + it.wp_status) : '—'));
		tr.appendChild(el('td', fmtDate(it.updated_at || it.created_at)));
		const actions = document.createElement('td');
		actions.className = 'blogai-pro-row-actions';
		actions.append(
			actionButton('Editar', 'edit', it.id),
			actionButton('Duplicar', 'duplicate', it.id),
			actionButton('Rascunho', 'draft', it.id),
			actionButton('Publicar', 'publish', it.id, true),
			actionButton('Agendar', 'schedule', it.id),
			actionButton('Excluir', 'delete', it.id),
		);
		const link = editLink(it.wp_edit_url, 'WP');
		if (link) actions.appendChild(link);
		tr.appendChild(actions);
		return tr;
	}

	if (libraryTbody) {
		loadLibrary();
		const syncBtn = document.getElementById('blogai-pro-sync');
		if (syncBtn) syncBtn.addEventListener('click', loadLibrary);

		libraryTbody.addEventListener('click', async (e) => {
			const btn = e.target.closest('button[data-action]');
			if (!btn) return;
			const id = btn.dataset.id;
			const action = btn.dataset.action;
			const buttons = [...libraryTbody.querySelectorAll('button')];

			if (action === 'edit') {
				btn.disabled = true;
				try {
					const article = await api('/articles/' + encodeURIComponent(id));
					openEditor(article);
				} catch (err) { setMessage(libraryMessage, err.message, false); }
				finally { btn.disabled = false; }
			} else if (action === 'duplicate') {
				btn.disabled = true;
				try {
					const r = await api('/articles/' + encodeURIComponent(id) + '/duplicate', { method: 'POST' });
					setMessage(libraryMessage, r.message || 'Artigo duplicado.', true);
					if (r.edit_url) {
						libraryMessage.appendChild(document.createTextNode(' '));
						const a = editLink(r.edit_url, 'Editar cópia');
						if (a) libraryMessage.appendChild(a);
					}
					loadLibrary();
				} catch (err) { setMessage(libraryMessage, err.message, false); }
				finally { btn.disabled = false; }
			} else if (action === 'delete') {
				if (!window.confirm(i18n.confirmDel || 'Tem certeza que deseja excluir?')) return;
				btn.disabled = true;
				try {
					await api('/articles/' + encodeURIComponent(id), { method: 'DELETE' });
					setMessage(libraryMessage, 'Artigo excluído.', true);
					loadLibrary();
				} catch (err) { setMessage(libraryMessage, err.message, false); btn.disabled = false; }
			} else if (action === 'schedule') {
				const when = window.prompt('Data e hora da publicação (AAAA-MM-DD HH:MM):');
				if (!when) return;
				const d = new Date(when.replace(' ', 'T'));
				if (Number.isNaN(d.getTime()) || d.getTime() <= Date.now()) {
					setMessage(libraryMessage, 'Data inválida ou no passado.', false);
					return;
				}
				const r = await publishArticle(id, 'future', { publish_at: d.toISOString() }, libraryMessage, buttons);
				if (r) loadLibrary();
			} else if (action === 'draft' || action === 'publish') {
				const r = await publishArticle(id, action, {}, libraryMessage, buttons);
				if (r) loadLibrary();
			}
		});
	}

	function openEditor(article) {
		if (!editor || !editorForm) return;
		const set = (name, value) => { const f = editorForm.elements[name]; if (f) f.value = value == null ? '' : String(value); };
		set('id', article.id);
		set('title', article.title);
		set('content', article.content);
		set('category', article.category);
		set('tags', Array.isArray(article.tags) ? article.tags.join(', ') : article.tags);
		set('slug', article.slug);
		set('meta_title', article.meta_title);
		set('meta_description', article.meta_description);
		set('featured_image_url', article.featured_image_url);
		editor.hidden = false;
		editor.scrollIntoView({ behavior: 'smooth', block: 'start' });
	}

	if (editorForm) {
		const editorMessage = editorForm.querySelector('.blogai-pro-form__message');
		document.getElementById('blogai-pro-editor-cancel').addEventListener('click', () => { editor.hidden = true; });
		editorForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(editorForm);
			const id = fd.get('id');
			const body = Object.fromEntries(fd.entries());
			delete body.id;
			const submit = editorForm.querySelector('[type="submit"]');
			submit.disabled = true;
			try {
				const r = await api('/articles/' + encodeURIComponent(id), { method: 'PATCH', body });
				setMessage(editorMessage, r.message || 'Edição salva.', true);
				loadLibrary();
			} catch (err) { setMessage(editorMessage, err.message, false); }
			finally { submit.disabled = false; }
		});
	}

	// -------------------------------------------------------- Agendamentos
	const scheduledTbody = document.getElementById('blogai-pro-scheduled-tbody');
	const scheduledMessage = document.getElementById('blogai-pro-scheduled-message');
	async function loadScheduled() {
		if (!scheduledTbody) return;
		scheduledTbody.replaceChildren(rowMessage('Carregando...', 5));
		try {
			const data = await api('/scheduled');
			const items = data.items || [];
			if (!items.length) {
				scheduledTbody.replaceChildren(rowMessage('Nenhum agendamento futuro. Use o Gerador ou a Biblioteca para agendar.', 5));
			} else {
				scheduledTbody.replaceChildren(...items.map((it) => {
					const tr = document.createElement('tr');
					tr.appendChild(el('td', it.title || '(sem título)'));
					tr.appendChild(el('td', fmtDate(it.scheduled_at)));
					tr.appendChild(el('td', it.source === 'wordpress' ? 'WordPress' : 'BlogAI Pro'));
					tr.appendChild(el('td', it.status || '—'));
					const actions = document.createElement('td');
					actions.className = 'blogai-pro-row-actions';
					const link = editLink(it.edit_url, 'Editar');
					if (link) actions.appendChild(link);
					actions.appendChild(actionButton('Cancelar', 'cancel', it.id));
					tr.appendChild(actions);
					return tr;
				}));
			}
			if (data.app_error) setMessage(scheduledMessage, 'Agendamentos do app indisponíveis: ' + data.app_error, false);
		} catch (err) {
			scheduledTbody.replaceChildren(rowMessage(err.message || i18n.error, 5, true));
		}
	}
	if (scheduledTbody) {
		loadScheduled();
		document.getElementById('blogai-pro-scheduled-refresh').addEventListener('click', loadScheduled);
		scheduledTbody.addEventListener('click', async (e) => {
			const btn = e.target.closest('button[data-action="cancel"]');
			if (!btn) return;
			if (!window.confirm('Cancelar este agendamento?')) return;
			btn.disabled = true;
			try {
				await api('/scheduled/' + encodeURIComponent(btn.dataset.id), { method: 'DELETE' });
				setMessage(scheduledMessage, 'Agendamento cancelado.', true);
				loadScheduled();
			} catch (err) { setMessage(scheduledMessage, err.message, false); btn.disabled = false; }
		});
	}

	// -------------------------------------------------------------- Páginas
	const pagesMessage = document.getElementById('blogai-pro-pages-message');
	const pageForm = document.getElementById('blogai-pro-page-form');
	const pageGenForm = document.getElementById('blogai-pro-page-generate-form');
	const pagesTbody = document.getElementById('blogai-pro-pages-tbody');

	async function loadPages() {
		if (!pagesTbody) return;
		pagesTbody.replaceChildren(rowMessage('Carregando...', 4));
		try {
			const data = await api('/pages');
			const rows = [];
			(data.wordpress || []).forEach((p) => {
				const tr = document.createElement('tr');
				tr.appendChild(el('td', p.title || '(sem título)'));
				tr.appendChild(el('td', p.status || '—'));
				tr.appendChild(el('td', p.source === 'blogai-pro' ? 'BlogAI Pro' : 'WordPress'));
				const actions = document.createElement('td');
				actions.className = 'blogai-pro-row-actions';
				const a = editLink(p.edit_url, 'Editar');
				if (a) actions.appendChild(a);
				const v = editLink(p.permalink, 'Ver');
				if (v) actions.appendChild(v);
				tr.appendChild(actions);
				rows.push(tr);
			});
			(data.app || []).forEach((p) => {
				const tr = document.createElement('tr');
				tr.appendChild(el('td', p.title || '(sem título)'));
				tr.appendChild(el('td', p.status || '—'));
				tr.appendChild(el('td', 'BlogAI Pro (app)'));
				const actions = document.createElement('td');
				actions.appendChild(actionButton('Criar no WP', 'create-from-app', p.id));
				tr.appendChild(actions);
				rows.push(tr);
			});
			pagesTbody.replaceChildren(...(rows.length ? rows : [rowMessage('Nenhuma página ainda.', 4)]));
		} catch (err) {
			pagesTbody.replaceChildren(rowMessage(err.message || i18n.error, 4, true));
		}
	}

	if (pagesTbody) {
		loadPages();
		document.getElementById('blogai-pro-pages-refresh').addEventListener('click', loadPages);
		pagesTbody.addEventListener('click', async (e) => {
			const btn = e.target.closest('button[data-action="create-from-app"]');
			if (!btn) return;
			btn.disabled = true;
			try {
				const page = await api('/articles/' + encodeURIComponent(btn.dataset.id)).catch(() => null);
				if (page && pageForm) fillPageForm(page);
				else setMessage(pagesMessage, 'Não foi possível carregar a página do app.', false);
			} finally { btn.disabled = false; }
		});
	}

	function fillPageForm(page) {
		const set = (name, value) => { const f = pageForm.elements[name]; if (f) f.value = value == null ? '' : String(value); };
		set('app_page_id', page.id);
		set('title', page.title);
		set('content', page.content);
		set('slug', page.slug);
		set('meta_description', page.meta_description);
		set('featured_image_url', page.featured_image_url);
		pageForm.scrollIntoView({ behavior: 'smooth', block: 'start' });
	}

	if (pageGenForm) {
		pageGenForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const submit = pageGenForm.querySelector('[type="submit"]');
			submit.disabled = true;
			setMessage(pagesMessage, i18n.generating || 'Gerando...', true);
			const fd = new FormData(pageGenForm);
			const body = Object.fromEntries(fd.entries());
			body.include_images = fd.get('include_images') ? 1 : 0;
			try {
				const page = await api('/pages/generate', { method: 'POST', body });
				fillPageForm(page);
				setMessage(pagesMessage, 'Página gerada. Revise e clique em Criar página.', true);
			} catch (err) { setMessage(pagesMessage, err.message, false); }
			finally { submit.disabled = false; }
		});
	}

	if (pageForm) {
		pageForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			const fd = new FormData(pageForm);
			const body = Object.fromEntries(fd.entries());
			if (body.status === 'future') {
				body.publish_at = scheduleValue(pageForm.elements.publish_at);
				if (!body.publish_at) { setMessage(pagesMessage, 'Escolha a data do agendamento.', false); return; }
			}
			const submit = pageForm.querySelector('[type="submit"]');
			submit.disabled = true;
			try {
				const r = await api('/pages', { method: 'POST', body });
				setMessage(pagesMessage, (r.status === 'future' ? 'Página agendada' : r.status === 'publish' ? 'Página publicada' : 'Rascunho de página salvo') + (r.reused ? ' (página existente atualizada).' : '.'), true);
				if (r.edit_url) {
					pagesMessage.appendChild(document.createTextNode(' '));
					const a = editLink(r.edit_url, 'Editar página');
					if (a) pagesMessage.appendChild(a);
				}
				loadPages();
			} catch (err) { setMessage(pagesMessage, err.message, false); }
			finally { submit.disabled = false; }
		});
	}

	// ---------------------------------------------------------- Desempenho
	const performanceBody = document.getElementById('blogai-pro-performance-body');
	async function loadPerformance() {
		if (!performanceBody) return;
		performanceBody.replaceChildren(cardWith(el('p', 'Carregando dados do Google Search Console...', 'blogai-pro-muted')));
		try {
			const data = await api('/seo/performance');
			renderPerformance(data);
		} catch (err) {
			performanceBody.replaceChildren(cardWith(el('p', err.message || i18n.error, 'blogai-pro-form__message--err')));
		}
	}
	function cardWith(node) {
		const card = el('div', null, 'blogai-pro-card');
		card.appendChild(node);
		return card;
	}
	function renderPerformance(data) {
		const metrics = data.metrics || data.totals || data.summary || null;
		const connected = data.connected === true || (data.connected_properties || 0) > 0 || !!metrics;
		if (!connected || !metrics) {
			const card = el('div', null, 'blogai-pro-card');
			card.appendChild(el('h2', 'Google Search Console não conectado para este site'));
			card.appendChild(el('p',
				'Sem a conexão, não há cliques, impressões nem posição para mostrar — e nenhum número é estimado. ' +
				'Conecte o Search Console no BlogAI Pro (menu Desempenho SEO), autorize a propriedade deste site e volte aqui.',
				'blogai-pro-muted'));
			if (data.message) card.appendChild(el('p', data.message, 'blogai-pro-muted'));
			const a = el('a', 'Abrir BlogAI Pro', 'button button-primary');
			a.href = 'https://app.monzart.com.br';
			a.target = '_blank';
			a.rel = 'noopener noreferrer';
			card.appendChild(a);
			performanceBody.replaceChildren(card);
			return;
		}
		const grid = el('div', null, 'blogai-pro-grid blogai-pro-grid--4');
		[['clicks', 'Cliques'], ['impressions', 'Impressões'], ['ctr', 'CTR'], ['position', 'Posição média']].forEach(([key, label]) => {
			if (metrics[key] == null) return;
			const card = el('div', null, 'blogai-pro-card');
			card.appendChild(el('span', label, 'blogai-pro-card__label'));
			card.appendChild(el('strong', metrics[key], 'blogai-pro-card__value'));
			grid.appendChild(card);
		});
		const nodes = [grid];
		const rows = data.top_pages || data.pages || data.queries || data.top_queries || [];
		if (Array.isArray(rows) && rows.length) {
			const card = el('div', null, 'blogai-pro-card blogai-pro-card--wide');
			card.appendChild(el('h2', 'Principais páginas/consultas'));
			const table = el('table', null, 'wp-list-table widefat fixed striped');
			const tbody = document.createElement('tbody');
			rows.slice(0, 20).forEach((row) => {
				const tr = document.createElement('tr');
				tr.appendChild(el('td', row.page || row.query || row.url || row.title || '—'));
				tr.appendChild(el('td', row.clicks != null ? row.clicks + ' cliques' : '—'));
				tr.appendChild(el('td', row.impressions != null ? row.impressions + ' impressões' : '—'));
				tr.appendChild(el('td', row.position != null ? 'posição ' + row.position : '—'));
				tbody.appendChild(tr);
			});
			table.appendChild(tbody);
			card.appendChild(table);
			nodes.push(card);
		}
		if (data.period || data.range) {
			nodes.push(el('p', 'Período: ' + (data.period || data.range), 'blogai-pro-muted'));
		}
		performanceBody.replaceChildren(...nodes);
	}
	if (performanceBody) {
		loadPerformance();
		document.getElementById('blogai-pro-performance-refresh').addEventListener('click', loadPerformance);
	}
})();
