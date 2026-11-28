<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\Reply;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * docs/reply.md のテスト観点（T-01〜T-16）に対応する
 */
class ReplyTest extends TestCase
{
    use RefreshDatabase;

    public function test_t01_詳細画面に対象のポストとそのリプライだけが表示される(): void
    {
        $post = $this->createPost(['title' => '対象のタイトル', 'content' => '対象の本文']);
        $reply = $this->createReply($post, ['content' => '対象へのリプライ']);
        $this->createReply($this->createPost(), ['content' => '別のポストへのリプライ']);

        $this->actingAs(User::factory()->create())
            ->get(route('posts.show', $post))
            ->assertOk()
            ->assertSee([
                $post->user->name,
                $post->created_at->format('n月j日 H:i'),
                $post->category->name,
                '対象のタイトル',
                '対象の本文',
                $reply->user->name,
                '対象へのリプライ',
            ])
            ->assertSee('href="'.route('posts.index').'" class="back"', false)
            ->assertDontSee('別のポストへのリプライ')
            ->assertDontSee('まだリプライがありません。')
            ->assertDontSee(route('posts.edit', $post));
    }

    public function test_t01_リプライがないときは案内が表示される(): void
    {
        $post = $this->createPost();

        $this->actingAs($post->user)
            ->get(route('posts.show', $post))
            ->assertSee('まだリプライがありません。');
    }

    public function test_t02_リプライは古い順に並ぶ(): void
    {
        $post = $this->createPost();
        $this->createReply($post, ['content' => '二番目', 'created_at' => now()->subHours(2)]);
        $this->createReply($post, ['content' => '三番目', 'created_at' => now()->subHour()]);
        $this->createReply($post, ['content' => '一番目', 'created_at' => now()->subHours(3)]);

        $this->actingAs($post->user)
            ->get(route('posts.show', $post))
            ->assertSeeInOrder(['一番目', '二番目', '三番目']);
    }

    public function test_t03_送信すると保存されて詳細画面の一覧に出る(): void
    {
        $post = $this->createPost();
        $other = $this->createPost();
        $user = User::factory()->create();

        // 入力値の user_id と post_id は使われない
        $this->sendReply($user, $post, '返信です', ['user_id' => $post->user_id, 'post_id' => $other->id])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.show', $post));

        $this->assertDatabaseCount('replies', 1);
        $this->assertDatabaseHas('replies', [
            'post_id' => $post->id,
            'user_id' => $user->id,
            'content' => '返信です',
        ]);
        $this->get(route('posts.show', $post))->assertSee('返信です');
    }

    public function test_t04_自分のポストにもリプライできる(): void
    {
        $post = $this->createPost();

        $this->sendReply($post->user, $post, '自分への返信')
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('replies', ['post_id' => $post->id, 'user_id' => $post->user_id]);
    }

    /**
     * @dataProvider blankContents
     */
    public function test_t05_空の本文はエラーになり保存されない(string $content): void
    {
        $post = $this->createPost();

        $this->sendReply($post->user, $post, $content)
            ->assertRedirect(route('posts.show', $post))
            ->assertSessionHasErrors(['content' => '本文を入力してください']);

        $this->assertDatabaseCount('replies', 0);
    }

    public static function blankContents(): array
    {
        return [
            '空' => [''],
            '半角空白だけ' => ['   '],
            '全角空白だけ' => ['　　'],
            '改行だけ' => ["\r\n\r\n"],
        ];
    }

    public function test_t06_140字は保存される(): void
    {
        $post = $this->createPost();
        $content = str_repeat('あ', 140);

        $this->sendReply($post->user, $post, $content)
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('replies', ['content' => $content]);
    }

    public function test_t06_141字はエラーになり入力内容が残る(): void
    {
        $post = $this->createPost();
        $content = str_repeat('あ', 141);

        $this->followingRedirects();
        $this->sendReply($post->user, $post, $content)
            ->assertOk()
            ->assertSee('本文を140文字以内で入力してください')
            ->assertSee('>'.$content.'</textarea>', false);

        $this->assertDatabaseCount('replies', 0);
    }

    public function test_t07_改行は1字として数える(): void
    {
        $post = $this->createPost();
        $line = str_repeat('あ', 69);

        // 69字 + 改行 + 70字 = 140字（ブラウザと同じく改行は CRLF で送る）
        $this->sendReply($post->user, $post, $line."\r\n".$line.'あ')
            ->assertSessionHasNoErrors();

        $this->assertSame($line."\n".$line.'あ', Reply::sole()->content);
    }

    public function test_t08_自分のリプライは削除できて詳細画面に戻る(): void
    {
        $post = $this->createPost();
        $reply = $this->createReply($post);

        $this->actingAs($reply->user)
            ->delete(route('replies.destroy', $reply))
            ->assertRedirect(route('posts.show', $post));

        $this->assertModelMissing($reply);
        $this->assertModelExists($post);
    }

