<?php
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Tokyo');
session_start();

/* ==== DB接続 ==== */
const DSN  = 'mysql:dbname=mission5;host=localhost;charset=utf8mb4';
const USER = 'root';
const PASS = '';

try {
    $pdo = new PDO(DSN, USER, PASS, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
} catch (Throwable $e) {
    http_response_code(500);
    echo '<p>DB接続に失敗しました。</p>';
    exit;
}

/* ==== エスケープ関数 ==== */
function h(?string $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }

/* ==== テーブル作成（無ければ）==== */
$pdo->exec("
CREATE TABLE IF NOT EXISTS tbtest (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(64) NOT NULL,
  comment TEXT NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* ==== pass_hash が無ければ追加（推奨の安全策） ==== */
$hasPass = $pdo->prepare("
  SELECT 1
  FROM INFORMATION_SCHEMA.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'tbtest'
    AND COLUMN_NAME  = 'pass_hash'
");
$hasPass->execute();
if (!$hasPass->fetchColumn()) {
    $pdo->exec("ALTER TABLE tbtest ADD COLUMN pass_hash VARCHAR(255) NULL AFTER comment");
}

/* ==== 送信先URL（相対パスずれ防止） ==== */
$basePath  = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
$actionUrl = htmlspecialchars($basePath . '/post5-4.php', ENT_QUOTES, 'UTF-8');
$selfUrl   = htmlspecialchars($basePath . '/m5-4.php',    ENT_QUOTES, 'UTF-8');

/* ==== メッセージ ==== */
$msg   = $_GET['msg']   ?? '';
$given = $_GET['given'] ?? '';
$id_q  = isset($_GET['id']) ? (int)$_GET['id'] : null;

$messages = [
    'created'            => '投稿を受け付けました。',
    'invalid_create'     => '名前・コメント・パスワードは必須です。',
    'deleted'            => '削除しました（id=' . h((string)$id_q) . '）。',
    'invalid_id'         => '削除番号が不正です（入力値：' . h((string)$given) . '）。',
    'not_found'          => '指定したIDは見つかりません（id=' . h((string)$id_q) . '）。',
    'auth_failed_del'    => '削除の認証に失敗しました（パスワード不一致または未設定）。',
    'edit_ready'         => '編集モードで開きました（id=' . h((string)$id_q) . '）。',
    'edit_not_found'     => '編集対象が見つかりません（id=' . h((string)$id_q) . '）。',
    'invalid_edit_id'    => '編集番号が不正です（入力値：' . h((string)$given) . '）。',
    'auth_failed_edit'   => '編集の認証に失敗しました（パスワード不一致または未設定）。',
    'updated'            => '更新しました（id=' . h((string)$id_q) . '）。',
    'invalid_update'     => '更新に必要な項目が不足しています（名前/コメント必須。新パスは任意）。',
    'invalid_update_id'  => '更新対象IDが不正です。',
];

/* ==== 編集プリセット（edit_select 成功時に設定） ==== */
$edit = $_SESSION['edit'] ?? null;

/* 成功時やキャンセルで編集モード解除 */
if (isset($_GET['clear']) && $_GET['clear'] === '1') {
    unset($_SESSION['edit']); $edit = null;
}
if (in_array($msg, ['created','updated','deleted'], true)) {
    unset($_SESSION['edit']); $edit = null;
}

/* ==== 一覧取得 ==== */
$stmt = $pdo->query("SELECT id, name, comment, created_at FROM tbtest ORDER BY id DESC");
$rows = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<title>m5-4 掲示板（パスワード対応：新規 / 削除 / 編集）</title>
<meta name="viewport" content="width=device-width, initial-scale=1">
<style>
  :root { color-scheme: light dark; }
  body { font-family: system-ui, -apple-system, "Hiragino Kaku Gothic ProN", "Noto Sans JP", sans-serif; margin:24px; background:#fafafa; }
  .wrap { display:grid; gap:24px; max-width: 980px; margin: 0 auto; }
  form, .list { border:1px solid #e5e5e5; border-radius:8px; background:#fff; }
  form { padding:16px; }
  label { display:block; margin:8px 0 4px; font-weight:600; }
  input[type=text], input[type=password], textarea { width:100%; padding:8px; border:1px solid #ccc; border-radius:6px; }
  textarea { min-height:100px; }
  .actions { margin-top:12px; display:flex; gap:8px; align-items:center; flex-wrap:wrap; }
  .btn { padding:8px 14px; border:none; border-radius:6px; background:#111; color:#fff; cursor:pointer; }
  .btn.sub { background:#666; }
  .msg { padding:10px; border-radius:6px; }
  .ok { background:#e7f7ee; border:1px solid #8ad1ad; }
  .err { background:#fdecec; border:1px solid #f2a6a6; }
  .item { border-top:1px solid #eee; padding:12px 16px; }
  .hdr { display:flex; gap:8px; align-items:baseline; }
  .name { font-weight:700; }
  .meta { color:#777; font-size:.9em; }
  .comment { margin-top:6px; white-space: pre-wrap; }
  .mode { display:inline-block; padding:2px 8px; border-radius:999px; font-size:.85em; margin-left:8px; }
  .mode.edit { background:#fff5c2; border:1px solid #f0d76a; }
  .mode.new  { background:#eef3ff; border:1px solid #9db7ff; }
  .hint { color:#666; font-size:.9em; }
</style>
</head>
<body>
<div class="wrap">
  <h1>m5-4 掲示板（パスワード対応）</h1>
  <p class="hint">掲示板のテーマ：就活・勉強の進捗共有。荒らし防止のため投稿ごとにパスワードを設定してください。</p>

  <?php if ($msg !== '' && isset($messages[$msg])): ?>
    <?php $okSet = ['created','deleted','edit_ready','updated']; ?>
    <div class="msg <?= in_array($msg, $okSet, true) ? 'ok' : 'err' ?>"><?= $messages[$msg] ?></div>
  <?php endif; ?>

  <!-- ▼ 新規/編集 兼用フォーム -->
  <form action="<?= $actionUrl ?>" method="post" novalidate>
    <h2>
      投稿フォーム
      <?php if ($edit): ?>
        <span class="mode edit">編集モード #<?= (int)$edit['id'] ?></span>
      <?php else: ?>
        <span class="mode new">新規登録モード</span>
      <?php endif; ?>
    </h2>

    <!-- 判定用：編集対象番号（空なら新規） -->
    <label for="update_id">編集対象番号（空なら新規）</label>
    <input type="text" id="update_id" name="update_id" inputmode="numeric" pattern="\d+" value="<?= $edit ? (int)$edit['id'] : '' ?>" <?= $edit ? 'readonly' : '' ?>>

    <label for="name">名前（必須）</label>
    <input type="text" id="name" name="name" maxlength="64" value="<?= h($edit['name'] ?? '') ?>" required>

    <label for="comment">コメント（必須）</label>
    <textarea id="comment" name="comment" maxlength="2000" required><?= h($edit['comment'] ?? '') ?></textarea>

    <?php if ($edit): ?>
      <!-- 編集時：新しいパスワード（空なら変更しない） -->
      <label for="new_password">新しいパスワード（任意・空なら変更しない）</label>
      <input type="password" id="new_password" name="new_password" maxlength="128" placeholder="任意。未入力なら既存のまま">
    <?php else: ?>
      <!-- 新規時：パスワード必須 -->
      <label for="password">パスワード（必須・削除/編集時に必要）</label>
      <input type="password" id="password" name="password" maxlength="128" required>
    <?php endif; ?>

    <div class="actions">
      <button type="submit" class="btn"><?= $edit ? '更新する' : '投稿する' ?></button>
      <?php if ($edit): ?>
        <a class="btn sub" href="<?= $selfUrl ?>?clear=1">編集キャンセル</a>
      <?php endif; ?>
    </div>
  </form>
  <!-- ▲ 新規/編集 -->

  <!-- ▼ 削除フォーム（パスワード必須） -->
  <form action="<?= $actionUrl ?>" method="post">
    <h2>削除フォーム</h2>
    <label for="del_id">削除対象番号（id）</label>
    <input type="text" id="del_id" name="delete_id" inputmode="numeric" pattern="\d+">

    <label for="del_pw">パスワード（必須）</label>
    <input type="password" id="del_pw" name="password" maxlength="128" required>

    <div class="actions"><button type="submit" class="btn sub">削除</button></div>
  </form>
  <!-- ▲ 削除 -->

  <!-- ▼ 編集番号指定フォーム（パスワード必須） -->
  <form action="<?= $actionUrl ?>" method="post">
    <h2>編集番号指定フォーム</h2>
    <input type="hidden" name="action" value="edit_select">
    <label for="edit_id">編集対象番号（id）</label>
    <input type="text" id="edit_id" name="edit_id" inputmode="numeric" pattern="\d+">

    <label for="edit_pw">パスワード（必須）</label>
    <input type="password" id="edit_pw" name="password" maxlength="128" required>

    <div class="actions"><button type="submit" class="btn sub">編集</button></div>
  </form>
  <!-- ▲ 編集番号指定 -->

  <!-- ▼ 一覧 -->
  <section class="list">
    <h2 style="padding:16px 16px 0;">投稿一覧（id / 名前 / 日時）</h2>
    <?php if (!$rows): ?>
      <div class="item"><p>まだ投稿はありません。</p></div>
    <?php else: ?>
      <?php foreach ($rows as $r): ?>
        <article class="item">
          <div class="hdr">
            <div class="name"><?= h($r['name']) ?></div>
            <div class="meta">#<?= (int)$r['id'] ?> / <?= h((string)$r['created_at']) ?></div>
          </div>
          <div class="comment"><?= nl2br(h($r['comment'])) ?></div>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>
</div>
</body>
</html>