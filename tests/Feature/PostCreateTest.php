<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Post;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * ポストの作成（Issue #3）
 */
class PostCreateTest extends TestCase
{
    use RefreshDatabase;

    public function test_タイムラインに作成画面へのリンクがある(): void
    {
        $this->actingAs(User::factory()->create())
            ->get(route('posts.index'))
            ->assertOk()
            ->assertSee('<a href="'.route('posts.create').'" class="new-post">投稿する</a>', false)
            ->assertSee('まだポストがありません。');
    }

    public function test_作成画面は未選択の状態で全トピックを選べる(): void
    {
        $notice = Category::create(['name' => 'お知らせ']);
        $etc = $this->category();

        $this->actingAs(User::factory()->create())
            ->get(route('posts.create'))
            ->assertOk()
            ->assertSee('action="'.route('posts.store').'" method="POST"', false)
            ->assertSeeInOrder([
                '<option value="">選択してください</option>',
                '<option value="'.$notice->id.'" >お知らせ</option>',
                '<option value="'.$etc->id.'" >雑記</option>',
            ], false)
            ->assertSee('data-max="140"', false)
            ->assertSee('href="'.route('posts.index').'" class="btn btn-secondary">キャンセル</a>', false);
    }

    public function test_エラー後の作成画面にメッセージと入力内容が残る(): void
    {
        $category = $this->category();
        $content = str_repeat('あ', 141);

        $this->followingRedirects();
        $this->sendPost(User::factory()->create(), [
            'title' => '残るタイトル',
            'category_id' => $category->id,
            'content' => $content,
        ])
            ->assertOk()
            ->assertSee('<p class="error">本文を140文字以内で入力してください</p>', false)
            ->assertSee('value="残るタイトル"', false)
            ->assertSee('<option value="'.$category->id.'" selected>雑記</option>', false)
            ->assertSee('>'.$content.'</textarea>', false);
    }

    public function test_すべて未入力だと各項目のエラーが作成画面に表示される(): void
    {
        $this->followingRedirects();
        $this->sendPost(User::factory()->create(), ['title' => '', 'category_id' => '', 'content' => ''])
            ->assertOk()
            ->assertSeeInOrder([
                'タイトルを入力してください',
                'トピックを選択してください',
                '本文を入力してください',
            ]);
    }

    public function test_未ログインで作成画面を開くとログイン画面に移動する(): void
    {
        $this->get(route('posts.create'))->assertRedirect(route('login'));
    }

    public function test_送信すると保存されてタイムラインに投稿者名つきで表示される(): void
    {
        $user = User::factory()->create();
        $category = $this->category();

        $this->sendPost($user, ['title' => '新規タイトル', 'category_id' => $category->id, 'content' => '新規の本文'])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('posts.index'));