    public function test_t09_他人のリプライは削除できない(): void
    {
        $reply = $this->createReply($this->createPost());

        $this->actingAs(User::factory()->create())
            ->delete(route('replies.destroy', $reply))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }

    public function test_t09_ポストの投稿者でも他人のリプライは削除できない(): void
    {
        $post = $this->createPost();
        $reply = $this->createReply($post);

        $this->actingAs($post->user)
            ->delete(route('replies.destroy', $reply))
            ->assertForbidden();

        $this->assertModelExists($reply);
    }

    public function test_t10_削除は自分のリプライにだけ表示される(): void
    {
        $post = $this->createPost();
        $mine = $this->createReply($post);
        $others = $this->createReply($post);

        $this->actingAs($mine->user)
            ->get(route('posts.show', $post))
            ->assertSee('action="'.route('replies.destroy', $mine).'"', false)
            ->assertDontSee('action="'.route('replies.destroy', $others).'"', false);
    }

    public function test_t11_未ログインはログイン画面に移動しデータは変わらない(): void
    {
        $post = $this->createPost();
        $reply = $this->createReply($post);

        $this->get(route('posts.show', $post))->assertRedirect(route('login'));
        $this->post(route('replies.store', $post), ['content' => '返信'])->assertRedirect(route('login'));
        $this->delete(route('replies.destroy', $reply))->assertRedirect(route('login'));

        $this->assertDatabaseCount('replies', 1);
        $this->assertModelExists($reply);
    }

    public function test_t12_存在しないポストは404になる(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/posts/999999')->assertNotFound();
        $this->post('/posts/999999/replies', ['content' => '返信'])->assertNotFound();

        $this->assertDatabaseCount('replies', 0);
    }

    public function test_t13_自分と他人のポストの両方に詳細画面へのリンクがある(): void
    {
        $mine = $this->createPost();
        $others = $this->createPost();

        $this->actingAs($mine->user)
            ->get(route('posts.index'))
            ->assertSee('<a href="'.route('posts.show', $mine).'">返信', false)
            ->assertSee('<a href="'.route('posts.show', $others).'">返信', false);
    }

    public function test_t14_リプライの件数が表示され0件のときは数字が出ない(): void
    {
        $replied = $this->createPost();
        $this->createReply($replied);
        $this->createReply($replied);
        $empty = $this->createPost();

        $this->actingAs($replied->user)
            ->get(route('posts.index'))
            ->assertSee('<a href="'.route('posts.show', $replied).'">返信 2</a>', false)
            ->assertSee('<a href="'.route('posts.show', $empty).'">返信</a>', false);
    }

    public function test_t15_リプライがあるポストを削除するとリプライも消える(): void
    {
        $post = $this->createPost();
        $reply = $this->createReply($post);
        $kept = $this->createReply($this->createPost());

        $this->actingAs($post->user)
            ->delete(route('posts.destroy', $post))
            ->assertRedirect(route('posts.index'));

        $this->assertModelMissing($post);
        $this->assertModelMissing($reply);
        $this->assertModelExists($kept);
    }

    public function test_t15_ユーザーを削除するとそのリプライも消える(): void
    {
        $post = $this->createPost();
        $reply = $this->createReply($post);
        $kept = $this->createReply($post);

        $reply->user->delete();

        $this->assertModelMissing($reply);
        $this->assertModelExists($kept);
    }

    public function test_t16_一覧は新しい順で編集と削除は本人のポストにだけ表示される(): void
    {
        $old = $this->createPost(['title' => '古いポスト', 'created_at' => now()->subHour()]);
        $new = $this->createPost(['title' => '新しいポスト']);

        $this->actingAs($old->user)
            ->get(route('posts.index'))
            ->assertSeeInOrder(['新しいポスト', '古いポスト'])
            ->assertSee('href="'.route('posts.edit', $old).'"', false)
            ->assertSee('action="'.route('posts.destroy', $old).'"', false)
            ->assertDontSee('href="'.route('posts.edit', $new).'"', false)
            ->assertDontSee('action="'.route('posts.destroy', $new).'"', false);
    }

    public function test_t16_他人のポストは編集も削除もできない(): void
    {
        $post = $this->createPost();
        $this->actingAs(User::factory()->create());

        $this->get(route('posts.edit', $post))->assertForbidden();
        $this->put(route('posts.update', $post), [
            'title' => '変更',
            'category_id' => $post->category_id,
            'content' => '変更',
        ])->assertForbidden();
        $this->delete(route('posts.destroy', $post))->assertForbidden();

        $this->assertSame('本文', $post->fresh()->content);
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

    private function createReply(Post $post, array $attributes = []): Reply
    {
        return Reply::forceCreate($attributes + [
            'post_id' => $post->id,
            'user_id' => User::factory()->create()->id,
            'content' => 'リプライ',
        ]);
    }

    private function sendReply(User $user, Post $post, string $content, array $extra = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('posts.show', $post))
            ->post(route('replies.store', $post), $extra + ['content' => $content]);
    }
}
