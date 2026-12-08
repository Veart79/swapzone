<?php
/**
 * Online clipboard API.
 *
 * Пространство задаётся параметром ?s=name (пусто — общее пространство).
 *
 * Браузер:
 *   POST  JSON {"action":"state"}            -> JSON: текст + список файлов + лимиты
 *   POST  JSON {"action":"set","text":"…"}   -> сохранить текст
 *   POST  JSON {"action":"get"}              -> текст (text/plain)
 *   POST  JSON {"action":"delete","id":"…"}  -> удалить файл
 *   POST  multipart ?action=upload, поле file -> загрузить файл
 *
 * curl (всё в text/plain, см. README):
 *   GET   ?raw                  -> текст
 *   POST  ?raw  (тело = текст)  -> записать текст
 *   GET   ?list                 -> список файлов: id, размер, имя
 *   GET   ?f=<id|latest>        -> скачать файл (latest — самый новый)
 *   PUT   ?upload=<имя> (тело = файл) -> загрузить файл
 */

const DATA_DIR    = __DIR__ . '/data';
const MAX_INPUT   = 4 * 1024 * 1024;          // тело JSON-запроса (экранирование раздувает текст)
const MAX_TEXT    = 2 * 1024 * 1024;          // сам текст
const MAX_FILE    = 50 * 1024 * 1024;         // один файл (должно быть меньше post_max_size)
const MAX_QUOTA   = 200 * 1024 * 1024;        // все файлы одного пространства
const MAX_FILES   = 100;                      // файлов в пространстве
const MAX_SPACES  = 200;                      // всего именованных пространств
const FILE_TTL    = 7 * 86400;                // файлы старше — удаляются (0 — хранить вечно)
const INLINE_EXT  = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg',
                     'gif' => 'image/gif', 'webp' => 'image/webp', 'bmp' => 'image/bmp'];

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');

function fail(int $code, string $msg): never
{
	http_response_code($code);
	header('Content-Type: text/plain; charset=utf-8');
	echo $msg;
	exit;
}

function respondJson(array $data): never
{
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data, JSON_UNESCAPED_UNICODE);
	exit;
}

// ---------- пространства и хранилище ----------

/** Папка пространства. Саму папку не создаёт. */
function spaceDir(): string
{
	$space = strtolower((string)($_GET['s'] ?? ''));
	if ($space === '') {
		return DATA_DIR . '/default';
	}
	if (!preg_match('/^[a-z0-9_-]{1,64}$/', $space)) {
		fail(400, 'Bad space name');
	}
	return DATA_DIR . '/s/' . $space;
}

/** Создаёт папку пространства (с проверкой лимита числа пространств). */
function ensureDir(string $dir): void
{
	if (is_dir($dir)) {
		return;
	}
	if (str_starts_with($dir, DATA_DIR . '/s/') && count(glob(DATA_DIR . '/s/*', GLOB_ONLYDIR)) >= MAX_SPACES) {
		fail(507, 'Слишком много пространств');
	}
	if (!@mkdir($dir . '/files', 0775, true) && !is_dir($dir)) {
		fail(500, 'Storage error');
	}
}

function safeName(string $name): string
{
	$name = basename(str_replace('\\', '/', $name));
	$name = preg_replace('/[\x00-\x1F\x7F"<>|:*?]+/u', '_', $name);
	$name = ltrim(trim((string)$name), '.');
	$name = mb_strcut($name, 0, 150, 'UTF-8');
	return $name === '' ? 'file' : $name;
}

/**
 * Файлы пространства, новые сверху.
 * Имя на диске: "<мс-метка 12 hex>_<id 16 hex>-<имя>" (метка нужна, чтобы порядок был точным
 * даже при нескольких загрузках в одну секунду; старые файлы без метки тоже читаются).
 */
function listFiles(string $dir): array
{
	$files = [];
	foreach (glob($dir . '/files/*') ?: [] as $path) {
		if (!preg_match('/^(?:([0-9a-f]{12})_)?([0-9a-f]{16})-(.+)$/su', basename($path), $m)) {
			continue;
		}
		$ms  = $m[1] !== '' ? hexdec($m[1]) : filemtime($path) * 1000;
		$ext = strtolower(pathinfo($m[3], PATHINFO_EXTENSION));
		$files[] = [
			'id'    => $m[2],
			'name'  => $m[3],
			'size'  => filesize($path),
			'time'  => intdiv($ms, 1000),
			'image' => isset(INLINE_EXT[$ext]),
			'path'  => $path,
			'ms'    => $ms,
		];
	}
	usort($files, fn($a, $b) => $b['ms'] <=> $a['ms']);
	return $files;
}

