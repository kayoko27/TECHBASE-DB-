<?php
declare(strict_types=1);
mb_internal_encoding('UTF-8');
date_default_timezone_set('Asia/Tokyo');
session_start();

// DB接続情報（m5−4.php と同一）
const DSN  = 'mysql:dbname=mission5;host=localhost;charset=utf8mb4';
const USER = 'root';
const PASS = '';

function redirectWith(string $msg): never {
    $basePath = rtrim(dirname($_SERVER['SCRIPT_NAME'] ?? ''), '/');
    $candidates = ['m5-4.php', 'm5−4.php']; // ASCII hyphen, minus sign
    $target = null;
    foreach ($candidates as $f) {
        if (is_file(__DIR__ . '/' . $f)) { $target = $f; break; }
    }
    if ($target === null) { $target = 'm5-4.php'; }
    $to = $basePath . '/' . $target . '?msg=' . rawurlencode($msg);
    header('Location: ' . $to);
    exit;
}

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

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    redirectWith('invalid_create');
}

$action = $_POST['action'] ?? '';

// 編集対象選択（パスワード照合して編集モードへ）
if ($action === 'edit_select') {
    $editId = isset($_POST['edit_id']) ? (int)$_POST['edit_id'] : 0;
    $pw     = trim((string)($_POST['password'] ?? ''));

    if ($editId <= 0) {
        redirectWith('invalid_edit_id');
    }

    $stmt = $pdo->prepare('SELECT id, name, comment, pass_hash FROM tbtest WHERE id = ?');
    $stmt->execute([$editId]);
    $row = $stmt->fetch();
    if (!$row) {
        redirectWith('edit_not_found');
    }
    if (empty($row['pass_hash']) || !password_verify($pw, (string)$row['pass_hash'])) {
        redirectWith('auth_failed_edit');
    }

    // セッションに編集情報を保存（m5−4.php が参照）
    $_SESSION['edit'] = [
        'id'      => (int)$row['id'],
        'name'    => (string)$row['name'],
        'comment' => (string)$row['comment'],
    ];
    redirectWith('edit_ready');
}

// 更新 or 新規の分岐（update_id があれば更新）
$updateId   = isset($_POST['update_id']) && $_POST['update_id'] !== '' ? (int)$_POST['update_id'] : null;
$name       = trim((string)($_POST['name'] ?? ''));
$comment    = trim((string)($_POST['comment'] ?? ''));

if ($updateId !== null) {
    // 更新処理
    if ($name === '' || $comment === '') {
        redirectWith('invalid_update');
    }
    // セッションの編集対象と一致するか確認
    if (!isset($_SESSION['edit']['id']) || (int)$_SESSION['edit']['id'] !== $updateId) {
        redirectWith('invalid_update_id');
    }

    $newPw = trim((string)($_POST['new_password'] ?? ''));

    if ($newPw !== '') {
        $stmt = $pdo->prepare('UPDATE tbtest SET name = ?, comment = ?, pass_hash = ? WHERE id = ?');
        $stmt->execute([$name, $comment, password_hash($newPw, PASSWORD_DEFAULT), $updateId]);
    } else {
        $stmt = $pdo->prepare('UPDATE tbtest SET name = ?, comment = ? WHERE id = ?');
        $stmt->execute([$name, $comment, $updateId]);
    }

    unset($_SESSION['edit']);
    redirectWith('updated');
}

// 削除処理
if (isset($_POST['delete_id'])) {
    $delId = (int)$_POST['delete_id'];
    $pw    = trim((string)($_POST['password'] ?? ''));

    if ($delId <= 0) {
        redirectWith('invalid_id');
    }

    $stmt = $pdo->prepare('SELECT id, pass_hash FROM tbtest WHERE id = ?');
    $stmt->execute([$delId]);
    $row = $stmt->fetch();
    if (!$row) {
        redirectWith('not_found');
    }
    if (empty($row['pass_hash']) || !password_verify($pw, (string)$row['pass_hash'])) {
        redirectWith('auth_failed_del');
    }

    $pdo->prepare('DELETE FROM tbtest WHERE id = ?')->execute([$delId]);
    redirectWith('deleted');
}

// 新規作成
$pw = trim((string)($_POST['password'] ?? ''));
if ($name === '' || $comment === '' || $pw === '') {
    redirectWith('invalid_create');
}

$stmt = $pdo->prepare('INSERT INTO tbtest (name, comment, pass_hash) VALUES (?, ?, ?)');
$stmt->execute([$name, $comment, password_hash($pw, PASSWORD_DEFAULT)]);

redirectWith('created');
