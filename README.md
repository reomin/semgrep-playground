# semgrep-playground

PHPで動く簡単なTODOアプリ（追加・完了切替・削除）。データは `data/todos.json` に保存します。

## 起動方法

```bash
php -S localhost:8000 index.php
```

ブラウザで http://localhost:8000 を開きます。

## メモ

- `data/todos.json` はローカル用なので `.gitignore` で除外しています（初回用の空ファイルは同梱）。

## Semgrep Supply Chain

このリポジトリには Supply Chain 検出用に `package.json` を置いてあります。

実行例:

```bash
semgrep ci --supply-chain
```

※ `semgrep ci` は通常、Semgrep App へ結果を送信するため `SEMGREP_APP_TOKEN` が必要です。
※ 既定ではgit管理されていない（untrackedな）ファイルは対象外になりやすいので、ローカルで試す場合は `git add package.json` するか、`--no-git-ignore` の利用も検討してください。