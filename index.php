<?php
declare(strict_types=1);

session_start();

// --- Config ---
$DATA_DIR = __DIR__ . DIRECTORY_SEPARATOR . 'data';
$DATA_FILE = $DATA_DIR . DIRECTORY_SEPARATOR . 'todos.json';

// --- Helpers ---
function ensure_data_file(string $dir, string $file): void {
    if (!is_dir($dir)) {
        mkdir($dir, 0777, true);
    }
    if (!file_exists($file)) {
        file_put_contents($file, "[]\n");
    }
}

/** @return array<int, array{id:string,text:string,done:bool,created_at:string}> */
function load_todos(string $file): array {
    $fp = fopen($file, 'c+');
    if ($fp === false) {
        throw new RuntimeException('Failed to open data file.');
    }

    try {
        if (!flock($fp, LOCK_SH)) {
            throw new RuntimeException('Failed to lock data file for reading.');
        }
        rewind($fp);
        $json = stream_get_contents($fp);
        $json = ($json === false) ? '' : $json;
        $data = json_decode($json, true);
        if (!is_array($data)) {
            return [];
        }

        $todos = [];
        foreach ($data as $row) {
            if (!is_array($row)) {
                continue;
            }
            $id = isset($row['id']) && is_string($row['id']) ? $row['id'] : null;
            $text = isset($row['text']) && is_string($row['text']) ? $row['text'] : null;
            $done = isset($row['done']) && is_bool($row['done']) ? $row['done'] : false;
            $createdAt = isset($row['created_at']) && is_string($row['created_at']) ? $row['created_at'] : null;
            if ($id === null || $text === null || $createdAt === null) {
                continue;
            }
            $todos[] = [
                'id' => $id,
                'text' => $text,
                'done' => $done,
                'created_at' => $createdAt,
            ];
        }
        return $todos;
    } finally {
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

/** @param array<int, array{id:string,text:string,done:bool,created_at:string}> $todos */
function save_todos_atomic(string $file, array $todos): void {
    $dir = dirname($file);
    $tmp = tempnam($dir, 'todos_');
    if ($tmp === false) {
        throw new RuntimeException('Failed to create temp file.');
    }

    $fp = fopen($tmp, 'wb');
    if ($fp === false) {
        @unlink($tmp);
        throw new RuntimeException('Failed to open temp file.');
    }

    try {
        $json = json_encode($todos, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if ($json === false) {
            throw new RuntimeException('Failed to encode JSON.');
        }
        fwrite($fp, $json . "\n");
    } finally {
        fclose($fp);
    }

    // Atomic replace
    if (!rename($tmp, $file)) {
        @unlink($tmp);
        throw new RuntimeException('Failed to replace data file.');
    }
}

function h(string $s): string {
    return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string {
    if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token']) || $_SESSION['csrf_token'] === '') {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function require_csrf(): void {
    $sent = $_POST['csrf_token'] ?? '';
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sent) || !is_string($expected) || $expected === '' || !hash_equals($expected, $sent)) {
        http_response_code(403);
        header('Content-Type: text/plain; charset=utf-8');
        echo "CSRF token mismatch.";
        exit;
    }
}

function redirect_home(): void {
    header('Location: /');
    exit;
}

// --- Init storage ---
ensure_data_file($DATA_DIR, $DATA_FILE);

// --- Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();

    $action = $_POST['action'] ?? '';
    if (!is_string($action)) {
        http_response_code(400);
        exit('Invalid action.');
    }

    $todos = load_todos($DATA_FILE);

    if ($action === 'add') {
        $text = $_POST['text'] ?? '';
        $text = is_string($text) ? trim($text) : '';
        if ($text !== '') {
            $todos[] = [
                'id' => bin2hex(random_bytes(8)),
                'text' => $text,
                'done' => false,
                'created_at' => gmdate('c'),
            ];
            save_todos_atomic($DATA_FILE, $todos);
        }
        redirect_home();
    }

    if ($action === 'toggle') {
        $id = $_POST['id'] ?? '';
        $id = is_string($id) ? $id : '';
        foreach ($todos as $i => $todo) {
            if ($todo['id'] === $id) {
                $todos[$i]['done'] = !$todo['done'];
                break;
            }
        }
        save_todos_atomic($DATA_FILE, $todos);
        redirect_home();
    }

    if ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        $id = is_string($id) ? $id : '';
        $todos = array_values(array_filter($todos, fn($t) => $t['id'] !== $id));
        save_todos_atomic($DATA_FILE, $todos);
        redirect_home();
    }

    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo "Unknown action.";
    exit;
}

// --- Render ---
$todos = load_todos($DATA_FILE);

?><!doctype html>
<html lang="ja">
<head>
  <meta charset="utf-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1" />
  <title>PHP Todo</title>
  <style>
    body { font-family: system-ui, -apple-system, Segoe UI, Roboto, Helvetica, Arial, sans-serif; margin: 24px; }
    main { max-width: 720px; }
    h1 { margin: 0 0 12px; }
    form { margin: 0; }
    .row { display: flex; gap: 8px; align-items: center; }
    input[type="text"] { flex: 1; padding: 8px 10px; }
    button { padding: 8px 10px; cursor: pointer; }
    ul { list-style: none; padding: 0; margin: 16px 0 0; }
    li { display: flex; gap: 8px; align-items: center; padding: 10px 0; border-bottom: 1px solid #ddd; }
    .text { flex: 1; }
    .done { text-decoration: line-through; color: #666; }
    .meta { color: #888; font-size: 12px; }
  </style>
</head>
<body>
  <main>
    <h1>Todo</h1>

    <form method="post" class="row" autocomplete="off">
      <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
      <input type="hidden" name="action" value="add" />
      <input type="text" name="text" placeholder="やること" maxlength="200" />
      <button type="submit">追加</button>
    </form>

    <ul>
      <?php if (count($todos) === 0): ?>
        <li>
          <div class="text">まだTODOがありません</div>
        </li>
      <?php else: ?>
        <?php foreach ($todos as $todo): ?>
          <li>
            <div class="text <?= $todo['done'] ? 'done' : '' ?>"><?= h($todo['text']) ?></div>
            <div class="meta"><?= h($todo['created_at']) ?></div>

            <form method="post">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
              <input type="hidden" name="action" value="toggle" />
              <input type="hidden" name="id" value="<?= h($todo['id']) ?>" />
              <button type="submit"><?= $todo['done'] ? '未完了' : '完了' ?></button>
            </form>

            <form method="post" onsubmit="return confirm('削除しますか？');">
              <input type="hidden" name="csrf_token" value="<?= h(csrf_token()) ?>" />
              <input type="hidden" name="action" value="delete" />
              <input type="hidden" name="id" value="<?= h($todo['id']) ?>" />
              <button type="submit">削除</button>
            </form>
          </li>
        <?php endforeach; ?>
      <?php endif; ?>
    </ul>
  </main>
</body>
</html>