function findFile(string $dir, string $id): ?array
{
	if (!preg_match('/^[0-9a-f]{16}$/', $id)) {
		return null;
	}
	foreach (listFiles($dir) as $f) {
		if ($f['id'] === $id) {
			return $f;
		}
	}
	return null;
}

/** Удаляет просроченные файлы и пустые пространства (запускается изредка). */
function collectGarbage(): void
{
	if (FILE_TTL <= 0) {
		return;
	}
	foreach (glob(DATA_DIR . '/{default,s/*}', GLOB_BRACE | GLOB_ONLYDIR) ?: [] as $dir) {
		foreach (listFiles($dir) as $f) {
			if ($f['time'] < time() - FILE_TTL) {
				@unlink($f['path']);
			}
		}
		// именованное пространство без файлов и текста, не тронутое неделю — убираем
		if (str_contains($dir, '/s/') && !listFiles($dir) && !@filesize($dir . '/text.txt')
			&& filemtime($dir) < time() - FILE_TTL) {
			@unlink($dir . '/text.txt');
			@unlink($dir . '/.lock');
			@rmdir($dir . '/files');
			@rmdir($dir);
		}
	}
}

function textInfo(string $dir): array
{
	$file = $dir . '/text.txt';
	if (!is_file($file)) {
		return ['', 0];
	}
	clearstatcache(true, $file);
	return [(string)file_get_contents($file), filemtime($file)];
}

// ---------- скачивание ----------

function download(string $dir, string $id): never
{
	$f = $id === 'latest' ? (listFiles($dir)[0] ?? null) : findFile($dir, $id);
	if (!$f) {
		fail(404, 'Not found');
	}
	$ext    = strtolower(pathinfo($f['name'], PATHINFO_EXTENSION));
	$inline = !empty($_GET['inline']) && isset(INLINE_EXT[$ext]);

	// имя файла: ASCII-вариант + UTF-8 по RFC 5987
	$ascii = preg_replace('/[^\x20-\x7E]+/', '_', $f['name']);
	header('Content-Type: ' . ($inline ? INLINE_EXT[$ext] : 'application/octet-stream'));
	header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment')
		. '; filename="' . addcslashes($ascii, '"\\') . '"; filename*=UTF-8\'\'' . rawurlencode($f['name']));
	header('Content-Security-Policy: sandbox; default-src \'none\'');
	header('Cache-Control: private, max-age=86400');   // id уникален, содержимое не меняется
	header('Content-Length: ' . $f['size']);
	readfile($f['path']);
	exit;
}

// ---------- текст ----------

function outputText(string $dir): never
{
	header('Content-Type: text/plain; charset=utf-8');
	[$text, $updated] = textInfo($dir);
	header('X-Updated: ' . $updated);
	echo $text;
	exit;
}

/** Сохраняет текст пространства, возвращает время изменения. */
function saveText(string $dir, string $text): int
{
	if (strlen($text) > MAX_TEXT) {
		fail(413, 'Too large');
	}
	ensureDir($dir);
	$file = $dir . '/text.txt';
	file_put_contents($file, $text, LOCK_EX);
	clearstatcache(true, $file);
	return filemtime($file);
}

// ---------- загрузка ----------

/**
 * Кладёт готовый файл в пространство (проверяя лимиты и квоту), возвращает id.
 * $uploaded — файл пришёл через multipart ($_FILES), иначе это наш временный файл.
 */
function storeFile(string $dir, string $tmp, string $name, bool $uploaded): string
{
	$size = (int)filesize($tmp);
	if ($size <= 0) {
		fail(400, 'Пустой файл');
	}
	if ($size > MAX_FILE) {
		fail(413, 'Файл больше ' . (MAX_FILE >> 20) . ' МБ');
	}

	ensureDir($dir);
	$lock = fopen($dir . '/.lock', 'c');
	flock($lock, LOCK_EX);                                // квота проверяется атомарно

	$existing = listFiles($dir);
	if (count($existing) >= MAX_FILES) {
		fail(409, 'Слишком много файлов, удалите лишние');
	}
	if (array_sum(array_column($existing, 'size')) + $size > MAX_QUOTA) {
		fail(409, 'Превышена квота ' . (MAX_QUOTA >> 20) . ' МБ, удалите лишние файлы');
	}

	$id   = bin2hex(random_bytes(8));
	$dest = sprintf('%s/files/%012x_%s-%s', $dir, (int)(microtime(true) * 1000), $id, safeName($name));
	if (!($uploaded ? move_uploaded_file($tmp, $dest) : rename($tmp, $dest))) {
		fail(500, 'Storage error');
	}
	flock($lock, LOCK_UN);

	if (random_int(1, 20) === 1) {
		collectGarbage();
	}
	return $id;
}

