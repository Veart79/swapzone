**English** | [Русский](README.ru.md)

# 📋 Swap Zone

A minimal online clipboard: open the page on one machine, paste text or a file, pick it up on another.
No sign-up, no messengers, no e-mail. Handy when a machine has nothing but a browser (or even just `curl`).

- Text syncs automatically as you type.
- Files and images: drag & drop, the 📎 button, or **Ctrl+V** for screenshots.
- Separate spaces at `/clip/any-name` — a long random name works as a password.
- Console access via `curl`.
- Built-in help: the "❓ Help" button (a dialog on the same page; curl examples are filled in with your own address).
- Two PHP files (page and API), no frameworks, no database, no external CDNs. Light and dark themes.

> ⚠️ There is **no authentication, by design**: it is all about speed and simplicity. Anyone who knows the address
> (or opens `/clip/` without a name) can read and write. Do not pass secrets through the shared space;
> for privacy use a long random name (the "🔑 New private space" button).

> The UI is currently in Russian.

## Requirements

- Apache 2.4 with `mod_rewrite` and `AllowOverride All` for this directory
- PHP 8.1+ (`mbstring`)
- Upload limits come from `.user.ini` for php-fpm and from `.htaccess` for mod_php

Nginx has not been tested: the rules from `.htaccess` have to be ported to `location` blocks by hand.

## Installation

```bash
git clone https://github.com/Veart79/swapzone.git /var/www/html/clip   # any directory inside the web root
sudo chown -R www-data:www-data /var/www/html/clip/data
sudo chmod -R 775 /var/www/html/clip/data
```

That's it. Open `https://example.com/clip/`.

Data is stored in `data/` (direct access is blocked by `data/.htaccess`).
If your web server is not Apache, block that directory from outside access yourself.

## Spaces

| Address | What it is |
|---|---|
| `/clip/` | the shared space |
| `/clip/name` | a separate space: its own text and its own files |

Name: Latin letters, digits, `_` and `-`, up to 64 characters, case-insensitive.

## curl

An address without a name is the shared space; with a name it is a separate space. Below, `$H` stands for `https://example.com/clip`.

```bash
# Read the text
curl $H/myspace?raw

# Write the text (use --data-binary, not -d: -d strips newlines)
echo "hello" | curl --data-binary @- $H/myspace?raw
curl --data-binary @notes.txt $H/myspace?raw

# Upload a file (note the trailing /)
curl -T report.pdf $H/myspace/
curl -T report.pdf $H/            # to the shared space

# List files: id, size, name
curl $H/myspace?list

# Download the newest file, or a file by id
curl -o file.bin "$H/myspace?f=latest"
curl -o file.bin "$H/myspace?f=<id>"
curl -OJ "$H/myspace?f=latest"    # keep the original name (use -o for non-ASCII names)
```

## Limits

Set via constants at the top of `sync.php`:

| Constant | Default | |
|---|---|---|
| `MAX_FILE` | 50 MB | a single file |
| `MAX_QUOTA` | 200 MB | all files in one space |
| `MAX_FILES` | 100 | files per space |
| `MAX_SPACES` | 200 | named spaces |
| `MAX_TEXT` | 2 MB | text |
| `FILE_TTL` | 7 days | how long files are kept before deletion (`0` — keep forever) |

The maximum file size also depends on `upload_max_filesize` and `post_max_size` (see `.htaccess` and `.user.ini`).

## Security

- Files are served as downloads only (`attachment`), except images (png, jpg, gif, webp, bmp), which are shown inline. SVG and HTML are never rendered.
- File names are sanitized and directory traversal is not possible; a file is reachable only by its random 64-bit id inside its own space.
- A space name ends up in web server logs and browser history. Use another tool for genuinely secret data.
- To lock the whole thing down, put HTTP Basic Auth or an IP restriction in front of it at the web server level.

## Layout

```
index.php    the page (HTML, CSS and JS in one file)
sync.php     API: text, files, curl mode
.htaccess    /clip/name routing, upload limits (mod_php)
.user.ini    upload limits (php-fpm)
data/        storage (not tracked by git)
```

## License

[MIT](LICENSE)
