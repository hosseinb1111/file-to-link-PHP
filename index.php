<?php
/**
 * file-to-link — single-file PHP uploader
 * https://github.com/hosseinb1111/file-to-link-PHP
 *
 * @author  Hossein Seyed Bagheri
 * @license MIT
 */

declare(strict_types=1);

/* =========================================================================
 * CONFIG — edit these four constants only
 * ========================================================================= */
const DB_HOST = 'sqlXXX.infinityfree.com';   // your MySQL host
const DB_NAME = 'if0_XXXXXXXX_drops';        // database name
const DB_USER = 'if0_XXXXXXXX';              // MySQL user (NOT the db name!)
const DB_PASS = 'your-password-here';

/* Warnings and notices must never be printed into a page. They go to the
 * server log instead. */
ini_set('display_errors', '0');
error_reporting(E_ALL);

/* True when this request is the upload API, which must always answer JSON. */
function is_upload_request(): bool
{
    if (($_GET['api'] ?? '') === 'upload') {
        return true;
    }
    $path = (string)parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
    return strpos($path, '/api/upload') !== false;
}

/* Send a JSON reply. Anything printed earlier in this request (stray
 * whitespace, warnings, a half-rendered error page) is thrown away first,
 * so the client always receives clean JSON. */
function api_json(array $payload, int $status = 200): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    if (!headers_sent()) {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
    }
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    echo $json !== false ? $json : '{"ok":false,"error":"could not encode reply"}';
}

/* Buffer output only for the upload API. Pages and binary downloads stay
 * unbuffered so large files are not held in memory twice. */
if (is_upload_request()) {
    ob_start();
}

/* If PHP dies mid-request (out of memory, time limit, uncaught error), this
 * still returns JSON to the upload client instead of a raw PHP error page. */
register_shutdown_function(function (): void {
    $err = error_get_last();
    $fatal = [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR, E_USER_ERROR, E_RECOVERABLE_ERROR];
    if ($err === null || !in_array($err['type'], $fatal, true)) {
        return;
    }
    error_log('[drop] fatal: ' . $err['message'] . ' in ' . $err['file'] . ':' . $err['line']);
    if (is_upload_request()) {
        api_json(['ok' => false, 'error' => 'server error: ' . $err['message']], 500);
    }
});

/* =========================================================================
 * CONFIG — edit these four constants only
 * ========================================================================= */
const DB_HOST = 'sql103.infinityfree.com';   // your MySQL host
const DB_NAME = 'if0_43568305_a';        // database name
const DB_USER = 'if0_43568305';              // MySQL user (NOT the db name!)
const DB_PASS = 'BtDrTsOYg3cDO';

const MAX_UPLOAD = 50 * 1024 * 1024;         // 50 MB
const CODE_LEN   = 8;                        // length of the random code

/* =========================================================================
 * DATABASE
 * ========================================================================= */