/** Загрузка из браузера: multipart, поле file. */
function uploadForm(string $dir): never
{
	$file = $_FILES['file'] ?? null;
	if (!$file || $file['error'] === UPLOAD_ERR_INI_SIZE || $file['error'] === UPLOAD_ERR_FORM_SIZE) {
		// нет $_FILES вовсе — превышен post_max_size, PHP отбросил всё тело
		fail(413, 'Файл слишком большой');
	}
	if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
		fail(400, 'Ошибка загрузки');
	}
	respondJson(['ok' => true, 'id' => storeFile($dir, $file['tmp_name'], (string)$file['name'], true)]);
}

/** Загрузка из curl: тело запроса — сам файл (curl -T file URL/ или --data-binary @file). */
function uploadRaw(string $dir, string $name): never
{
	if ((int)($_SERVER['CONTENT_LENGTH'] ?? 0) > MAX_FILE) {
		fail(413, 'Файл больше ' . (MAX_FILE >> 20) . ' МБ');
	}
	$tmp = tempnam(sys_get_temp_dir(), 'oc');
	register_shutdown_function(fn() => @unlink($tmp));    // после успешного rename это no-op

	$in  = fopen('php://input', 'rb');
	$out = fopen($tmp, 'wb');
	stream_copy_to_stream($in, $out, MAX_FILE + 1);       // на один байт больше лимита, чтобы заметить превышение
	fclose($out);

	storeFile($dir, $tmp, $name, false);
	header('Content-Type: text/plain; charset=utf-8');
	echo "ok\n";
	exit;
}

// ---------- точка входа ----------

$dir = spaceDir();

// curl-режим (см. README): ?raw, ?list, ?f=<id|latest>, ?upload=<имя>
if (in_array($_SERVER['REQUEST_METHOD'], ['GET', 'HEAD'], true)) {
	if (isset($_GET['raw'])) {
		outputText($dir);
	}
	if (isset($_GET['list'])) {
		header('Content-Type: text/plain; charset=utf-8');
		foreach (listFiles($dir) as $f) {
			echo $f['id'], "\t", $f['size'], "\t", $f['name'], "\n";
		}
		exit;
	}
	if (isset($_GET['f'])) {
		download($dir, (string)$_GET['f']);
	}
	fail(400, 'Bad request');
}

if (isset($_GET['upload'])) {
	uploadRaw($dir, (string)$_GET['upload']);
}
if (isset($_GET['raw'])) {
	saveText($dir, (string)file_get_contents('php://input', false, null, 0, MAX_TEXT + 1));
	header('Content-Type: text/plain; charset=utf-8');
	echo "ok\n";
	exit;
}

// браузерный режим
if (($_GET['action'] ?? '') === 'upload') {
	uploadForm($dir);
}

$raw = file_get_contents('php://input', false, null, 0, MAX_INPUT + 1);
if (strlen($raw) > MAX_INPUT) {
	fail(413, 'Too large');
}
$data   = json_decode($raw, true);
$action = is_array($data) ? ($data['action'] ?? '') : '';

switch ($action) {
	case 'set':
		$text = $data['text'] ?? '';
		if (!is_string($text)) {
			fail(400, 'Bad text');
		}
		header('X-Updated: ' . saveText($dir, $text));
		break;

	case 'get':
		outputText($dir);

	case 'state':
		[$text, $updated] = textInfo($dir);
		respondJson([
			'text'    => $text,
			'updated' => $updated,
			'files'   => array_map(fn($f) => array_diff_key($f, ['path' => 1, 'ms' => 1]), listFiles($dir)),
			'limits'  => ['file' => MAX_FILE, 'quota' => MAX_QUOTA, 'ttl' => FILE_TTL],
		]);

	case 'delete':
		$f = findFile($dir, (string)($data['id'] ?? ''));
		if ($f) {
			@unlink($f['path']);
		}
		respondJson(['ok' => true]);

	default:
		fail(400, 'Bad action');
}
