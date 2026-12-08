<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class PostEditedMarkTest extends TestCase
{
    use RefreshDatabase;

    private const MARK = '<span class="edited">編集済み</span>';

    public function test_一度も編集していないポストには編集済みが出ない(): void
    {
        $post = $this->createPost();

        $this->actingAs($post->user)
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSee($post->title)
            ->assertDontSee('編集済み');
    }

    public function test_自分のポストを編集して保存すると、そのポストだけに編集済みが出る(): void
    {
        $post = $this->createPost(['title' => '編集するポスト']);
        $this->createPost(['title' => '編集しないポスト', 'user_id' => $post->user_id]);
        $this->travel(1)->minutes();

        $this->updatePost($post, ['content' => '直した本文'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->assertSame('直した本文', $post->fresh()->content);

        $response = $this->get(route('posts.index'))
            // 新しい順なので、編集していないポストが先に並ぶ
            ->assertSeeInOrder(['編集しないポスト', self::MARK, '編集するポスト'], false);

        $this->assertSame(1, substr_count($response->getContent(), self::MARK));
    }

    public function test_何も変えずに保存したポストには編集済みが出ない(): void
    {
        $post = $this->createPost();
        $this->travel(1)->minutes();

        $this->updatePost($post)
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->get(route('posts.index'))->assertDontSee('編集済み');
    }

    public function test_リプライが付いただけのポストには編集済みが出ない(): void
    {
        $post = $this->createPost();
        $this->travel(1)->minutes();

        $this->actingAs($post->user)
            ->from(route('posts.show', $post))
            ->post(route('replies.store', $post), ['content' => '返信の本文'])
            ->assertSessionHasNoErrors();

        $this->assertSame(1, $post->replies()->count());

        $this->get(route('posts.index'))->assertDontSee('編集済み');
    }

    private function createPost(array $attributes = []): Post
    {
        return Post::forceCreate($attributes + [
            'user_id' => $attributes['user_id'] ?? User::factory()->create()->id,
            'category_id' => Category::firstOrCreate(['name' => '雑記'])->id,
            'title' => 'タイトル',
            'content' => '元の本文',
        ]);
    }

    private function updatePost(Post $post, array $input = []): TestResponse
    {
        return $this->actingAs($post->user)
            ->from(route('posts.edit', $post))
            ->put(route('posts.update', $post), $input + [
                'title' => $post->title,
                'category_id' => $post->category_id,
                'content' => $post->content,
            ]);
    }
}
