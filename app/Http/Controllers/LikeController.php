<?php

namespace App\Http\Controllers;

use App\Models\Post;
use Illuminate\Http\Request;

class LikeController extends Controller
{
    public function store(Request $request, Post $post)
    {
        // 二重に送られても1件のままにする
        $post->likes()->firstOrCreate(['user_id' => $request->user()->id]);

        return $this->backToTimeline($post);
    }

    public function destroy(Request $request, Post $post)
    {
        // 消すのはログイン中のユーザーのいいねだけ
        $post->likes()->where('user_id', $request->user()->id)->delete();

        return $this->backToTimeline($post);
    }

    private function backToTimeline(Post $post)
    {
        // 一覧の先頭ではなく、押したポストの位置に戻る
        return redirect()->route('posts.index')->withFragment('post-'.$post->id);
    }
}
