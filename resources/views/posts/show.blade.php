<!DOCTYPE html>
<html lang="ja">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ポスト / つぶやき投稿アプリ</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: -apple-system, BlinkMacSystemFont, "Hiragino Sans", "Noto Sans JP", sans-serif; background: #FFFFFF; color: #0F1419; font-feature-settings: "palt"; }
        a { text-decoration: none; color: inherit; }
        .col { max-width: 600px; margin: 0 auto; min-height: 100dvh; border-left: 1px solid #EFF1F4; border-right: 1px solid #EFF1F4; }
        .chrome { position: sticky; top: 0; z-index: 10; background: rgba(255, 255, 255, 0.85); backdrop-filter: blur(12px); border-bottom: 1px solid #EFF1F4; }
        .chrome-row { display: flex; align-items: center; padding: 0.6rem 1rem; }
        .brand { display: flex; align-items: center; gap: 0.5rem; font-weight: 800; font-size: 1.05rem; letter-spacing: -0.02em; }
        .brand .mark { width: 28px; height: 28px; border-radius: 38%; background: linear-gradient(135deg, #FFB03A, #FF7A59); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 0.9rem; font-weight: 800; flex-shrink: 0; }
        .page-title { padding: 0.55rem 1rem 0.7rem; font-weight: 800; font-size: 1.06rem; }
        .back { display: inline-block; padding: 0.8rem 1rem 0; color: #5B6570; font-size: 0.82rem; font-weight: 600; }
        .back:hover { color: #0F1419; text-decoration: underline; text-underline-offset: 3px; }
        .post, .reply { padding: 0.9rem 1rem; border-bottom: 1px solid #EFF1F4; }
        .post-head { display: flex; align-items: baseline; gap: 0.3rem; flex-wrap: wrap; }
        .post-head .name { font-weight: 700; font-size: 0.94rem; }
        .post-head .time { color: #5B6570; font-size: 0.82rem; font-variant-numeric: tabular-nums; }
        .post-head .time::before { content: "・"; margin-right: 0.05rem; color: #98A1A8; }
        .topic { margin-left: auto; border-radius: 999px; padding: 0.1rem 0.6rem; font-size: 0.7rem; font-weight: 700; background: #F0F1F3; color: #57606A; }
        .post-title { font-weight: 700; font-size: 0.96rem; margin: 0.28rem 0 0.06rem; }
        .post-text { font-size: 0.94rem; line-height: 1.7; overflow-wrap: anywhere; }
        .reply-text { white-space: pre-wrap; }
        form.reply-form { padding: 1rem; border-bottom: 1px solid #EFF1F4; }
        label { display: block; color: #5B6570; margin-bottom: 0.4rem; font-size: 0.8rem; font-weight: 700; }
        textarea { width: 100%; min-height: 90px; resize: vertical; padding: 0.72rem 0.85rem; border: 1px solid #D3D9DE; border-radius: 10px; font-size: 0.95rem; line-height: 1.7; font-family: inherit; background: #fff; color: #0F1419; }
        textarea:focus { outline: none; border-color: #0F1419; box-shadow: 0 0 0 3px rgba(232, 121, 43, 0.18); }
        .error { color: #D6402C; font-size: 0.83rem; margin-top: 0.3rem; }
        .btn-primary { display: block; margin: 0.7rem 0 0 auto; padding: 0.55rem 1.4rem; border: none; border-radius: 999px; background: #0F1419; color: #fff; font-size: 0.85rem; font-weight: 700; cursor: pointer; font-family: inherit; }
        .btn-primary:hover { background: #272C30; }
        .delete-btn { background: none; border: none; padding: 0; margin-top: 0.4rem; color: #5B6570; font-size: 0.8rem; font-weight: 600; cursor: pointer; font-family: inherit; }
        .delete-btn:hover { color: #D6402C; text-decoration: underline; text-underline-offset: 3px; }
        .back:focus-visible, .btn-primary:focus-visible, .delete-btn:focus-visible { outline: 2px solid #E8792B; outline-offset: 2px; }
        .empty { color: #5B6570; text-align: center; padding: 2.5rem 1rem; }
    </style>
</head>
<body>
    <div class="col">
        <header class="chrome">
            <div class="chrome-row">
                <a href="{{ route('posts.index') }}" class="brand"><span class="mark">つ</span>つぶやき投稿アプリ</a>
            </div>
            <div class="page-title">ポスト</div>
        </header>

        <main>
            <a href="{{ route('posts.index') }}" class="back">← タイムラインに戻る</a>

            <article class="post">
                <div class="post-head">
                    <span class="name">{{ $post->user->name }}</span>
                    <span class="time">{{ $post->created_at->format('n月j日 H:i') }}</span>
                    <span class="topic">{{ $post->category->name }}</span>
                </div>
                <p class="post-title">{{ $post->title }}</p>
                <p class="post-text">{{ $post->content }}</p>
            </article>

            <form class="reply-form" action="{{ route('replies.store', $post) }}" method="POST">
                @csrf
                <label for="content">リプライ</label>
                {{-- 空のときもサーバー側の日本語メッセージを出すため、required は付けない --}}
                <textarea id="content" name="content">{{ old('content') }}</textarea>
                @error('content')
                    <p class="error">{{ $message }}</p>
                @enderror
                <button type="submit" class="btn-primary">返信する</button>
            </form>

            @forelse ($replies as $reply)
                <article class="reply">
                    <div class="post-head">
                        <span class="name">{{ $reply->user->name }}</span>
                        <span class="time">{{ $reply->created_at->format('n月j日 H:i') }}</span>
                    </div>
                    <p class="post-text reply-text">{{ $reply->content }}</p>
                    @can('delete', $reply)
                        <form action="{{ route('replies.destroy', $reply) }}" method="POST">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="delete-btn">削除</button>
                        </form>
                    @endcan
                </article>
            @empty
                <p class="empty">まだリプライがありません。</p>
            @endforelse
        </main>
    </div>
</body>
</html>
