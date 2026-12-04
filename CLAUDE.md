# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## このリポジトリについて

Tutorial 13〜15 の教材として使う小さな Laravel 10 投稿アプリ（post-app）です。リポジトリには 2 種類の中身があります。

- **アプリのコード**（`app/`・`routes/`・`resources/views/`・`database/` など）: 投稿の一覧・詳細・作成・編集・削除、投稿へのリプライ（返信）と、Fortify による登録・ログイン
- **設計書**（Markdown と draw.io 図）: Tutorial 13 の演習成果物と、機能追加の設計書
  - `docs/<章番号>/` — 学習者が自分で作った設計書（例: `docs/13-8/`）。ここに追加・編集する
  - `docs/reply.md` — リプライ機能（Issue #1）の設計書
  - `answers/<章番号>/` — 教材の解答例。アプリとは無関係で、編集しない。Tutorial 14 以降の実装作業でも読む必要はない
  - ファイル名の先頭が題材を表す: `post-`＝この投稿アプリ、`cafe-`＝カフェのモバイルオーダー、`expense-`＝経費精算アプリ（13-8）、`register-`＝会員登録のテスト設計
  - `.drawio` を編集したら、対応する `.png` も書き出して揃える慣例

設計書・README・コミットメッセージは日本語で書かれています。

## Git 操作のルール

- 原則として `main` ブランチで直接作業し、`main` に直接コミットする。
- 作業用ブランチは新しく作成しない。
- push はユーザーが明示的に指示した場合のみ行う。
- コミット前には `git status` で変更内容を確認する。

## 変更するときの前提

- 今ある動き（一覧・編集・削除）を壊さない。
- 入力チェックのエラーメッセージは日本語にする。

## テストと報告

- アプリのコードを変更するときは、テストを書き、`./vendor/bin/sail artisan test` で実行する。
- テストが失敗した場合は、修正して再実行する。
- 最後にテストの結果を報告する。

## コマンド

すべて Laravel Sail（Docker）経由で実行します。DB は MySQL（ホスト名 `mysql`）なので、ホストの `php artisan` では DB に繋がりません。

```bash
./vendor/bin/sail up -d                         # 起動
./vendor/bin/sail artisan migrate --seed        # テーブル作成＋練習データ
./vendor/bin/sail artisan test                  # 全テスト
./vendor/bin/sail artisan test tests/Feature/ExampleTest.php
./vendor/bin/sail down                          # 停止
```

- テストは `phpunit.xml` により MySQL の `testing` データベースを使う（Sail の初期化スクリプトが作成する）。
- 初回起動直後の `migrate` で「Connection refused」が出たら MySQL の起動待ちなので、少し待って再実行。
- ビューは Vite のアセットを読み込んでいないため、画面確認に `npm run dev` は不要。

## アーキテクチャ

- **認証は Laravel Fortify**（`config/fortify.php`）。有効な機能は registration と resetPasswords のみ。ログイン・登録画面は `FortifyServiceProvider` で `resources/views/auth/*.blade.php` に割り当て、ユーザー作成ロジックは `app/Actions/Fortify/CreateNewUser.php`。ログイン後のリダイレクト先は `/posts`（`fortify.home` と `RouteServiceProvider::HOME`）。
- **ルート**: 投稿とリプライのルートは、すべて `routes/web.php` の `auth` ミドルウェアグループ内にある。`/posts/create` は `/posts/{post}` より前に定義する。バリデーションはコントローラ内の `$request->validate()` で行う（FormRequest は未使用）。`locale` は `en` で日本語の言語ファイルが無いため、日本語のエラーメッセージは `validate()` の第2引数で指定する。

  | メソッド | URL | ルート名 | 担当 |
  |:--|:--|:--|:--|
  | GET | `/posts` | `posts.index` | `PostController@index` |
  | GET | `/posts/create` | `posts.create` | `PostController@create` |
  | POST | `/posts` | `posts.store` | `PostController@store` |
  | GET | `/posts/{post}` | `posts.show` | `PostController@show` |
  | GET | `/posts/{post}/edit` | `posts.edit` | `PostController@edit` |
  | PUT | `/posts/{post}` | `posts.update` | `PostController@update` |
  | DELETE | `/posts/{post}` | `posts.destroy` | `PostController@destroy` |
  | POST | `/posts/{post}/replies` | `replies.store` | `ReplyController@store` |
  | DELETE | `/replies/{reply}` | `replies.destroy` | `ReplyController@destroy` |

- **投稿機能**は `PostController` が担当する。一覧（タイムライン）は新しい順（同じ秒のものは `id` の降順）で、各投稿に詳細画面への「返信」リンクとリプライの件数（`withCount('replies')`、0 件のときは数字なし）を表示する。編集・削除は一覧から行う。本文の上限は `Post::CONTENT_MAX_LENGTH`（140 字）。
  - 作成: 一覧のヘッダーの「投稿する」から作成画面（`resources/views/posts/create.blade.php`）を開き、保存すると一覧に戻る。タイトル・トピック・本文はすべて必須で、`user_id` はログイン中のユーザーから決める。日本語のエラーを出すため、入力欄に `required` 属性を付けない。作成画面と編集画面は CSS と残り字数のスクリプトが重複しているので、片方を直すときはもう片方も確認する。
- **リプライ機能**: 投稿の詳細画面（`resources/views/posts/show.blade.php`）で、投稿とリプライの一覧（古い順）を表示し、リプライを送る・自分のリプライを削除する。自分の投稿にもリプライできる。リプライの編集、リプライへのリプライ、通知は無い。
  - `Reply` モデル（`app/Models/Reply.php`）: リプライ 1 件。`post()`・`user()` を持ち、本文の上限は `Reply::CONTENT_MAX_LENGTH`（140 字）。投稿側は `Post::replies()` で取得する。
  - `ReplyController`: 保存（`store`）と削除（`destroy`）を担当し、終わると投稿の詳細画面に戻る。本文は必須で、改行を 1 字として数えるために CRLF を LF にそろえてから検証する。`user_id` はログイン中のユーザー、投稿は URL の `{post}` から決める。詳細画面の表示は `PostController@show`。
  - `ReplyPolicy`: リプライを書いた本人だけが `delete` できる。投稿者でも他人のリプライは削除できない。
- **認可は `PostPolicy` と `ReplyPolicy`**（`PostPolicy` は投稿者本人のみ update / delete 可、`ReplyPolicy` はリプライを書いた本人のみ delete 可）。`AuthServiceProvider::$policies` は空で、Laravel のポリシー自動検出で `Post`・`Reply` に紐づいている。コントローラでは `$this->authorize()`、ビューでは `@can` を使い、他人の投稿の編集 URL を直接開くと 403 になる。投稿の作成、投稿の詳細画面とリプライの送信は、ログインしていれば誰でもできる。
- **データモデル**: `User` 1—多 `Post` 多—1 `Category`、`Post` 1—多 `Reply` 多—1 `User`。`posts.user_id` はユーザー削除で cascade、`posts.category_id` は制約のみ。`replies.post_id` と `replies.user_id` は、投稿・ユーザーの削除で cascade。
- **シードデータ**（`DatabaseSeeder`）: カテゴリ 3 件、ユーザー 7 人、投稿 25 件（リプライは無い）。`usera@example.com` / `userb@example.com`（パスワード `password`）はそれぞれ 4 件の投稿を持つ。権限まわりの動作確認はこの 2 アカウントで行う。
