<?php

namespace Tests\Feature;

use App\Services\MarketTickerService;
use Botble\Blog\Models\Post;
use Botble\Slug\Models\Slug;
use DOMDocument;
use DOMXPath;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Concerns\CreatesPosts;
use Tests\TestCase;
use Tests\Traits\RefreshDatabaseWithPlugins;

class NewsroomFrontTest extends TestCase
{
    use CreatesPosts;
    use RefreshDatabaseWithPlugins;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        $this->mock(MarketTickerService::class)
            ->shouldReceive('getMarketSnapshot')
            ->andReturn([['label' => 'Tech', 'trend' => '•', 'value' => 'Unavailable']]);
    }

    public function test_home_leads_with_a_native_story_link_and_does_not_repeat_the_latest_in_featured(): void
    {
        $posts = collect();

        foreach (range(1, 9) as $minutes) {
            $posts->push($this->createPost([
                'name' => "Story $minutes",
                'created_at' => now()->subMinutes($minutes),
                'image' => "press-$minutes.jpg",
            ]));
        }

        $page = $this->page('/');
        $headlines = $page->query('//*[@id="latest-stories"]//article//h2/a');
        $this->assertCount(6, $headlines);
        $this->assertCount(5, $page->query('//*[@id="latest-stories"]//img[@loading="lazy"]'));
        $this->assertSame($posts->first()->url, $headlines->item(0)->getAttribute('href'));
        $this->assertCount(1, $page->query('//*[@id="main-content"]//*[@id="latest-stories"]'));
        $this->assertCount(1, $page->query('//*[@id="latest-stories"]//img[@loading="eager" and @fetchpriority="high"]'));
        $this->assertCount(0, $page->query('//*[@id="latest-stories"]//article[@onclick or @role="link"]'));

        $featured = $page->query('//div[@class="front-features"]//h3/a');
        $this->assertCount(1, $featured);
        $this->assertSame($posts[6]->url, $featured->item(0)->getAttribute('href'));
    }

    public function test_text_only_lead_keeps_its_origin_without_inventing_a_byline_or_review(): void
    {
        $story = $this->createPost(['name' => 'Text only', 'content' => str_repeat('read ', 260)]);
        DB::table('meta_boxes')->insert([
            'reference_type' => Post::class,
            'reference_id' => $story->id,
            'meta_key' => 'ai_reporter_id',
            'meta_value' => json_encode(['17']),
        ]);

        $page = $this->page('/');
        $lead = $page->query('//*[@id="latest-stories"]//article')->item(0);
        $this->assertStringContainsString('AI-generated', $lead->textContent);
        $this->assertStringContainsString('2 min read', $lead->textContent);
        $this->assertStringNotContainsString('Reviewed by', $lead->textContent);
        $this->assertCount(0, $page->query('.//img | .//a[@href=""]', $lead));
    }

    public function test_paper_handles_drafts_future_posts_and_missing_public_links(): void
    {
        $this->createPost(['name' => 'Still editing', 'status' => 'draft']);
        $this->createPost(['name' => 'Not yet', 'created_at' => now()->addDay()]);
        $missing = $this->createPost(['name' => 'No public link']);
        Slug::where('reference_type', Post::class)->where('reference_id', $missing->id)->delete();

        $page = $this->page('/todays-paper');
        $this->assertCount(0, $page->query('//*[@id="paper-top"]//article | //*[@class="paper-index"]'));
        $this->assertCount(1, $page->query('//*[@class="front-empty"]'));
        $this->assertCount(1, $page->query('//*[@class="paper-markets"]//dd[contains(., "Unavailable")]'));
    }

    public function test_unpublished_and_unroutable_posts_do_not_displace_the_homepage_lead(): void
    {
        $valid = $this->createPost(['name' => 'Latest available', 'created_at' => now()->subDay()]);
        $this->createPost(['name' => 'Future', 'created_at' => now()->addDay()]);
        $missing = $this->createPost(['name' => 'No slug']);
        Slug::where('reference_type', Post::class)->where('reference_id', $missing->id)->delete();

        $page = $this->page('/');
        $articles = $page->query('//*[@id="latest-stories"]//article//h2/a');
        $this->assertCount(1, $articles);
        $this->assertSame($valid->url, $articles->item(0)->getAttribute('href'));
    }

    public function test_paper_reserves_real_topics_including_secondary_matches_before_briefs(): void
    {
        $sport = $this->createCategory(['name' => 'Sports']);
        $tech = $this->createCategory(['name' => 'AI News']);
        $music = $this->createCategory(['name' => 'Music']);
        $inactive = $this->createCategory(['name' => 'The World', 'status' => 'draft']);

        $this->createPost(['name' => 'Lead']);
        $this->createPost(['name' => 'A new model', 'created_at' => now()->subMinutes(2)])
            ->categories()->attach([$sport->id, $tech->id]);
        $this->createPost(['name' => 'An album', 'created_at' => now()->subMinutes(3)])
            ->categories()->attach($music->id);
        $this->createPost(['name' => 'A match', 'created_at' => now()->subMinutes(4)])
            ->categories()->attach([$sport->id, $inactive->id]);
        $this->createPost(['name' => 'General report', 'created_at' => now()->subDays(2)]);

        $page = $this->page('/todays-paper');
        $this->assertCount(0, $page->query('//*[@id="paper-world"] | //a[@href="#paper-world"]'));
        $this->assertCount(1, $page->query('//*[@aria-labelledby="paper-technology"]//article[.//span="AI News" and .//a="A new model"]'));
        $this->assertCount(1, $page->query('//*[@aria-labelledby="paper-culture"]//a[.="An album"]'));
        $this->assertCount(2, $page->query('//*[@aria-labelledby="paper-briefs"]//article'));
        $this->assertCount(5, $page->query('//*[@id="paper-top"]//article'));
        $this->assertCount(3, $page->query('//nav[@class="paper-index"]/a'));
    }

    public function test_a_single_topic_edition_retains_all_twenty_stories_once_and_hides_empty_desks(): void
    {
        $topic = $this->createCategory(['name' => 'AI News']);

        // Identical timestamps also exercise the deterministic id tie-break.
        $timestamp = now()->subDay();
        foreach (range(1, 21) as $index) {
            $this->createPost(['name' => "Report $index", 'created_at' => $timestamp])
                ->categories()->attach($topic->id);
        }

        $page = $this->page('/todays-paper');
        $headlines = $page->query('//*[@id="paper-top"]//article//h2/a | //*[@id="paper-top"]//article//h3/a');
        $names = array_map(fn ($link) => $link->textContent, iterator_to_array($headlines));
        $this->assertSame(array_map(fn ($i) => "Report $i", range(21, 2)), $names);
        $this->assertCount(3, $page->query('//*[@aria-labelledby="paper-technology"]//article'));
        $this->assertCount(16, $page->query('//*[@aria-labelledby="paper-briefs"]//article'));
        $this->assertCount(0, $page->query('//*[@id="paper-world" or @id="paper-culture"]'));
    }

    public function test_front_page_assets_match_the_public_copies(): void
    {
        foreach (['css/front-page.css', 'js/saved-stories.js', 'js/article-tools.js'] as $asset) {
            $this->assertFileEquals(
                platform_path('themes/newspaper/public/' . $asset),
                public_path('themes/newspaper/public/' . $asset)
            );
        }
    }

    // Botble keeps registered theme assets across test applications. Isolate
    // this article-only registration so order cannot pollute front page tests.
    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_article_keeps_its_tools_alongside_one_shared_saved_drawer(): void
    {
        $story = $this->createPost();
        // The test harness registers post slugs but not the blog's public-page filter.
        add_filter(BASE_FILTER_PUBLIC_SINGLE_DATA, fn () => [
            'view' => 'post',
            'default_view' => 'plugins/blog::themes.post',
            'data' => ['post' => $story],
            'slug' => $story->slug,
        ], 2);
        $response = $this->get($story->url);
        $response->assertOk()->assertSee('data-save-article')->assertSee('/js/article-tools.js');
        $this->assertSame(1, substr_count($response->getContent(), '/js/saved-stories.js'));
        // AI chat hidden 2026-12-17 (broken widget, includes commented out in
        // header/footer): articles must render zero chat widgets while hidden.
        $this->assertSame(0, substr_count($response->getContent(), 'id="gzn-news-chat"'));
    }

    private function page(string $path): DOMXPath
    {
        $response = $this->get($path);
        $response->assertOk()->assertSee('css/front-page.css');
        $document = new DOMDocument();
        $document->loadHTML($response->getContent(), LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        $page = new DOMXPath($document);
        // AI chat hidden 2026-12-17 (broken widget, includes commented out in
        // header/footer): no chat widget or toggle renders while hidden.
        $this->assertCount(0, $page->query('//*[@id="gzn-news-chat"]'));
        $this->assertCount(0, $page->query('//header//button[@data-chat-toggle]'));
        $this->assertCount(1, $page->query('//*[@id="darkModeToggle"]'));

        $this->assertCount(1, $page->query('//script[contains(@src, "/js/saved-stories.js")]'));
        $this->assertCount(0, $page->query('//script[contains(@src, "/js/article-tools.js")]'));

        return $page;
    }
}