        $this->assertDatabaseCount('posts', 1);
        $this->assertDatabaseHas('posts', [
            'user_id' => $user->id,
            'category_id' => $category->id,
            'title' => '新規タイトル',
            'content' => '新規の本文',
        ]);
        $this->get(route('posts.index'))->assertSee([$user->name, '新規タイトル', '新規の本文']);
    }

    public function test_同じ秒に作られても新しいポストが先頭に表示される(): void
    {
        $this->freezeSecond();
        $this->createPost(['title' => '先にあったポスト']);

        $this->sendPost(User::factory()->create(), ['title' => '後から作ったポスト']);

        $this->get(route('posts.index'))->assertSeeInOrder(['後から作ったポスト', '先にあったポスト']);
    }

    /**
     * @dataProvider blankInputs
     */
    public function test_未入力はエラーになり保存されない(string $field, string $value, string $message): void
    {
        $this->sendPost(User::factory()->create(), [$field => $value])
            ->assertRedirect(route('posts.create'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('posts', 0);
    }

    public static function blankInputs(): array
    {
        return [
            'タイトルが空' => ['title', '', 'タイトルを入力してください'],
            'タイトルが空白だけ' => ['title', ' 　 ', 'タイトルを入力してください'],
            'トピックが未選択' => ['category_id', '', 'トピックを選択してください'],
            '本文が空' => ['content', '', '本文を入力してください'],
            '本文が空白と改行だけ' => ['content', " \r\n　\r\n", '本文を入力してください'],
        ];
    }

    public function test_タイトル255字と本文140字は保存される(): void
    {
        $title = str_repeat('あ', 255);
        $content = str_repeat('い', 140);

        $this->sendPost(User::factory()->create(), ['title' => $title, 'content' => $content])
            ->assertSessionHasNoErrors();

        $this->assertDatabaseHas('posts', ['title' => $title, 'content' => $content]);
    }

    /**
     * @dataProvider tooLongInputs
     */
    public function test_字数を超えるとエラーになり保存されない(string $field, int $length, string $message): void
    {
        $this->sendPost(User::factory()->create(), [$field => str_repeat('あ', $length)])
            ->assertRedirect(route('posts.create'))
            ->assertSessionHasErrors([$field => $message]);

        $this->assertDatabaseCount('posts', 0);
    }

    public static function tooLongInputs(): array
    {
        return [
            'タイトル256字' => ['title', 256, 'タイトルを255文字以内で入力してください'],
            '本文141字' => ['content', 141, '本文を140文字以内で入力してください'],
        ];
    }

    public function test_改行は1字として数える(): void
    {
        $line = str_repeat('あ', 69);

        // 69字 + 改行 + 70字 = 140字（ブラウザと同じく改行は CRLF で送る）
        $this->sendPost(User::factory()->create(), ['content' => $line."\r\n".$line.'あ'])
            ->assertSessionHasNoErrors();

        $this->assertSame($line."\n".$line.'あ', Post::sole()->content);
    }

    public function test_存在しないトピックはエラーになり保存されない(): void
    {
        $this->sendPost(User::factory()->create(), ['category_id' => 999999])
            ->assertSessionHasErrors(['category_id' => '選択されたトピックは存在しません']);

        $this->assertDatabaseCount('posts', 0);
    }

    /**
     * @dataProvider malformedCategoryIds
     */
    public function test_不正な形のトピックはエラーになり保存されない(\Closure $value): void
    {
        $this->followingRedirects();
        $this->sendPost(User::factory()->create(), ['category_id' => $value($this->category()->id)])
            ->assertOk()
            ->assertSee('<p class="error">選択されたトピックは存在しません</p>', false);

        $this->assertDatabaseCount('posts', 0);
    }

    public static function malformedCategoryIds(): array
    {
        // どれも実在するトピックの ID を含めて送る
        return [
            '配列' => [fn (int $id) => [$id]],
            '入れ子の配列' => [fn (int $id) => [[$id]]],
            'IDの後ろに文字' => [fn (int $id) => $id.'abc'],
            '小数' => [fn (int $id) => $id.'.5'],
        ];
    }

    /**
     * @dataProvider arrayTextInputs
     */
    public function test_タイトルや本文が配列だとエラーになり保存されない(string $field, array $value, string $message): void
    {
        $this->followingRedirects();
        $this->sendPost(User::factory()->create(), [$field => $value])
            ->assertOk()
            ->assertSee('<p class="error">'.$message.'</p>', false);

        $this->assertDatabaseCount('posts', 0);
    }

    public static function arrayTextInputs(): array
    {
        return [
            'タイトルが配列' => ['title', ['a'], 'タイトルは文字列で入力してください'],
            'タイトルが入れ子の配列' => ['title', [['a']], 'タイトルは文字列で入力してください'],
            '本文が配列' => ['content', ['a'], '本文は文字列で入力してください'],
            '本文が入れ子の配列' => ['content', [['a']], '本文は文字列で入力してください'],
        ];
    }

    public function test_送られた投稿者idは使われない(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->sendPost($user, ['user_id' => $other->id])
            ->assertSessionHasNoErrors();

        $this->assertSame($user->id, Post::sole()->user_id);
    }

    public function test_作成したポストの編集と削除は本人にだけ表示される(): void
    {
        $user = User::factory()->create();
        $this->sendPost($user);
        $post = Post::sole();

        $this->get(route('posts.index'))
            ->assertSee('href="'.route('posts.edit', $post).'"', false)
            ->assertSee('action="'.route('posts.destroy', $post).'"', false);

        $this->actingAs(User::factory()->create())
            ->get(route('posts.index'))
            ->assertDontSee('href="'.route('posts.edit', $post).'"', false)
            ->assertDontSee('action="'.route('posts.destroy', $post).'"', false);
    }

    public function test_未ログインの保存はログイン画面に移動し保存されない(): void
    {
        $this->post(route('posts.store'), [
            'title' => 'タイトル',
            'category_id' => $this->category()->id,
            'content' => '本文',
        ])->assertRedirect(route('login'));

        $this->assertDatabaseCount('posts', 0);
    }

    private function category(): Category
    {
        return Category::firstOrCreate(['name' => '雑記']);
    }

    private function createPost(array $attributes = []): Post
    {
        return Post::forceCreate($attributes + [
            'user_id' => User::factory()->create()->id,
            'category_id' => $this->category()->id,
            'title' => 'タイトル',
            'content' => '本文',
        ]);
    }

    private function sendPost(User $user, array $input = []): TestResponse
    {
        return $this->actingAs($user)
            ->from(route('posts.create'))
            ->post(route('posts.store'), $input + [
                'title' => 'タイトル',
                'category_id' => $this->category()->id,
                'content' => '本文',
            ]);
    }
}
