<?php

namespace App\Http\Controllers;

use App\Models\Category;
use App\Models\Post;
use Illuminate\Http\Request;

class PostController extends Controller
{
    public function index()
    {
        // 新しい順。同じ秒に作られたものは後から登録した方を先にする
        $posts = Post::with(['user', 'category'])
            ->withCount(['replies', 'likes'])
            // ログイン中のユーザーがいいねしているか
            ->withExists(['likes as liked' => fn ($query) => $query->where('user_id', auth()->id())])
            ->latest()
            ->orderByDesc('id')
            ->get();

        return view('posts.index', compact('posts'));
    }

    public function create()
    {
        $categories = Category::orderBy('id')->get();

        return view('posts.create', compact('categories'));
    }

    public function store(Request $request)
    {
        // 編集と同じく、改行を1字として数えるために LF にそろえる
        if (is_string($request->input('content'))) {
            $request->merge(['content' => str_replace("\r\n", "\n", $request->input('content'))]);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:'.Post::CONTENT_MAX_LENGTH,
            // 配列や「1abc」は exists を通ったり例外になったりするので、integer で先に打ち切る
            'category_id' => 'bail|required|integer|exists:categories,id',
        ], [
            'title.required' => 'タイトルを入力してください',
            'title.string' => 'タイトルは文字列で入力してください',
            'title.max' => 'タイトルを255文字以内で入力してください',
            'category_id.required' => 'トピックを選択してください',
            'category_id.integer' => '選択されたトピックは存在しません',
            'category_id.exists' => '選択されたトピックは存在しません',
            'content.required' => '本文を入力してください',
            'content.string' => '本文は文字列で入力してください',
            'content.max' => '本文を'.Post::CONTENT_MAX_LENGTH.'文字以内で入力してください',
        ]);

        // 投稿者はログイン中のユーザー（入力値は使わない）
        $request->user()->posts()->create($validated);

        return redirect()->route('posts.index');
    }

    public function show(Post $post)
    {
        $post->load(['user', 'category']);

        // 古い順。同じ秒に送られたものは登録順にする
        $replies = $post->replies()->with('user')->oldest()->orderBy('id')->get();

        return view('posts.show', compact('post', 'replies'));
    }

    public function edit(Post $post)
    {
        $this->authorize('update', $post);

        $categories = Category::orderBy('id')->get();

        return view('posts.edit', compact('post', 'categories'));
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);

        // ブラウザは改行を CRLF で送るので、改行を1字として数えるために LF にそろえる
        if (is_string($request->input('content'))) {
            $request->merge(['content' => str_replace("\r\n", "\n", $request->input('content'))]);
        }

        $validated = $request->validate([
            'title' => 'required|string|max:255',
            'content' => 'required|string|max:'.Post::CONTENT_MAX_LENGTH,
            'category_id' => 'required|exists:categories,id',
        ], [
            'content.max' => '本文を'.Post::CONTENT_MAX_LENGTH.'文字以内で入力してください',
        ]);

        $post->update($validated);

        return redirect()->route('posts.index');
    }

    public function destroy(Post $post)
    {
        $this->authorize('delete', $post);

        $post->delete();

        return redirect()->route('posts.index');
    }
}
