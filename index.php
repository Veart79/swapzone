<?php
// Пространство из /oc/<имя> (см. .htaccess). Пусто — общее пространство.
$space = strtolower((string)($_GET['space'] ?? ''));
if ($space !== '' && !preg_match('/^[a-z0-9_-]{1,64}$/', $space)) {
	http_response_code(404);
	exit('Not found');
}
$base = rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';

header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Cache-Control: no-store');
?><!DOCTYPE html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="robots" content="noindex, nofollow">
<title>📋 Clipboard<?= $space !== '' ? ' · ' . htmlspecialchars($space) : '' ?></title>
<link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><text y='.9em' font-size='90'>📋</text></svg>">
<style>
	:root {
		--bg: #f3f5f9;
		--card: #ffffff;
		--text: #1f2430;
		--muted: #7a8396;
		--border: #dde2ec;
		--accent: #4f7cff;
		--accent-hover: #3b66e6;
		--btn-bg: #eef1f7;
		--btn-hover: #e1e6f1;
		--ok: #2fb86b;
		--warn: #f0a92b;
		--err: #e5484d;
		--shadow: 0 6px 24px rgba(30, 40, 70, .08);
	}
	@media (prefers-color-scheme: dark) {
		:root {
			--bg: #12151c;
			--card: #1b1f29;
			--text: #e6e9f0;
			--muted: #8791a6;
			--border: #2b3140;
			--accent: #6b92ff;
			--accent-hover: #86a5ff;
			--btn-bg: #262c3a;
			--btn-hover: #31394b;
			--shadow: 0 6px 24px rgba(0, 0, 0, .35);
		}
	}
	* { box-sizing: border-box; }
	html, body { height: 100%; margin: 0; }
	body {
		background: var(--bg);
		color: var(--text);
		font: 15px/1.4 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
		display: flex;
		justify-content: center;
		padding: 16px;
	}
	.app {
		width: 100%;
		max-width: 1000px;
		display: flex;
		flex-direction: column;
		gap: 12px;
		min-height: 0;
	}
	header { display: flex; align-items: center; gap: 12px; flex-wrap: wrap; }
	h1 { font-size: 20px; margin: 0; font-weight: 600; }
	.space {
		font-size: 13px;
		padding: 3px 10px;
		border-radius: 999px;
		background: var(--btn-bg);
		color: var(--muted);
		text-decoration: none;
		max-width: 40vw;
		overflow: hidden;
		text-overflow: ellipsis;
		white-space: nowrap;
	}
	.space.private { color: var(--ok); }
	.status {
		margin-left: auto;
		display: flex;
		align-items: center;
		gap: 8px;
		color: var(--muted);
		font-size: 13px;
	}
	.dot { width: 10px; height: 10px; border-radius: 50%; background: var(--ok); transition: background .2s; }
	.dot.saving { background: var(--warn); }
	.dot.error { background: var(--err); }
	.card {
		flex: 1;
		min-height: 120px;
		display: flex;
		background: var(--card);
		border: 1px solid var(--border);
		border-radius: 14px;
		box-shadow: var(--shadow);
		overflow: hidden;
	}
	.card:focus-within { border-color: var(--accent); }
	textarea {
		flex: 1;
		width: 100%;
		resize: none;
		border: 0;
		outline: 0;
		padding: 16px;
		background: transparent;
		color: inherit;
		font: 14px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
		tab-size: 4;
	}

	/* ---- файлы ---- */
	.files {
		display: none;
		grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
		gap: 8px;
		max-height: 32vh;
		overflow: auto;
		padding: 2px;
	}
	.files.has { display: grid; }
	.file {
		display: flex;
		align-items: center;
		gap: 10px;
		padding: 8px 10px;
		background: var(--card);
		border: 1px solid var(--border);
		border-radius: 12px;
		min-width: 0;
	}
	.file.uploading { opacity: .75; }
	.thumb {
		flex: none;
		width: 44px; height: 44px;
		border-radius: 8px;
		background: var(--btn-bg);
		display: flex; align-items: center; justify-content: center;
		font-size: 24px;
		overflow: hidden;
		text-decoration: none;
	}
	.thumb img { width: 100%; height: 100%; object-fit: cover; }
	.finfo { flex: 1; min-width: 0; }
	.fname {
		display: block;
		color: inherit;
		text-decoration: none;
		overflow: hidden; text-overflow: ellipsis; white-space: nowrap;
	}
	.fname:hover { color: var(--accent); }
	.fmeta { font-size: 12px; color: var(--muted); }
	.bar { height: 4px; border-radius: 2px; background: var(--btn-bg); margin-top: 4px; overflow: hidden; }
	.bar > i { display: block; height: 100%; width: 0; background: var(--accent); transition: width .15s; }
	.fact { flex: none; display: flex; gap: 4px; }
	.fact button { padding: 4px 8px; border-radius: 8px; }

	/* ---- панель кнопок ---- */
	.toolbar { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
	button, select {
		font: inherit;
		color: inherit;
		background: var(--btn-bg);
		border: 1px solid transparent;
		border-radius: 10px;
		padding: 8px 14px;
		cursor: pointer;
		transition: background .15s, transform .05s;
	}
	button:hover, select:hover { background: var(--btn-hover); }
	button:active { transform: translateY(1px); }
	button.primary { background: var(--accent); color: #fff; }
	button.primary:hover { background: var(--accent-hover); }
	button.danger:hover { background: var(--err); color: #fff; }
	.spacer { flex: 1; }
	.meta { color: var(--muted); font-size: 13px; display: flex; align-items: center; gap: 6px; }
	.hint { color: var(--muted); font-size: 12px; }

	/* ---- оверлей перетаскивания и уведомления ---- */
	.drop {
		position: fixed; inset: 0;
		display: none;
		align-items: center; justify-content: center;
		background: rgba(79, 124, 255, .15);
		backdrop-filter: blur(2px);
		z-index: 10;
		pointer-events: none;
	}
	.drop.show { display: flex; }
	.drop div {
		padding: 28px 44px;
		border: 3px dashed var(--accent);
		border-radius: 20px;
		background: var(--card);
		font-size: 20px;
		box-shadow: var(--shadow);
	}
	.toast {
		position: fixed;
		left: 50%; bottom: 28px;
		transform: translate(-50%, 20px);
		background: #222836; color: #fff;
		padding: 10px 18px;
		border-radius: 10px;
		opacity: 0;
		pointer-events: none;
		transition: opacity .2s, transform .2s;
		box-shadow: 0 6px 24px rgba(0, 0, 0, .3);
		max-width: 90vw;
		z-index: 20;
	}
	.toast.show { opacity: 1; transform: translate(-50%, 0); }

	/* ---- окно помощи ---- */
	dialog {
		border: 0; padding: 0;
		width: calc(100% - 24px); max-width: 720px;
		max-height: 86vh;
		border-radius: 16px;
		background: var(--card); color: var(--text);
		box-shadow: 0 20px 60px rgba(0, 0, 0, .45);
	}
	dialog[open] { display: flex; flex-direction: column; }
	dialog::backdrop { background: rgba(10, 14, 24, .55); backdrop-filter: blur(2px); }
	.dlg-head {
		display: flex; align-items: center; gap: 12px;
		padding: 14px 18px;
		border-bottom: 1px solid var(--border);
	}
	.dlg-head h2 { margin: 0; font-size: 18px; flex: 1; }
	.dlg-body { overflow: auto; padding: 4px 18px 18px; line-height: 1.5; }
	.dlg-body h3 { margin: 18px 0 6px; font-size: 15px; }
	.dlg-body ul { margin: 0; padding-left: 20px; }
	.dlg-body li { margin: 3px 0; }
	.dlg-body p { margin: 6px 0; }
	.dlg-body code, .dlg-body pre {
		font: 13px/1.5 ui-monospace, SFMono-Regular, Menlo, Consolas, monospace;
		background: var(--btn-bg);
		border-radius: 6px;
	}
	.dlg-body code { padding: 1px 6px; }
	.dlg-body pre { padding: 10px 12px; overflow-x: auto; cursor: copy; margin: 8px 0; white-space: pre; }
	.dlg-body pre:hover { background: var(--btn-hover); }
	.note { padding: 8px 12px; border-radius: 10px; background: var(--btn-bg); margin: 8px 0; }
	.note.warn { border-left: 4px solid var(--warn); }
	.note.ok { border-left: 4px solid var(--ok); }
	@media (max-width: 600px) {
		body { padding: 10px; }
		button .label { display: none; }
		.files { grid-template-columns: 1fr; }
	}
</style>
</head>
<body>
<div class="app">
	<header>
		<h1>📋 Clipboard</h1>
		<?php if ($space === ''): ?>
			<span class="space" title="Общее пространство — доступно всем по адресу без имени">🌐 общий</span>
		<?php else: ?>
			<a class="space private" href="<?= htmlspecialchars($base . $space) ?>" title="Приватное пространство"><?= '🔒 ' . htmlspecialchars($space) ?></a>
		<?php endif; ?>
		<div class="status" title="Состояние синхронизации">
			<span class="dot" id="dot"></span>
			<span id="statusText">загрузка…</span>
		</div>
	</header>

	<div class="card">
		<textarea id="text" placeholder="Вставьте или напишите текст. Файлы и скриншоты можно перетащить на страницу или вставить через Ctrl+V…" spellcheck="false" autofocus></textarea>
	</div>

	<div class="files" id="files"></div>

	<div class="toolbar">
		<button class="primary" id="btnCopy" title="Скопировать текст в буфер обмена">📋 <span class="label">Копировать</span></button>
		<button id="btnPaste" title="Вставить текст из буфера обмена (нужен https)">📥 <span class="label">Вставить</span></button>
		<button id="btnAttach" title="Загрузить файлы (или перетащите их на страницу, или Ctrl+V для скриншота)">📎 <span class="label">Файл</span></button>
		<button id="btnRefresh" title="Загрузить с сервера">🔄 <span class="label">Обновить</span></button>
		<button id="btnSave" title="Скачать текст как file.txt">💾 <span class="label">Текст в файл</span></button>
		<button id="btnClear" class="danger" title="Очистить текст">🗑 <span class="label">Очистить</span></button>
		<input type="file" id="fileInput" multiple hidden>
		<span class="spacer"></span>
		<span class="meta" id="counter">0 символов</span>
		<label class="meta" title="Как часто проверять изменения с других устройств">
			⏱
			<select id="interval">
				<option value="0">выкл</option>
				<option value="2">2 с</option>
				<option value="5">5 с</option>
				<option value="10">10 с</option>
				<option value="30">30 с</option>
			</select>
		</label>
	</div>

	<div class="toolbar">
		<button id="btnPrivate" title="Создать новое приватное пространство со случайным адресом">🔑 <span class="label">Новое приватное пространство</span></button>
		<?php if ($space !== ''): ?>
			<button id="btnLink" title="Скопировать адрес этого пространства">🔗 <span class="label">Скопировать ссылку</span></button>
		<?php endif; ?>
		<button id="btnHelp" title="Что умеет приложение, curl, пространства, ограничения">❓ <span class="label">Помощь</span></button>
		<span class="spacer"></span>
		<span class="hint" id="limitsHint"></span>
	</div>
</div>

<dialog id="help">
	<div class="dlg-head">
		<h2>❓ Помощь</h2>
		<button id="helpClose" title="Закрыть (Esc)">✕</button>
	</div>
	<div class="dlg-body">
		<div class="note" id="helpProto"></div>

		<h3>📝 Как это работает</h3>
		<ul>
			<li>Печатаете — текст сам сохраняется на сервере (через долю секунды) и появляется на всех устройствах, где открыт <b>тот же адрес</b>.</li>
			<li>Другие устройства подтягивают изменения по таймеру (⏱ внизу, по умолчанию 5 с) и сразу при возврате на вкладку. Свой несохранённый ввод чужое обновление не затрёт.</li>
			<li>Если правят с двух устройств одновременно — побеждает последнее сохранение.</li>
			<li>🗑 «Очистить» стирает только текст, файлы остаются. 💾 «Текст в файл» скачивает текст как <code>file.txt</code>.</li>
		</ul>

		<h3>📎 Файлы и скриншоты</h3>
		<ul>
			<li>Перетащите файлы в любое место окна, нажмите «📎 Файл» или вставьте скриншот через <b>Ctrl+V</b>. Текст, скопированный из Word или браузера, вставляется как обычный текст.</li>
			<li>Клик по картинке открывает её; «⬇️» скачивает, «✕» удаляет, «📋» копирует картинку в буфер (только https).</li>
			<li>Лимиты: файл до <b data-help="file"></b> МБ, до <b data-help="quota"></b> МБ и 100 файлов на пространство. Файлы хранятся <b data-help="ttl"></b> дн., потом удаляются сами.</li>
		</ul>

		<h3>🔒 Пространства (приватные адреса)</h3>
		<ul>
			<li><code data-tpl="{H}/"></code> — общее пространство: видно всем, кто знает адрес.</li>
			<li><code data-tpl="{H}/myname"></code> — отдельное пространство со своим текстом и файлами. Ничего создавать не нужно: просто допишите имя в адресной строке — оно появится при первой записи.</li>
			<li>Имя: латиница, цифры, <code>_</code> и <code>-</code>, до 64 символов, регистр не важен.</li>
			<li>Имя работает как пароль. Короткое (<code>work</code>) удобно запомнить, но легко угадать. Длинное случайное подобрать нельзя — его даёт кнопка «🔑 Новое приватное пространство».</li>
			<li>«🔗 Скопировать ссылку» (в приватном пространстве) копирует адрес, чтобы открыть его на другой машине.</li>
			<li>Пустые пространства через неделю удаляются.</li>
		</ul>

		<h3>💻 curl (когда нет браузера)</h3>
		<p>Клик по команде копирует её. Без имени в адресе работа идёт с общим пространством.</p>
<pre data-tpl="# прочитать текст
curl {H}/{S}?raw

# записать текст (именно --data-binary, а не -d: -d съедает переводы строк)
echo 'привет' | curl --data-binary @- {H}/{S}?raw
curl --data-binary @notes.txt {H}/{S}?raw

# загрузить файл (слэш в конце адреса обязателен)
curl -T report.pdf {H}/{S}/

# список файлов (id, размер, имя) и скачивание
curl {H}/{S}?list
curl -o file.bin '{H}/{S}?f=latest'     # самый новый файл
curl -o file.bin '{H}/{S}?f=ID'         # файл по id"></pre>
		<p>Для имён файлов не на латинице скачивайте с <code>-o имя</code>: <code>curl -OJ</code> такие имена портит.</p>

		<h3>🌐 http и https</h3>
		<ul>
			<li><b>Везде работает:</b> ввод и синхронизация текста, «Копировать», файлы, перетаскивание, Ctrl+V (текст и скриншоты), curl.</li>
			<li><b>Только на https</b> (или на localhost): кнопка «📥 Вставить» и «📋» у картинки. Браузеры не дают сайтам по http читать буфер обмена и класть в него картинки. При этом Ctrl+V работает всегда.</li>
		</ul>

		<h3>⚠️ Безопасность</h3>
		<ul>
			<li>Паролей нет специально — ради скорости. Кто знает адрес, тот читает и пишет.</li>
			<li>Не храните ничего ценного в общем пространстве. Для секретов берите длинное случайное имя и очищайте после передачи.</li>
			<li>Имя пространства остаётся в истории браузера и в логах сервера.</li>
		</ul>

		<p class="hint">Закрыть окно: Esc, ✕ или клик мимо.</p>
	</div>
</dialog>

<div class="drop" id="drop"><div>📂 Отпустите, чтобы загрузить</div></div>
<div class="toast" id="toast"></div>

<script>
(() => {
	'use strict';

	const BASE  = <?= json_encode($base) ?>;
	const SPACE = <?= json_encode($space) ?>;
	const API   = BASE + 'sync.php' + (SPACE ? '?s=' + encodeURIComponent(SPACE) : '');
	const apiUrl = (extra) => API + (extra ? (SPACE ? '&' : '?') + extra : '');

	const SAVE_DELAY = 400;          // мс тишины после ввода перед отправкой
	const $ = id => document.getElementById(id);
	const ta = $('text'), dot = $('dot'), statusText = $('statusText');

	let synced = '';                 // последний известный серверный текст
	let saveTimer = null;
	let pollTimer = null;
	let saving = false;
	let uploading = 0;               // файлов в очереди/в процессе загрузки
	let limits = { file: 50 << 20, quota: 200 << 20, ttl: 0 };

	const dirty = () => ta.value !== synced;

	// ---------- UI ----------
	function setStatus(state, text) {
		dot.className = 'dot ' + (state === 'ok' ? '' : state);
		statusText.textContent = text;
	}

	function updateCounter() {
		const n = ta.value.length;
		const lines = n ? ta.value.split('\n').length : 0;
		$('counter').textContent = n.toLocaleString('ru') + ' симв. · ' + lines + ' строк';
	}

	let toastTimer = null;
	function toast(msg, ms = 1800) {
		const t = $('toast');
		(document.querySelector('dialog[open]') || document.body).append(t);   // модальное окно перекрывает остальную страницу
		t.textContent = msg;
		t.classList.add('show');
		clearTimeout(toastTimer);
		toastTimer = setTimeout(() => t.classList.remove('show'), ms);
	}

	function stamp(updated) {
		const ts = updated ? new Date(updated * 1000) : new Date();
		return 'сохранено ' + ts.toLocaleTimeString('ru');
	}

	function fmtSize(n) {
		if (n < 1024) return n + ' Б';
		if (n < 1048576) return (n / 1024).toFixed(1) + ' КБ';
		return (n / 1048576).toFixed(1) + ' МБ';
	}

	function updateHint() {
		const days = limits.ttl ? Math.round(limits.ttl / 86400) : 0;
		$('limitsHint').textContent = 'файл до ' + (limits.file >> 20) + ' МБ'
			+ (days ? ' · файлы хранятся ' + days + ' дн.' : '');
	}

	// ---------- сеть ----------
	async function api(body) {
		const res = await fetch(API, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify(body),
			cache: 'no-store'
		});
		if (!res.ok) throw new Error('HTTP ' + res.status);
		return res;
	}

	async function load(force) {
		if (saving) return;
		try {
			const res = await api({ action: 'state' });
			const st = await res.json();
			limits = st.limits || limits;
			updateHint();
			renderFiles(st.files);
			if (!force && dirty()) return;               // не затираем несохранённый ввод
			if (st.text !== ta.value) {
				const { selectionStart: s, selectionEnd: e } = ta;
				ta.value = st.text;
				if (document.activeElement === ta) ta.setSelectionRange(Math.min(s, st.text.length), Math.min(e, st.text.length));
				updateCounter();
				if (!force) toast('🔄 Текст обновлён с другого устройства');
			}
			synced = st.text;
			if (!uploading) setStatus('ok', stamp(st.updated));
		} catch (err) {
			setStatus('error', 'нет связи с сервером');
		}
	}

	async function save() {
		clearTimeout(saveTimer);
		saveTimer = null;
		if (saving || !dirty()) return;
		saving = true;
		const text = ta.value;
		setStatus('saving', 'сохранение…');
		try {
			const res = await api({ action: 'set', text });
			synced = text;
			setStatus('ok', stamp(parseInt(res.headers.get('X-Updated'), 10)));
		} catch (err) {
			setStatus('error', 'не удалось сохранить');
			saveTimer = setTimeout(save, 3000);          // повторная попытка
		} finally {
			saving = false;
			if (dirty() && !saveTimer) scheduleSave();   // успели напечатать ещё
		}
	}

	function scheduleSave() {
		clearTimeout(saveTimer);
		saveTimer = setTimeout(() => { saveTimer = null; save(); }, SAVE_DELAY);
	}

	function setPolling() {
		clearInterval(pollTimer);
		const sec = parseInt($('interval').value, 10);
		localStorage.setItem('oc.interval', sec);
		if (sec > 0) pollTimer = setInterval(() => { if (!document.hidden && !uploading) load(false); }, sec * 1000);
	}

	// ---------- файлы ----------
	const ICONS = {
		pdf: '📕', doc: '📘', docx: '📘', odt: '📘', xls: '📗', xlsx: '📗', ods: '📗', csv: '📗',
		ppt: '📙', pptx: '📙', txt: '📝', md: '📝', log: '📝', json: '🧾', xml: '🧾', yml: '🧾', yaml: '🧾',
		zip: '🗜', rar: '🗜', '7z': '🗜', gz: '🗜', tar: '🗜', tgz: '🗜', xz: '🗜',
		mp3: '🎵', wav: '🎵', flac: '🎵', ogg: '🎵', m4a: '🎵',
		mp4: '🎬', mkv: '🎬', avi: '🎬', mov: '🎬', webm: '🎬',
		png: '🖼', jpg: '🖼', jpeg: '🖼', gif: '🖼', webp: '🖼', bmp: '🖼', svg: '🖼',
		exe: '⚙️', msi: '⚙️', deb: '📦', rpm: '📦', apk: '📦', iso: '💿', sh: '📜', js: '📜', py: '📜', php: '📜',
	};
	const iconFor = name => ICONS[(name.split('.').pop() || '').toLowerCase()] || '📄';
	const fileUrl = (id, inline) => apiUrl('f=' + id + (inline ? '&inline=1' : ''));

	let filesSig = null;
	function renderFiles(files) {
		const sig = files.map(f => f.id).join(',');
		if (sig === filesSig) return;                    // ничего не изменилось — не перерисовываем (без мигания картинок)
		filesSig = sig;
		const box = $('files');
		box.querySelectorAll('.file:not(.uploading)').forEach(el => el.remove());
		for (const f of files) box.append(fileItem(f));
		box.classList.toggle('has', box.children.length > 0);
	}

	function el(tag, props = {}, ...kids) {
		const e = Object.assign(document.createElement(tag), props);
		e.append(...kids);
		return e;
	}

	function fileItem(f) {
		const thumb = f.image
			? el('a', { className: 'thumb', href: fileUrl(f.id, true), target: '_blank', rel: 'noopener' },
				el('img', { src: fileUrl(f.id, true), alt: '', loading: 'lazy' }))
			: el('a', { className: 'thumb', href: fileUrl(f.id) }, iconFor(f.name));

		const acts = el('div', { className: 'fact' });
		if (f.image && window.isSecureContext && window.ClipboardItem) {
			acts.append(el('button', { title: 'Скопировать картинку в буфер обмена', onclick: () => copyImage(f), textContent: '📋' }));
		}
		acts.append(
			el('button', { title: 'Скачать', onclick: () => { location.href = fileUrl(f.id); }, textContent: '⬇️' }),
			el('button', { className: 'danger', title: 'Удалить', onclick: () => removeFile(f.id), textContent: '✕' })
		);

		return el('div', { className: 'file' }, thumb,
			el('div', { className: 'finfo' },
				el('a', { className: 'fname', href: fileUrl(f.id), title: f.name, textContent: f.name }),
				el('div', { className: 'fmeta', textContent: fmtSize(f.size) + ' · ' + new Date(f.time * 1000).toLocaleString('ru', { dateStyle: 'short', timeStyle: 'short' }) })),
			acts);
	}

	async function removeFile(id) {
		try { await api({ action: 'delete', id }); filesSig = null; await load(false); toast('🗑 Файл удалён'); }
		catch (e) { toast('⚠️ Не удалось удалить'); }
	}

	async function copyImage(f) {
		try {
			let blob = await (await fetch(fileUrl(f.id, true))).blob();
			if (blob.type !== 'image/png') {                // браузеры надёжно принимают только png
				const bmp = await createImageBitmap(blob);
				const c = Object.assign(document.createElement('canvas'), { width: bmp.width, height: bmp.height });
				c.getContext('2d').drawImage(bmp, 0, 0);
				blob = await new Promise(r => c.toBlob(r, 'image/png'));
			}
			await navigator.clipboard.write([new ClipboardItem({ 'image/png': blob })]);
			toast('✅ Картинка скопирована');
		} catch (e) { toast('⚠️ Не удалось скопировать картинку'); }
	}

	// очередь загрузки: по одному файлу, с прогрессом
	const queue = [];
	let queueBusy = false;

	function addFiles(list) {
		for (const file of list) {
			if (file.size > limits.file) { toast('⚠️ ' + file.name + ': больше ' + (limits.file >> 20) + ' МБ', 3500); continue; }
			if (file.size === 0) { toast('⚠️ ' + file.name + ': пустой файл или папка', 3500); continue; }
			const row = el('div', { className: 'file uploading' },
				el('div', { className: 'thumb', textContent: '⏳' }),
				el('div', { className: 'finfo' },
					el('span', { className: 'fname', textContent: file.name }),
					el('div', { className: 'fmeta', textContent: fmtSize(file.size) + ' · в очереди' }),
					el('div', { className: 'bar' }, el('i'))));
			$('files').prepend(row);
			$('files').classList.add('has');
			queue.push({ file, row });
			uploading++;
		}
		runQueue();
	}

	async function runQueue() {
		if (queueBusy) return;
		queueBusy = true;
		while (queue.length) {
			const { file, row } = queue.shift();
			try {
				await uploadOne(file, row);
			} catch (err) {
				toast('⚠️ ' + file.name + ': ' + err.message, 4000);
			}
			row.remove();                                // вместо строки загрузки появится настоящий файл
			uploading--;
			filesSig = null;
			await load(false);
			$('files').classList.toggle('has', $('files').children.length > 0);
		}
		queueBusy = false;
		if (!uploading) toast('✅ Загружено');
	}

	function uploadOne(file, row) {
		return new Promise((resolve, reject) => {
			const meta = row.querySelector('.fmeta'), bar = row.querySelector('.bar > i');
			const fd = new FormData();
			fd.append('file', file, file.name);
			const xhr = new XMLHttpRequest();
			xhr.open('POST', apiUrl('action=upload'));
			xhr.upload.onprogress = e => {
				if (!e.lengthComputable) return;
				const p = Math.round(e.loaded / e.total * 100);
				bar.style.width = p + '%';
				meta.textContent = fmtSize(file.size) + ' · ' + p + '%';
				setStatus('saving', 'загрузка ' + file.name + ' · ' + p + '%');
			};
			xhr.onload = () => xhr.status === 200 ? resolve() : reject(new Error(xhr.responseText.slice(0, 120) || 'HTTP ' + xhr.status));
			xhr.onerror = () => reject(new Error('нет связи с сервером'));
			xhr.send(fd);
			meta.textContent = fmtSize(file.size) + ' · 0%';
		});
	}

	// ---------- буфер обмена ----------
	async function copyText(text) {
		if (navigator.clipboard && window.isSecureContext) {
			await navigator.clipboard.writeText(text);
			return;
		}
		// запасной вариант для http: временное поле с нужным текстом.
		// Внутрь открытого окна — иначе остальная страница для него «inert» и копирование не сработает.
		const prev = document.activeElement;
		const t = el('textarea', { value: text });
		t.style.cssText = 'position:fixed;top:0;left:0;opacity:0';
		(document.querySelector('dialog[open]') || document.body).append(t);
		t.select();
		const ok = document.execCommand('copy');
		t.remove();
		if (prev && prev.focus) prev.focus();
		if (!ok) throw new Error('copy failed');
	}

	function pad(n) { return String(n).padStart(2, '0'); }
	function shotName(file) {
		const d = new Date();
		const ext = (file.type.split('/')[1] || 'png').replace('jpeg', 'jpg').replace(/[^a-z0-9]/g, '');
		return 'screenshot-' + d.getFullYear() + pad(d.getMonth() + 1) + pad(d.getDate()) + '-' + pad(d.getHours()) + pad(d.getMinutes()) + pad(d.getSeconds()) + '.' + ext;
	}

	// ---------- события ----------
	ta.addEventListener('input', () => {
		updateCounter();
		setStatus('saving', 'есть несохранённые изменения');
		scheduleSave();
	});

	// Ctrl+V: файлы и скриншоты загружаем, обычный текст вставляется как обычно
	document.addEventListener('paste', e => {
		const cd = e.clipboardData;
		if (!cd || !cd.files.length || cd.types.includes('text/html')) return;   // text/html — копия из Word/браузера, оставляем текст
		e.preventDefault();
		const files = [...cd.files].map(f => /^image\//.test(f.type) && /^image\.\w+$/i.test(f.name) ? new File([f], shotName(f), { type: f.type }) : f);
		addFiles(files);
	});

	// перетаскивание файлов
	let dragDepth = 0;
	const hasFiles = e => e.dataTransfer && [...e.dataTransfer.types].includes('Files');
	window.addEventListener('dragenter', e => { if (hasFiles(e)) { dragDepth++; $('drop').classList.add('show'); } });
	window.addEventListener('dragleave', e => { if (hasFiles(e) && --dragDepth <= 0) { dragDepth = 0; $('drop').classList.remove('show'); } });
	window.addEventListener('dragover', e => { if (hasFiles(e)) e.preventDefault(); });
	window.addEventListener('drop', e => {
		if (!hasFiles(e)) return;
		e.preventDefault();
		dragDepth = 0;
		$('drop').classList.remove('show');
		addFiles([...e.dataTransfer.files]);
	});

	$('btnAttach').onclick = () => $('fileInput').click();
	$('fileInput').onchange = e => { addFiles([...e.target.files]); e.target.value = ''; };

	$('btnCopy').onclick = async () => {
		try { await copyText(ta.value); toast('✅ Скопировано'); }
		catch (e) { toast('⚠️ Не удалось скопировать'); }
	};

	$('btnPaste').onclick = async () => {
		if (!(navigator.clipboard && navigator.clipboard.readText && window.isSecureContext)) {
			toast('⚠️ Вставка по кнопке работает только на https — используйте Ctrl+V');
			return;
		}
		try {
			ta.value = await navigator.clipboard.readText();
			updateCounter();
			save();
			toast('📥 Вставлено');
		} catch (e) { toast('⚠️ Нет доступа к буферу обмена'); }
	};

	$('btnRefresh').onclick = async () => { filesSig = null; await load(true); toast('🔄 Обновлено'); };

	$('btnSave').onclick = () => {
		const a = document.createElement('a');
		a.href = URL.createObjectURL(new Blob([ta.value], { type: 'text/plain;charset=utf-8' }));
		a.download = 'file.txt';
		a.click();
		URL.revokeObjectURL(a.href);
	};

	$('btnClear').onclick = () => {
		if (!ta.value) return;
		ta.value = '';
		updateCounter();
		save();
		ta.focus();
		toast('🗑 Очищено');
	};

	$('btnPrivate').onclick = () => {
		// 12 символов без похожих (0/o, 1/l/i) — ~60 бит, подобрать нельзя
		const alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
		const rnd = crypto.getRandomValues(new Uint8Array(12));
		const name = [...rnd].map(b => alphabet[b % alphabet.length]).join('');
		location.href = BASE + name;
	};

	if ($('btnLink')) $('btnLink').onclick = async () => {
		try { await copyText(location.href); toast('🔗 Ссылка скопирована'); }
		catch (e) { toast('⚠️ Не удалось скопировать'); }
	};

	// ---------- помощь ----------
	const help = $('help');

	function openHelp() {
		const H = location.origin + BASE.replace(/\/$/, '');
		const S = SPACE || 'myspace';                    // в примерах curl показываем текущее пространство
		const fill = s => s.replaceAll('{H}', H).replaceAll('{S}', S);

		help.querySelectorAll('[data-tpl]').forEach(n => { n.textContent = fill(n.dataset.tpl); });
		const vals = { file: limits.file >> 20, quota: limits.quota >> 20, ttl: limits.ttl ? Math.round(limits.ttl / 86400) : '∞' };
		help.querySelectorAll('[data-help]').forEach(n => { n.textContent = vals[n.dataset.help]; });

		const proto = $('helpProto');
		if (window.isSecureContext) {
			proto.className = 'note ok';
			proto.textContent = '🔒 Страница открыта по https (или localhost) — доступны все функции.';
		} else {
			proto.className = 'note warn';
			proto.textContent = '⚠️ Страница открыта по http: кнопка «📥 Вставить» и копирование картинок недоступны (Ctrl+V при этом работает). Откройте по https — будет доступно всё.';
		}
		help.showModal();
		help.querySelector('.dlg-body').scrollTop = 0;
	}

	$('btnHelp').onclick = openHelp;
	$('helpClose').onclick = () => help.close();
	help.addEventListener('click', e => { if (e.target === help) help.close(); });   // клик по затемнению
	help.querySelectorAll('pre').forEach(pre => pre.addEventListener('click', async () => {
		try { await copyText(pre.textContent); toast('✅ Команды скопированы'); }
		catch (e) { toast('⚠️ Не удалось скопировать'); }
	}));

	$('interval').onchange = setPolling;

	// при возврате на вкладку сразу подтягиваем свежее
	document.addEventListener('visibilitychange', () => { if (!document.hidden && !uploading) load(false); });
	window.addEventListener('focus', () => { if (!uploading) load(false); });
	// не теряем набранное при закрытии вкладки
	window.addEventListener('pagehide', () => {
		if (dirty()) navigator.sendBeacon(API, new Blob([JSON.stringify({ action: 'set', text: ta.value })], { type: 'application/json' }));
	});

	// ---------- старт ----------
	const savedInterval = localStorage.getItem('oc.interval');
	$('interval').value = savedInterval !== null ? savedInterval : '5';
	if (!$('interval').value) $('interval').value = '5';
	updateHint();
	updateCounter();
	load(true).then(setPolling);
})();
</script>
</body>
</html>
