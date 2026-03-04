# TECHBASE 簡易掲示板（MySQL版）

## 概要
PHPとMySQLを使用して作成した掲示板アプリです。  
投稿の保存をCSVではなくデータベースで管理し、投稿・削除・編集機能を実装しました。

TECHBASEのプログラミング課題をベースに作成し、AIを壁打ち相手としてエラー原因を調べながら動作改善を行いました。

---

## 使用技術
- PHP
- MySQL
- HTML / CSS

---

## 機能
- 投稿機能
- 投稿一覧表示
- 削除機能（パスワード認証）
- 編集機能
- データベース保存

---

## データベース構造

```sql
CREATE TABLE tbtest (
 id INT AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(64) NOT NULL,
 comment TEXT NOT NULL,
 pass_hash VARCHAR(255),
 created_at DATETIME DEFAULT CURRENT_TIMESTAMP
);
