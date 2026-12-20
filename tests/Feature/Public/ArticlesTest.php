<?php

declare(strict_types=1);

namespace Tests\Feature\Public;

use App\Enums\Content\ArticleStatus;
use App\Exceptions\Domain\InvalidStateTransition;
use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Models\Article;
use App\Models\ArticleCategory;
use App\Models\User;
use App\Services\Content\ArticleService;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsCampeFixtures;
use Tests\Concerns\BuildsPromotions;
use Tests\TestCase;

final class ArticlesTest extends TestCase
{
    use BuildsCampeFixtures;
    use BuildsPromotions;
    use RefreshDatabase;

    private User $editor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->editor = User::factory()->superAdmin()->create();
    }

    private function service(): ArticleService
    {
        return app(ArticleService::class);
    }

    /** @return list<array<string, mixed>> */
    private function blocks(): array
    {
        return [
            ['type' => 'rich_text', 'data' => ['content' => '<h2>Chuẩn bị đồ</h2><p>Mang theo áo ấm <strong>và</strong> đèn pin.</p><script>alert(1)</script><h3>Lều</h3><p onclick="x()">Chọn lều 2 lớp.</p>']],
            ['type' => 'quote', 'data' => ['quote' => 'Ngủ giữa rừng thông thật yên.', 'author' => 'Lan']],
            ['type' => 'unknown_block', 'data' => ['x' => 1]],
            ['type' => 'video', 'data' => ['url' => 'javascript:alert(1)']],
            ['type' => 'video', 'data' => ['url' => 'https://youtu.be/dQw4w9WgXcQ', 'title' => 'Một ngày ở Campe']],
            ['type' => 'hero', 'data' => ['heading' => 'Đà Lạt mùa sương', 'cta_label' => 'Đặt ngay', 'cta_url' => 'javascript:alert(1)']],
            ['type' => 'faq', 'data' => ['heading' => 'Hỏi đáp', 'items' => [['question' => 'Có cho mang thú cưng?', 'answer' => 'Có, ở một số điểm đến.']]]],
        ];
    }

    private function article(array $overrides = [], bool $publish = true): Article
    {
        $article = $this->service()->create($this->editor, array_merge([
            'title' => 'Cẩm nang cắm trại mùa đông',
            'excerpt' => 'Những điều cần biết trước chuyến đi.',
            'blocks' => $this->blocks(),
            'tags' => ['Đà Lạt', 'Mùa đông', 'đà lạt'],
        ], $overrides));

        return $publish ? $this->service()->publish($this->editor, $article) : $article;
    }

    public function test_blocks_are_whitelisted_and_sanitized_on_save(): void
    {
        $article = $this->article();
        $types = array_column($article->blocks, 'type');

        $this->assertSame(['rich_text', 'quote', 'video', 'hero', 'faq'], $types);
        $html = $article->blocks[0]['data']['content'];
        $this->assertStringNotContainsString('<script', $html);
        $this->assertStringNotContainsString('onclick', $html);
        $this->assertSame('dQw4w9WgXcQ', $article->blocks[2]['data']['video_id']);
        $this->assertNull($article->blocks[3]['data']['cta_url']);
        $this->assertSame('cam-nang-cam-trai-mua-dong', $article->slug);
        $this->assertSame(['Đà Lạt', 'Mùa đông'], $article->tags);
        $this->assertSame(['da-lat', 'mua-dong'], $article->tag_slugs);
        $this->assertSame(1, $article->reading_minutes);

        $this->assertSame('cam-nang-cam-trai-mua-dong-2', $this->article(publish: false)->slug);
    }

    public function test_published_article_renders_blocks_toc_and_seo(): void
    {
        $article = $this->article(['meta_title' => 'Cắm trại mùa đông: cẩm nang', 'meta_description' => 'Mô tả SEO riêng.']);

        $response = $this->get(route('articles.show', $article))->assertOk();
        $response->assertSee('<title>Cắm trại mùa đông: cẩm nang · ', false)
            ->assertSee('<meta name="description" content="Mô tả SEO riêng.">', false)
            ->assertSee('<meta property="og:type" content="article">', false)
            ->assertSee('<link rel="canonical" href="'.url('/tin-tuc/'.$article->slug).'">', false)
            ->assertSee('id="chuan-bi-do"', false)
            ->assertSee('href="#chuan-bi-do"', false)
            ->assertSee('"@type":"Article"', false)
            ->assertSee('"@type":"FAQPage"', false)
            ->assertSee('"@type":"BreadcrumbList"', false)
            ->assertSee('Ngủ giữa rừng thông thật yên.')
            ->assertSee('i.ytimg.com/vi/dQw4w9WgXcQ', false)
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee(__(':n phút đọc', ['n' => 1]));
    }

    public function test_drafts_and_future_schedules_are_hidden_until_due_but_editors_can_preview(): void
    {
        $draft = $this->article(['title' => 'Bản nháp bí mật'], publish: false);
        $scheduled = $this->service()->schedule($this->editor, $this->article(['title' => 'Bài lên lịch'], publish: false), CarbonImmutable::now()->addDay());

        $this->get(route('articles.show', $draft))->assertNotFound();
        $this->get(route('articles.show', $scheduled))->assertNotFound();
        $this->get(route('articles.index'))->assertDontSee('Bản nháp bí mật')->assertDontSee('Bài lên lịch');

        $this->actingAs($this->editor)->get(route('articles.show', $draft))->assertOk()
            ->assertSee('Bản xem trước')->assertSee('noindex, nofollow', false);
        auth()->logout();

        $this->travel(2)->days();
        $this->get(route('articles.show', $scheduled))->assertOk();
        $this->get(route('articles.index'))->assertSee('Bài lên lịch');
        $this->get(route('sitemap'))->assertSee(route('articles.show', $scheduled), false)->assertDontSee($draft->slug);
    }

    public function test_status_transitions_are_enforced(): void
    {
        $article = $this->article(publish: false);

        $this->expectException(InvalidStateTransition::class);
        $this->service()->archive($this->editor, $article);
    }

    public function test_index_filters_by_category_and_tag_and_shows_related(): void
    {
        $guides = $this->service()->saveCategory($this->editor, null, ['name' => 'Cẩm nang']);
        $news = $this->service()->saveCategory($this->editor, null, ['name' => 'Tin mới']);
        $a = $this->article(['title' => 'Bài cẩm nang A', 'article_category_id' => $guides->id, 'tags' => ['Đà Lạt']]);
        $b = $this->article(['title' => 'Bài cẩm nang B', 'article_category_id' => $guides->id, 'tags' => ['Biển']]);
        $c = $this->article(['title' => 'Tin khai trương', 'article_category_id' => $news->id, 'tags' => ['Đà Lạt']]);

        $this->get(route('articles.category', $guides))->assertOk()
            ->assertSee('Bài cẩm nang A')->assertSee('Bài cẩm nang B')->assertDontSee('Tin khai trương');
        $this->get(route('articles.tag', 'da-lat'))->assertOk()
            ->assertSee('Bài cẩm nang A')->assertSee('Tin khai trương')->assertDontSee('Bài cẩm nang B');
        $this->get(route('articles.tag', 'khong-co'))->assertNotFound();

        $this->get(route('articles.show', $a))->assertOk()->assertSee('Bài viết liên quan')->assertSee('Bài cẩm nang B')->assertSee('Tin khai trương');
        $this->assertTrue($this->service()->related($a)->contains($c));
    }

    public function test_detail_page_shows_latest_sidebar_and_previous_next_without_drafts(): void
    {
        $this->travelTo(now()->subDays(3));
        $older = $this->article(['title' => 'Bài cũ hơn']);
        $this->travelBack();
        $this->travelTo(now()->subDay());
        $current = $this->article(['title' => 'Bài đang đọc']);
        $this->travelBack();
        $newer = $this->article(['title' => 'Bài mới hơn']);
        $this->article(['title' => 'Bản nháp bí mật'], publish: false);

        $this->assertSame(['previous' => $older->id, 'next' => $newer->id], array_map(fn ($a) => $a?->id, $this->service()->adjacent($current)));
        $this->assertNull($this->service()->adjacent($older)['previous']);

        $latest = $this->service()->latest(5, [$current->id]);
        $this->assertSame([$newer->id, $older->id], $latest->modelKeys());

        $this->get(route('articles.show', $current))->assertOk()
            ->assertSee('Tin mới nhất')->assertSee('Bài trước')->assertSee('Bài tiếp theo')
            ->assertSee('Bài mới hơn')->assertSee('Bài cũ hơn')->assertDontSee('Bản nháp bí mật');
    }

    public function test_cards_and_promotion_blocks_render_without_queries_in_views(): void
    {
        $branch = $this->branch(['name' => 'Campe Đà Lạt']);
        $type = $this->accommodationType($branch);
        $running = $this->promotion(['code' => 'TET', 'name' => 'Tết sum vầy']);
        $ended = $this->promotion(['code' => 'OLD', 'name' => 'Khuyến mãi cũ', 'ends_at' => now()->subDay()]);

        $article = $this->article(['blocks' => [
            ['type' => 'branch_cards', 'data' => ['heading' => 'Điểm đến gợi ý', 'branch_ids' => [$branch->id]]],
            ['type' => 'stay_cards', 'data' => ['heading' => 'Chỗ nghỉ', 'accommodation_type_ids' => [$type->id]]],
            ['type' => 'booking_cta', 'data' => ['heading' => 'Đặt chỗ ngay', 'branch_ids' => [$branch->id]]],
            ['type' => 'pricing', 'data' => ['heading' => 'Bảng giá', 'rows' => [['label' => 'Lều đôi', 'price' => '900.000 ₫']], 'promotion_ids' => [$running->id, $ended->id]]],
        ]]);

        $this->get(route('articles.show', $article))->assertOk()
            ->assertSee('Campe Đà Lạt')->assertSee($type->name)
            ->assertSee(route('branches.rooms', $branch), false)
            ->assertSee('Tết sum vầy')->assertSee('TET')
            ->assertDontSee('Khuyến mãi cũ');
    }

    public function test_only_article_editors_can_write(): void
    {
        $branchAdmin = User::factory()->branchAdmin($this->branch())->create();

        $this->actingAs($branchAdmin)->get('/admin/articles')->assertForbidden();
        $this->actingAs(User::factory()->create())->get('/admin/articles')->assertForbidden();

        $this->expectException(AuthorizationException::class);
        $this->service()->create($branchAdmin, ['title' => 'X', 'blocks' => $this->blocks()]);
    }

    public function test_admin_composes_an_article_with_the_block_builder_and_publishes_it(): void
    {
        $this->actingAs($this->editor);
        $category = ArticleCategory::query()->forceCreate(['name' => 'Cẩm nang', 'slug' => 'cam-nang']);

        $this->get('/admin/articles/create')->assertOk();

        Livewire::test(CreateArticle::class)
            ->fillForm([
                'title' => 'Bài viết từ trình soạn khối',
                'article_category_id' => $category->id,
                'blocks' => [
                    ['type' => 'rich_text', 'data' => ['content' => '<p>Xin chào</p>']],
                    ['type' => 'quote', 'data' => ['quote' => 'Thật tuyệt', 'author' => 'An']],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $article = Article::query()->sole();
        $this->assertSame(ArticleStatus::Draft, $article->status);
        $this->assertSame(['rich_text', 'quote'], array_column($article->blocks, 'type'));

        Livewire::test(EditArticle::class, ['record' => $article->getRouteKey()])
            ->callAction('publish');

        $this->assertSame(ArticleStatus::Published, $article->refresh()->status);
        $this->get('/admin/articles')->assertOk()->assertSee('Bài viết từ trình soạn khối');
        $this->get(route('articles.index'))->assertOk()->assertSee('Bài viết từ trình soạn khối');
    }
}
