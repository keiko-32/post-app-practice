## README 
社員が経費を申請できる経費精算アプリです。このフォルダに設計書一式をまとめています。


|成果物	|ファイル名	|
|-----|-----|
|API設計書	|expense-api.md|
|権限マトリクス|	expense-permission-matrix.md|
|ER図	|expense-er.drawio・expense-er.png|
|テーブル定義書|	expense-table.md|
|CRUD表|	expense-crud.md|
|シーケンス図（1本）|	expense-sequence.drawio・expense-sequence.png|
|状態遷移図と遷移表	|expense-state.drawio・expense-state.png・expense-state-table.md|
|例外一覧|	expense-exceptions.md|
|テスト設計書	|expense-test.md|
|AIに読ませて確かめた記録	|expense-ai-check.md|


- AIチェックで確認事項リストに追加した項目：3件
- なお`register-` で始まる2つのファイルはTutorial 13-8-1で作成した新規登録のテスト設計書です。


# post-app

投稿を一覧・作成・編集・削除できる、小さな Laravel アプリです。Tutorial 13 から 15 まで、このアプリ 1 本を題材に設計・実装・仕組み化を進めます。

## できること

- ユーザー登録・ログイン・ログアウト
- 投稿の一覧表示（投稿者の名前とカテゴリつき）
- 投稿の作成（タイトル・トピック・本文。タイムラインの「投稿する」から作成画面を開きます）
- 投稿の編集（タイトル・カテゴリ・本文）と削除
- 自分の投稿だけを編集・削除（他人の投稿は編集・削除ボタンが出ず、URL を直接開くと 403 になります）

## フォルダについて

`answers/` は Tutorial 13 の答え合わせ用で、アプリのコードとは関係ありません。設計書の解答例が入っているだけなので、アプリの動きには影響しません。詳しくは `answers/README.md` を見てください。

自分で作る設計書は `docs/` に置きます（Tutorial 13 の中で作ります）。

## 使用技術

| 項目 | 内容 |
|:-----|:-----|
| フレームワーク | Laravel 10 |
| 言語 | PHP |
| データベース | MySQL |
| 実行環境 | Laravel Sail（Docker） |
| 認証 | Laravel Fortify |

PHP と MySQL のバージョンは Sail のコンテナが決めます。手元で確かめるときは `./vendor/bin/sail php -v` と `./vendor/bin/sail mysql --version` を実行してください。

## セットアップ

Docker Desktop（または Docker Engine）を起動してから実行してください。Windows の方は WSL（Ubuntu）のターミナルで実行します。

```bash
# パッケージをインストールする
docker run --rm \
    -u "$(id -u):$(id -g)" \
    -v "$(pwd):/var/www/html" \
    -w /var/www/html \
    laravelsail/php82-composer:latest \
    composer install

# 環境ファイルを作る
cp .env.example .env

# Sail を起動する
./vendor/bin/sail up -d

# アプリケーションキーを作る
./vendor/bin/sail artisan key:generate

# テーブルを作り、練習用データを入れる
./vendor/bin/sail artisan migrate --seed
```

ブラウザで `http://localhost` を開くと、トップページが表示されます。

初回起動時は `migrate` で「Connection refused」が出ることがあります。MySQL の起動が終わっていないだけなので、少し待ってからもう一度実行してください。

## 練習用のアカウント

`migrate --seed` で、カテゴリ 3 件（お知らせ・技術メモ・雑記）と、次の 2 人、それぞれの投稿 2 件（計 4 件）が入ります。

| メールアドレス | パスワード | 投稿 |
|:---------------|:-----------|:-----|
| `usera@example.com` | `password` | `/posts/1`・`/posts/2` |
| `userb@example.com` | `password` | `/posts/3`・`/posts/4` |

本物の値は入っていません。すべて練習用のダミーです。

## テスト

```bash
./vendor/bin/sail artisan test
```

## 停止

```bash
./vendor/bin/sail down
```

このリポジトリは Tutorial 14 でも使います

## 設計のメモ

リプライ機能を、なぜそう作ったかのメモです。元になった設計書は `docs/reply.md` です。

### 作らないと決めたもの

- リプライの編集、リプライへのリプライ、通知、入力中の残り字数の表示は、今回の対象外にした
- ポストの詳細画面には、ポストの「編集」「削除」を置かない。今までどおりタイムラインから行う（編集・削除の動きを変えないため）
- リプライの送信・削除が成功したときのメッセージは出さない。成功したことは、詳細画面に戻って一覧が変わることで分かる
- `posts`・`users`・`categories` テーブルの列は増やさない。増えるのは `replies` テーブルだけ

### 選ばなかった作り方

- 投稿の作成フォームは、A 案（タイムライン上部に常時表示する）を採用せず、B 案（専用の作成画面 `/posts/create`）を選んだ。理由は、利用者の見やすさ・使いやすさを優先したこと
- エラーメッセージは、言語ファイルに頼らない。日本語の言語ファイルが無いので、`validate()` の第2引数で指定する

### 知らずに変えると壊れる決めごと

- 本文の字数は、ポストの本文と同じ数え方にする。前後の空白を除き、改行は 1 字として数える。検証の前に CRLF を LF にそろえているので、この処理を外すと、改行を含む 140 字ちょうどの本文がエラーになる
- リプライは、書いた本人だけが削除できる。ポストの投稿者でも、他人のリプライは削除できない（403）。「削除」ボタンを出すかどうかと、削除のリクエストを受けるかどうかの両方で守っている
- `user_id` はログイン中のユーザー、`post_id` は URL のポストから決める。入力値は使わない
- `replies.post_id` と `replies.user_id` の外部キーは、ポストやユーザーを削除すると一緒に消える設定（CASCADE）にしている。外すと、リプライがあるポストやユーザーを削除できなくなる
- タイムラインの操作欄は、もともと本人のポストにだけ出していた。「返信」リンクは他人のポストにも出すが、「編集」「削除」は本人のポストだけのまま
- リプライのルートは、すべて `auth` ミドルウェアグループの中に置く。ログインしていないと、表示・送信・削除のどれもできない

### 設計書のありか

- 設計書: `docs/reply.md`。受け入れ条件（AC-01〜AC-11）、テーブル、画面、入力チェックとメッセージ、テスト観点（T-01〜T-17）が入っている。実装した時点の記録で、そのあとは更新していない
- 元の Issue: [#1 ポストにリプライ（返信）できるようにする](https://github.com/keiko-32/post-app-practice/issues/1)
- テスト: `tests/Feature/ReplyTest.php`。設計書のテスト観点（T-xx）と対応している
- 今の仕様は、設計書ではなく `CLAUDE.md` とコードで確認する（設計書は更新していないため）
