/* BlogAI Pro — admin scripts (consome a REST interna do plugin, ligada à API oficial). */
(function () {
	'use strict';
	const { restUrl, nonce, i18n } = window.BlogAIPro || {};

	async function api(path, options = {}) {
		const res = await fetch(restUrl + path, {
			method: options.method || 'GET',
			headers: {
				'Content-Type': 'application/json',
				'X-WP-Nonce': nonce,
			},
			body: options.body ? JSON.stringify(options.body) : undefined,
		});
		if (!res.ok) throw new Error('HTTP ' + res.status);
		return res.json();
	}

	// ---- Login -----------------------------------------------------------
	const loginForm = document.getElementById('blogai-pro-login-form');
	if (loginForm) {
		const msg = loginForm.querySelector('.blogai-pro-form__message');
		loginForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			msg.className = 'blogai-pro-form__message';
			msg.textContent = '';
			const fd = new FormData(loginForm);
			try {
				const r = await api('/login', { method: 'POST', body: { email: fd.get('email'), password: fd.get('password') } });
				if (r.ok) { window.location.reload(); }
				else {
					msg.classList.add('blogai-pro-form__message--err');
					msg.textContent = r.message || i18n.error;
				}
			} catch (err) {
				msg.classList.add('blogai-pro-form__message--err');
				msg.textContent = i18n.error;
			}
		});
	}

	// ---- Logout ----------------------------------------------------------
	const logoutBtn = document.getElementById('blogai-pro-logout');
	if (logoutBtn) {
		logoutBtn.addEventListener('click', async () => {
			await api('/logout', { method: 'POST' });
			window.location.reload();
		});
	}

	// ---- Generator -------------------------------------------------------
	const genForm = document.getElementById('blogai-pro-generator-form');
	if (genForm) {
		const preview = document.getElementById('blogai-pro-preview');
		const actions = document.getElementById('blogai-pro-preview-actions');
		genForm.addEventListener('submit', async (e) => {
			e.preventDefault();
			preview.innerHTML = '<p class="blogai-pro-muted">' + i18n.generating + '</p>';
			actions.hidden = true;
			const fd = new FormData(genForm);
			try {
				const article = await api('/generate', {
					method: 'POST',
					body: Object.fromEntries(fd.entries()),
				});
				preview.innerHTML = '<h3>' + (article.title || '') + '</h3>' + (article.content || '');
				actions.hidden = false;
				actions.dataset.articleId = article.id || '';
			} catch (err) {
				preview.innerHTML = '<p class="blogai-pro-form__message--err">' + i18n.error + '</p>';
			}
		});
	}

	// ---- Library ---------------------------------------------------------
	const libraryTbody = document.getElementById('blogai-pro-library-tbody');
	async function loadLibrary() {
		if (!libraryTbody) return;
		libraryTbody.innerHTML = '<tr><td colspan="4" class="blogai-pro-muted">' + (i18n.generating || 'Carregando...') + '</td></tr>';
		try {
			const data = await api('/library');
			const rows = (data.items || []).map((it) => (
				'<tr>' +
				'<td>' + (it.title || '') + '</td>' +
				'<td>' + (it.status || '') + '</td>' +
				'<td>' + (it.updated_at || '') + '</td>' +
				'<td>' +
					'<button class="button" data-action="edit" data-id="' + it.id + '">Editar</button> ' +
					'<button class="button" data-action="duplicate" data-id="' + it.id + '">Duplicar</button> ' +
					'<button class="button" data-action="delete" data-id="' + it.id + '">Excluir</button>' +
				'</td></tr>'
			)).join('');
			libraryTbody.innerHTML = rows || '<tr><td colspan="4" class="blogai-pro-muted">Vazio</td></tr>';
		} catch (err) {
			libraryTbody.innerHTML = '<tr><td colspan="4" class="blogai-pro-form__message--err">' + i18n.error + '</td></tr>';
		}
	}
	loadLibrary();
	const syncBtn = document.getElementById('blogai-pro-sync');
	if (syncBtn) syncBtn.addEventListener('click', loadLibrary);
})();
