<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Like;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class LikeTest extends TestCase
{
    use RefreshDatabase;

    public function test_タイムラインの各ポストにいいねのボタンと数が出る(): void
    {
        $liked = $this->createPost();
        $this->createLike($liked);
        $this->createLike($liked);
        $empty = $this->createPost();

        $this->actingAs($empty->user)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSee('action="'.route('likes.store', $liked).'"', false)
            ->assertSee('action="'.route('likes.store', $empty).'"', false)
            ->assertSee($this->button(false, 2), false)
            ->assertSee($this->button(false, 0), false);
    }

    public function test_いいねすると数が1つ増えて押した状態になる(): void
    {
        $post = $this->createPost();
        $this->createLike($post);
        $user = User::factory()->create();

        // 入力値の user_id は使われない
        $this->like($user, $post, ['user_id' => $post->user_id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index').'#post-'.$post->id);

        $this->assertDatabaseCount('likes', 2);
        $this->assertDatabaseHas('likes', ['post_id' => $post->id, 'user_id' => $user->id]);
        $this->assertDatabaseMissing('likes', ['post_id' => $post->id, 'user_id' => $post->user_id]);
        $this->get(route('posts.index'))
            ->assertSee($this->button(true, 2), false)
            ->assertDontSee($this->button(false, 1), false);
    }

    public function test_もう一度押すと数が1つ減って押していない状態に戻る(): void
    {
        $post = $this->createPost();
        $others = $this->createLike($post);
        $mine = $this->createLike($post);

        $this->unlike($mine->user, $post)
            ->assertRedirect(route('posts.index').'#post-'.$post->id);

        $this->assertModelMissing($mine);
        $this->assertModelExists($others);
        $this->get(route('posts.index'))
            ->assertSee($this->button(false, 1), false)
            ->assertDontSee($this->button(true, 2), false);
    }

    public function test_別のアカウントには押していない状態で数だけが増えて見える(): void
    {
        $post = $this->createPost();

        $this->like(User::factory()->create(), $post);

        $this->actingAs(User::factory()->create())
            ->get(route('posts.index'))
            ->assertSee($this->button(false, 1), false)
            ->assertSee('action="'.route('likes.store', $post).'"', false)
            ->assertDontSee('class="like liked"', false);
    }

    public function test_同じポストに2回いいねを送っても1件のままになる(): void
    {
        $post = $this->createPost();
        $user = User::factory()->create();

        $this->like($user, $post);
        $this->like($user, $post)->assertRedirect(route('posts.index').'#post-'.$post->id);

        $this->assertDatabaseCount('likes', 1);
    }

    public function test_いいねして取り消しても編集済みは出ない(): void
    {
        $post = $this->createPost();
        $user = User::factory()->create();
        $this->travel(1)->minutes();

        $this->like($user, $post);
        $this->assertDatabaseCount('likes', 1);
        $this->get(route('posts.index'))->assertDontSee('編集済み');

        $this->unlike($user, $post);
        $this->assertDatabaseCount('likes', 0);
        $this->get(route('posts.index'))->assertDontSee('編集済み');
    }

    public function test_いいねがあるポストを削除するといいねも消える(): void
    {
        $post = $this->createPost();
        $like = $this->createLike($post);
        $kept = $this->createLike($this->createPost());

        $this->actingAs($post->user)
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertModelMissing($like);
        $this->assertModelExists($kept);
    }

    public function test_未ログインはログイン画面に移動しデータは変わらない(): void
    {
        $post = $this->createPost();
        $like = $this->createLike($post);

        $this->post(route('likes.store', $post))->assertRedirect(route('login'));
        $this->delete(route('likes.destroy', $post))->assertRedirect(route('login'));

        $this->assertDatabaseCount('likes', 1);
        $this->assertModelExists($like);
    }

    public function test_存在しないポストは404になる(): void
    {
        $this->actingAs(User::factory()->create());

        $this->post('/posts/999999/like')->assertNotFound();
        $this->delete('/posts/999999/like')->assertNotFound();

        $this->assertDatabaseCount('likes', 0);
    }

    private function createPost(array $attributes = []): Post
    {
        return Post::forceCreate($attributes + [
            'user_id' => User::factory()->create()->id,
            'category_id' => Category::firstOrCreate(['name' => '雑記'])->id,
            'title' => 'タイトル',
            'content' => '本文',
        ]);
    }

    private function createLike(Post $post, array $attributes = []): Like
    {
        return Like::forceCreate($attributes + [
            'post_id' => $post->id,
            'user_id' => User::factory()->create()->id,
        ]);
    }

    private function like(User $user, Post $post, array $input = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('posts.index'))
            ->post(route('likes.store', $post), $input);
    }

    private function unlike(User $user, Post $post): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('posts.index'))
            ->delete(route('likes.destroy', $post));
    }

    private function button(bool $liked, int $count): string
    {
        return sprintf(
            '<button type="submit" class="like%s" aria-label="いいね" aria-pressed="%s">%s %d</button>',
            $liked ? ' liked' : '',
            $liked ? 'true' : 'false',
            $liked ? '♥' : '♡',
            $count,
        );
    }
}