function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    try {
        $pdo = new PDO(
            'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=utf8mb4',
            DB_USER,
            DB_PASS,
            [
                PDO::ATTR_ERRMODE          => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]
        );
    } catch (PDOException $e) {
        error_log('[drop] db connect failed: ' . $e->getMessage());
        if (is_upload_request()) {
            // The upload client expects JSON; an HTML page here looks like "garbage".
            api_json(['ok' => false, 'error' => 'database connection failed: ' . $e->getMessage()], 500);
            exit;
        }
        http_response_code(500);
        header('Content-Type: text/html; charset=utf-8');
        $msg = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
        echo <<<HTML
<!doctype html><html><head><meta charset="utf-8"><title>database error</title>
<style>
body{font:15px/1.55 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif;background:#f6f6f7;color:#1a1a1f;padding:40px 20px}
.wrap{max-width:600px;margin:0 auto}
h1{font-size:20px;margin:0 0 12px}
pre{background:#fff;border:1px solid #d4d4d9;border-radius:8px;padding:14px;overflow:auto;font-size:13px;color:#a11818}
ul{color:#4b4b52;padding-left:20px}
li{margin:6px 0}
code{background:#eee;padding:1px 5px;border-radius:4px;font-size:.92em}
</style></head><body><div class="wrap">
<h1>database connection failed</h1>
<p>Edit the four constants at the top of <code>index.php</code>:</p>
<pre>{$msg}</pre>
<ul>
<li><code>DB_HOST</code> — copy from control panel &rarr; MySQL Databases</li>
<li><code>DB_USER</code> — the <strong>user</strong> (<code>if0_XXXXXXXX</code>), not the db name</li>
<li><code>DB_NAME</code> — the <strong>database</strong> (<code>if0_XXXXXXXX_drops</code>)</li>
<li><code>DB_PASS</code> — reset it in the control panel if unsure</li>
</ul></div></body></html>
HTML;
        exit;
    }
    return $pdo;
}

function ensure_schema(): void
{
    static $done = false;
    if ($done) {
        return;
    }
    db()->exec("CREATE TABLE IF NOT EXISTS `drops` (
        `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
        `code`       VARCHAR(32)  NOT NULL,
        `filename`   VARCHAR(255) DEFAULT NULL,
        `mime`       VARCHAR(190) DEFAULT NULL,
        `size`       BIGINT UNSIGNED NOT NULL DEFAULT 0,
        `is_text`    TINYINT(1)   NOT NULL DEFAULT 0,
        `content`    LONGBLOB,
        `created_at` DATETIME     NOT NULL,
        PRIMARY KEY (`id`),
        UNIQUE KEY `code` (`code`),
        KEY `created_at` (`created_at`)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
    $done = true;
}

/* =========================================================================
 * HELPERS
 * ========================================================================= */
function h(?string $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function base(): string
{
    $d = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return ($d === '.' || $d === '/' || $d === '') ? '' : $d;
}

function u(string $p): string
{
    return base() . $p;
}

function rand_code(int $n): string
{
    $a = 'abcdefghijkmnpqrstuvwxyzABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $s = '';
    $max = strlen($a) - 1;
    for ($i = 0; $i < $n; $i++) {
        $s .= $a[random_int(0, $max)];
    }
    return $s;
}

function new_code(): string
{
    $st = db()->prepare('SELECT 1 FROM drops WHERE code = ?');
    for ($i = 0; $i < 10; $i++) {
        $c = rand_code(CODE_LEN);
        $st->execute([$c]);
        if (!$st->fetchColumn()) {
            return $c;
        }
    }
    return rand_code(CODE_LEN + 6);
}

function human(int $n): string
{
    if ($n < 1024)    return $n . ' B';
    if ($n < 1048576) return round($n / 1024, 1) . ' KB';
    return round($n / 1048576, 2) . ' MB';
}

/* =========================================================================
 * LAYOUT
 * ========================================================================= */
function start(string $title): void
{
    header('Content-Type: text/html; charset=utf-8');
    $favicon = "data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 32 32'"
             . "%3E%3Cpath d='M16 3c-4 6-9 11-9 16a9 9 0 0 0 18 0c0-5-5-10-9-16z' fill='%2310b981'/%3E%3C/svg%3E";
    $css = h(u('/styles.css'));
    $js  = h(u('/script.js'));

    echo "<!doctype html><html lang=\"en\" data-theme=\"dark\"><head><meta charset=\"utf-8\">";
    echo "<meta name=\"viewport\" content=\"width=device-width,initial-scale=1\">";
    echo "<title>" . h($title) . "</title>";
    echo "<link rel=\"icon\" type=\"image/svg+xml\" href=\"" . $favicon . "\">";
    echo "<link rel=\"preconnect\" href=\"https://fonts.googleapis.com\">";
    echo "<link rel=\"preconnect\" href=\"https://fonts.gstatic.com\" crossorigin>";
    echo "<link rel=\"stylesheet\" href=\"https://fonts.googleapis.com/css2?family=Vazirmatn:wght@400;500;600;700&family=JetBrains+Mono:wght@400;500&display=swap\">";
    echo "<link rel=\"stylesheet\" href=\"{$css}\">";
    // Runs before first paint so the saved theme never flashes.
    echo "<script>(function(){try{var t=localStorage.getItem('fs_theme');"
       . "if(!t)t=(window.matchMedia&&window.matchMedia('(prefers-color-scheme: light)').matches)?'light':'dark';"
       . "document.documentElement.setAttribute('data-theme',t);}catch(e){}})();</script>";
    echo "<script src=\"{$js}\" defer></script>";
    echo "</head><body>";
    echo '<div class="bgw" aria-hidden="true"><i></i><i></i></div>';
}

function theme_toggle(): void
{
    echo '<button class="ib theme-toggle" id="themeToggle" type="button"'
       . ' aria-label="Switch between light and dark mode" title="Switch theme">'
       . '<svg class="i-moon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
       . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
       . '<path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8Z"/></svg>'
       . '<svg class="i-sun" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"'
       . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">'
       . '<circle cx="12" cy="12" r="4"/>'
       . '<path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41'
       . 'M2 12h2M20 12h2M4.93 19.07l1.41-1.41M17.66 6.34l1.41-1.41"/></svg>'
       . '</button>';
}

function end_page(): void
{
    echo '<footer class="foot">';
    echo '<div class="ver-line">small drop tool · php ' . h(PHP_VERSION) . '</div>';
    echo <<<'HTML'
<div class="footer-bottom">
  <span>Created with</span>
  <span class="heart" role="img" aria-label="love">❤️</span>
  <span>&amp;</span>
  <span class="coffee" role="img" aria-label="coffee">☕</span>
  <span>by</span>
  <span class="credit-name">Hossein Seyed Bagheri</span>
  <a class="github-link"
     href="https://github.com/hosseinb1111/file-to-link-PHP"
     target="_blank"
     rel="noopener noreferrer"
     aria-label="View project on GitHub"
     title="View on GitHub">
    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 16 16" aria-hidden="true" focusable="false">
      <path d="M8 0C3.58 0 0 3.58 0 8c0 3.54 2.29 6.53 5.47 7.59.4.07.55-.17.55-.38 0-.19-.01-.82-.01-1.49-2.01.37-2.53-.49-2.69-.94-.09-.23-.48-.94-.82-1.13-.28-.15-.68-.52-.01-.53.63-.01 1.08.58 1.23.82.72 1.21 1.87.87 2.33.66.07-.52.28-.87.51-1.07-1.78-.2-3.64-.89-3.64-3.95 0-.87.31-1.59.82-2.15-.08-.2-.36-1.02.08-2.12 0 0 .67-.21 2.2.82.64-.18 1.32-.27 2-.27.68 0 1.36.09 2 .27 1.53-1.04 2.2-.82 2.2-.82.44 1.1.16 1.92.08 2.12.51.56.82 1.27.82 2.15 0 3.07-1.87 3.75-3.65 3.95.29.25.54.73.54 1.48 0 1.07-.01 1.93-.01 2.2 0 .21.15.46.55.38A8.01 8.01 0 0 0 16 8c0-4.42-3.58-8-8-8z"/>
    </svg>
  </a>
</div>
HTML;
    echo '</footer>';
    echo '</body></html>';
}

/* =========================================================================
 * PAGES
 * ========================================================================= */
function page_home(): void
{
    $mb = (int)round(MAX_UPLOAD / 1048576);
    start('drop');
    ?>
<div class="wrap">
  <header class="hd">
    <div class="bt">
      <h1>drop</h1>
      <small>Files and text get stored and you receive a short link. Max <?= $mb ?> MB.</small>
    </div>
    <?php theme_toggle(); ?>
  </header>

  <main class="card sec">
    <input type="file" id="file" hidden>

    <button type="button" id="drop" class="drop"
            data-url="<?= h(u('/index.php') . '?api=upload') ?>"
            data-max="<?= MAX_UPLOAD ?>">
      <span class="dz-icon" aria-hidden="true">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"
             stroke-linecap="round" stroke-linejoin="round">
          <path d="M12 16V4m0 0 4 4m-4-4-4 4"/>
          <path d="M4 16v2a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2v-2"/>
        </svg>
      </span>
      <span class="big">Drop a file, or click to browse</span>
      <span class="small">up to <?= $mb ?> MB</span>
    </button>

    <div class="or">or</div>

    <div class="f">
      <textarea id="text" class="ta" placeholder="paste some text here..." spellcheck="false"></textarea>
      <div class="row-between">
        <span id="count" class="hint">0 chars</span>
        <button id="saveText" class="b bp" type="button">save text</button>
      </div>
    </div>

    <div id="progress" class="progress">
      <div class="info"><span id="pct">0%</span><span id="psize"></span></div>
      <div class="track"><div class="fill" id="fill"></div></div>
    </div>

    <div id="result" class="result">
      <div class="label" id="resultLabel">link</div>
      <div class="row-between" id="linkRow">
        <input id="linkInput" type="text" readonly aria-label="share link">
        <button id="copyBtn" class="b bs" type="button">copy</button>
        <a id="openBtn" class="b bs bp" target="_blank" rel="noopener">open</a>
      </div>
      <div id="errMsg" class="err-msg" hidden></div>
    </div>
  </main>
</div>
    <?php
    end_page();
}

function page_view(string $code): void
{
    ensure_schema();
    $st = db()->prepare('SELECT * FROM drops WHERE code = ?');
    $st->execute([$code]);
    $row = $st->fetch();

    if (!$row) {
        page_404();
        return;
    }

    $name   = $row['filename'] ?: 'file';
    $mime   = $row['mime']     ?: 'application/octet-stream';
    $isText = (int)$row['is_text'] === 1;
    $raw    = u('/raw/' . $row['code']);
    $dl     = u('/dl/'  . $row['code']);

    $ext = strtoupper((string)pathinfo($name, PATHINFO_EXTENSION));
    $ext = $ext !== '' ? substr($ext, 0, 4) : 'FILE';

    start($name);
    ?>
<div class="wrap">
  <header class="hd">
    <a class="back" href="<?= h(u('/')) ?>">← new drop</a>
    <?php theme_toggle(); ?>
  </header>

  <section class="card feat">
    <div class="fm">
      <div class="lg"><?= h($ext) ?></div>
      <div class="ft2">
        <b><?= h($name) ?></b>
        <small><?= h(human((int)$row['size'])) ?> · <?= h($mime) ?> · <?= h($row['created_at']) ?> UTC</small>
      </div>
    </div>
    <div class="fa2">
      <a class="b bp" href="<?= h($dl) ?>">download</a>
      <a class="b" href="<?= h($raw) ?>" target="_blank" rel="noopener">raw</a>
    </div>
  </section>

  <?php if ($isText): ?>
    <section class="card preview"><pre id="preview"><?= h((string)$row['content']) ?></pre></section>
    <div class="row-between">
      <span class="hint">text snippet</span>
      <button id="copyText" class="b bs" type="button">copy text</button>
    </div>
  <?php elseif (strpos($mime, 'image/') === 0): ?>
    <section class="card preview"><img src="<?= h($raw) ?>" alt=""></section>
  <?php else: ?>
    <section class="card preview"><div class="note"><?= h($mime) ?> file — use the download button above.</div></section>
  <?php endif; ?>
</div>
    <?php
    end_page();
}

function page_404(): void
{
    http_response_code(404);
    start('404');
    ?>
<div class="wrap">
  <header class="hd">
    <a class="back" href="<?= h(u('/')) ?>">← new drop</a>
    <?php theme_toggle(); ?>
  </header>

  <div class="card nf">
    <h1>404</h1>
    <p>The link is wrong, or the item was removed.</p>
    <a class="b bp" href="<?= h(u('/')) ?>">back home</a>
  </div>
</div>
    <?php
    end_page();
}

/* =========================================================================
 * ACTIONS
 * ========================================================================= */
function do_upload(): void
{
    header('Content-Type: application/json; charset=utf-8');

    try {
        ensure_schema();

        // If the POST body was bigger than post_max_size, PHP empties $_POST
        // and $_FILES entirely — detect that case and report it clearly.
        if (empty($_FILES) && empty($_POST) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
            throw new RuntimeException(
                'file too big for this server (post_max_size is ' . ini_get('post_max_size') . '). ' .
                'Lower MAX_UPLOAD or raise post_max_size in the control panel.'
            );
        }

        $file = $_FILES['file'] ?? null;
        $text = isset($_POST['text']) ? (string)$_POST['text'] : '';

        if ($file && ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            if ($file['error'] !== UPLOAD_ERR_OK) {
                $errs = [
                    UPLOAD_ERR_INI_SIZE   => 'file exceeds server limit (upload_max_filesize is ' . ini_get('upload_max_filesize') . ')',
                    UPLOAD_ERR_FORM_SIZE  => 'file exceeds form MAX_FILE_SIZE',
                    UPLOAD_ERR_PARTIAL    => 'upload was interrupted',
                    UPLOAD_ERR_NO_TMP_DIR => 'no temp directory available',
                    UPLOAD_ERR_CANT_WRITE => 'failed to write temp file',
                    UPLOAD_ERR_EXTENSION  => 'upload blocked by PHP extension',
                ];
                throw new RuntimeException($errs[$file['error']] ?? ('upload error #' . $file['error']));
            }
            if ($file['size'] > MAX_UPLOAD) {
                throw new RuntimeException('file too big (max ' . round(MAX_UPLOAD / 1048576) . ' MB)');
            }
            $data = file_get_contents($file['tmp_name']);
            if ($data === false) {
                throw new RuntimeException('could not read uploaded file');
            }
            $name   = basename((string)$file['name']) ?: 'file';
            $mime   = function_exists('mime_content_type')
                      ? (mime_content_type($file['tmp_name']) ?: 'application/octet-stream')
                      : ($file['type'] ?: 'application/octet-stream');
            $isText = 0;

        } elseif (trim($text) !== '') {
            $data = $text;
            if (strlen($data) > MAX_UPLOAD) {
                throw new RuntimeException('text too big');
            }
            $name   = 'snippet.txt';
            $mime   = 'text/plain; charset=utf-8';
            $isText = 1;

        } else {
            throw new RuntimeException('nothing to save');
        }

        $code = new_code();

        $st = db()->prepare(
            'INSERT INTO drops (code, filename, mime, size, is_text, content, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $st->bindValue(1, $code);
        $st->bindValue(2, $name);
        $st->bindValue(3, $mime);
        $st->bindValue(4, strlen($data), PDO::PARAM_INT);
        $st->bindValue(5, $isText, PDO::PARAM_INT);
        $st->bindValue(6, $data, PDO::PARAM_LOB);
        $st->bindValue(7, gmdate('Y-m-d H:i:s'));
        $st->execute();

        api_json([
            'ok'   => true,
            'code' => $code,
            'url'  => u('/' . $code),
        ]);

    } catch (Throwable $e) {
        error_log('[drop] upload failed: ' . $e->getMessage());
        // Problems with the request itself are 400; anything else is a server fault.
        api_json(
            ['ok' => false, 'error' => $e->getMessage()],
            $e instanceof RuntimeException ? 400 : 500
        );
    }
}

function serve(string $code, bool $download): void
{
    ensure_schema();
    $st = db()->prepare('SELECT * FROM drops WHERE code = ?');
    $st->execute([$code]);
    $row = $st->fetch();

    if (!$row) {
        page_404();
        return;
    }

    $mime = $row['mime'] ?: 'application/octet-stream';
    $name = $row['filename'] ?: 'file';

    // Force attachment for potentially executable MIMEs, even on /raw/.
    $ctype = strtolower(trim(explode(';', $mime)[0]));
    $dangerous = [
        'text/html', 'application/xhtml+xml', 'image/svg+xml',
        'application/xml', 'text/xml',
        'application/javascript', 'text/javascript', 'application/x-javascript',
    ];
    $forceDownload = $download || in_array($ctype, $dangerous, true);

    header('Content-Type: ' . $mime);
    header('Content-Length: ' . strlen((string)$row['content']));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, max-age=31536000, immutable');

    if ($forceDownload) {
        $safe = preg_replace('/[^\w.\- ]+/u', '_', $name) ?: 'file';
        header('Content-Disposition: attachment; filename="' . $safe . '"');
    }

    echo (string)$row['content'];
}

/* =========================================================================
 * ROUTER
 * ========================================================================= */
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri    = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$uri    = is_string($uri) ? rawurldecode($uri) : '/';

$b = base();
if ($b !== '' && ($uri === $b || strpos($uri, $b . '/') === 0)) {
    $uri = substr($uri, strlen($b));
}
$uri = '/' . trim($uri, '/');

// Static assets — served by this router when a front-controller rewrite is in
// place; if the web server serves them directly, this branch is never reached.
if ($method === 'GET' || $method === 'HEAD') {
    if ($uri === '/styles.css' && is_file(__DIR__ . '/styles.css')) {
        header('Content-Type: text/css; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile(__DIR__ . '/styles.css');
        exit;
    }
    if ($uri === '/script.js' && is_file(__DIR__ . '/script.js')) {
        header('Content-Type: application/javascript; charset=utf-8');
        header('Cache-Control: public, max-age=3600');
        readfile(__DIR__ . '/script.js');
        exit;
    }
}

// API
if ($method === 'POST' && ($uri === '/api/upload' || ($_GET['api'] ?? '') === 'upload')) {
    do_upload();
    exit;
}

// Pages
if ($method === 'GET' || $method === 'HEAD') {

    if ($uri === '/') {
        page_home();
        exit;
    }

    if (preg_match('#^/raw/([A-Za-z0-9]{1,32})$#', $uri, $m)) {
        serve($m[1], false);
        exit;
    }

    if (preg_match('#^/dl/([A-Za-z0-9]{1,32})$#', $uri, $m)) {
        serve($m[1], true);
        exit;
    }

    if (preg_match('#^/([A-Za-z0-9]{1,32})$#', $uri, $m)) {
        page_view($m[1]);
        exit;
    }
}

// Fallback
page_404();
