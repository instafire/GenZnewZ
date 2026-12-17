<?php

namespace Tests\Feature;

use Botble\Blog\Http\Controllers\PublicController;
use Botble\Blog\Models\Post;
use Botble\Blog\Repositories\Eloquent\PostRepository;
use Botble\Blog\Repositories\Interfaces\PostInterface;
use Botble\Slug\Models\Slug;
use DOMDocument;
use DOMXPath;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunInSeparateProcess;
use Tests\Concerns\CreatesPosts;
use Tests\TestCase;
use Tests\Traits\RefreshDatabaseWithPlugins;

class ReaderArchiveTest extends TestCase
{
    use CreatesPosts;
    use RefreshDatabaseWithPlugins;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();

        // The functional harness registers the theme but not blog's routes.
        if (! Route::has('public.search')) {
            Route::middleware('web')->get('search', [PublicController::class, 'getSearch'])->name('public.search');
            Route::getRoutes()->refreshNameLookups();
        }

        // Search is registered before the post-slug catch-all in production.
        // The test harness above adds the route after boot; preserve that order.
        $router = $this->app['router'];
        $original = $router->getRoutes();
        $search = $original->getByName('public.search');
        $ordered = new RouteCollection();
        $ordered->add($search);
        foreach ($original->getRoutes() as $route) {
            if ($route !== $search) {
                $ordered->add($route);
            }
        }
        $router->setRoutes($ordered);

        if (! $this->app->bound(PostInterface::class)) {
            $this->app->bind(PostInterface::class, fn () => new PostRepository(new Post()));
        }
    }

    public function test_second_page_keeps_keyword_topic_and_sort_without_leaking_unrelated_parameters(): void
    {
        $science = $this->createCategory(['name' => 'Science']);
        $culture = $this->createCategory(['name' => 'Culture']);

        for ($i = 1; $i <= 25; $i++) {
            $post = $this->createPost([
                'name' => "Telescope story $i",
                'views' => $i,
                'created_at' => now()->subDays($i),
            ]);
            $post->categories()->attach([$culture->id, $science->id]);
        }

        $this->createPost(['name' => 'Telescope in another topic', 'views' => 100])
            ->categories()->attach($culture->id);
        $this->createPost(['name' => 'Wildlife and rivers', 'views' => 100])
            ->categories()->attach($science->id);

        $filters = ['q' => 'Telescope', 'topic' => $science->slug, 'sort' => 'popular'];
        $first = $this->page('/search?' . http_build_query($filters + ['unused' => 'drop this']));
        $this->assertSame('Telescope story 25', $first->evaluate('string((//*[@class="reader-archive-copy"]//h3/a)[1])'));
        $this->assertSame('Telescope', $first->evaluate('string(//*[@id="archive-query"]/@value)'));
        $this->assertSame($science->slug, $first->evaluate('string(//*[@id="archive-topic"]/option[@selected]/@value)'));
        $this->assertSame('popular', $first->evaluate('string(//*[@id="archive-sort"]/option[@selected]/@value)'));
        $this->assertSame('Science', $first->evaluate('string((//*[@class="reader-archive-topic"])[1])'));

        foreach ($first->query('//*[@class="reader-archive-pagination"]//a[@href]') as $link) {
            parse_str(parse_url($link->getAttribute('href'), PHP_URL_QUERY), $params);
            $this->assertSame($filters, array_intersect_key($params, $filters));
            $this->assertArrayNotHasKey('unused', $params);
        }

        $next = $first->evaluate('string((//*[@class="reader-archive-pagination"]//a[contains(@href, "page=2")])[1]/@href)');
        $this->assertNotEmpty($next);
        $second = $this->page($next);
        $this->assertStringContainsString('Results for “Telescope”', $second->evaluate('string(//*[@id="archive-results-title"])'));
        $this->assertStringContainsString('25 stories', $second->evaluate('string(//*[@class="reader-archive-summary"]//p)'));
        $this->assertCount(0, $second->query('//*[@class="reader-archive-copy"]//h3/a[contains(., "another topic") or contains(., "Wildlife")]'));
    }

    public function test_archive_returns_only_published_routable_stories_and_can_match_summaries(): void
    {
        $story = $this->createPost(['name' => 'Ocean', 'description' => 'A story about a jellyfish.']);
        $this->createPost(['name' => 'jellyfish future', 'created_at' => now()->addHour()]);
        $this->createPost(['name' => 'jellyfish draft', 'status' => 'draft']);
        $noSlug = $this->createPost(['name' => 'jellyfish missing route']);
        Slug::where('reference_type', Post::class)->where('reference_id', $noSlug->id)->delete();
        $page = $this->page('/search?q=jellyfish');
        $headlines = $page->query('//*[@class="reader-archive-copy"]//h3/a');
        $this->assertCount(1, $headlines);
        $this->assertSame($story->url, $headlines->item(0)->getAttribute('href'));
    }

    public function test_archive_treats_symbols_and_zero_as_literal_search_terms(): void
    {
        $this->createPost(['name' => 'Numbers', 'description' => 'An estimate of 50% at the start']);
        $this->createPost(['name' => 'Unrelated', 'description' => 'Numbers not given']);
        $this->createPost(['name' => 'Zero 0']);
        foreach (['%' => 'Numbers', '0' => 'Zero 0'] as $query => $expected) {
            $page = $this->page('/search?' . http_build_query(['q' => $query]));
            $headlines = $page->query('//*[@class="reader-archive-copy"]//h3/a');
            $this->assertCount($expected === 'Numbers' ? 1 : 2, $headlines);
            $this->assertSame($expected, $headlines->item(0)->textContent);
        }
        $this->assertCount(0, $this->page('/search?q=_')->query('//*[@class="reader-archive-copy"]//h3/a'));
    }

    public function test_empty_search_recovers_without_a_dead_end(): void
    {
        $topic = $this->createCategory(['name' => 'Science']);
        $this->createCategory(['name' => 'Hidden category', 'status' => 'draft']);
        $page = $this->page('/search?' . http_build_query(['q' => 'No match', 'topic' => $topic->slug]));
        $this->assertCount(1, $page->query('//*[@class="reader-archive-empty"]//a[contains(@href, "q=No%20match")]'));
        $this->assertCount(0, $page->query('//*[@id="archive-topic"]/option[contains(., "Hidden category")]'));

        $page = $this->page('/search?topic=not-a-topic');
        $this->assertCount(1, $page->query('//*[@class="reader-archive-notice"]'));
        $this->assertCount(0, $page->query('//*[@id="archive-topic"]/option[@selected]'));
    }

    public function test_array_query_is_handled_and_markup_is_escaped(): void
    {
        $page = $this->page('/search?q[]=x&topic[]=bogus&sort[]=popular');
        $this->assertSame('', $page->evaluate('string(//*[@id="archive-query"]/@value)'));
        $this->assertSame('recent', $page->evaluate('string(//*[@id="archive-sort"]/option[@selected]/@value)'));
        $text = '<b>not a headline</b>';
        $page = $this->page('/search?' . http_build_query(['q' => $text]));
        $this->assertSame($text, $page->evaluate('string(//*[@id="archive-query"]/@value)'));
        $this->assertCount(0, $page->query('//*[@id="archive-results-title"]/b'));
    }

    public function test_out_of_range_page_points_back_to_the_same_search(): void
    {
        $this->createPost(['name' => 'Seabird']);
        $page = $this->page('/search?q=Seabird&page=7');
        $this->assertCount(1, $page->query('//*[@class="reader-archive-empty"]//a[contains(@href, "q=Seabird") and not(contains(@href, "page="))]'));
    }

    public function test_reader_assets_match_the_public_versions(): void
    {
        foreach (['css/reader-archive.css', 'css/post.css', 'js/article-tools.js', 'js/search-suggest.js', 'js/newspaper.js'] as $asset) {
            $this->assertFileEquals(
                platform_path('themes/newspaper/public/' . $asset),
                public_path('themes/newspaper/public/' . $asset)
            );
        }
    }

    #[RunInSeparateProcess]
    #[PreserveGlobalState(false)]
    public function test_article_keeps_reading_and_share_tools_without_needing_a_mobile_overlay(): void
    {
        $story = $this->createPost(['content' => '<h2>One</h2><p>First.</p><h2>Two</h2><p>Second.</p><h2>Three</h2><p>Third.</p>']);
        // Boot the article view for this incoming slug without the blog plugin's
        // unrelated analytics and editorial metadata hooks.
        add_filter(BASE_FILTER_PUBLIC_SINGLE_DATA, fn () => [
            'view' => 'post',
            'default_view' => 'plugins/blog::themes.post',
            'data' => ['post' => $story],
            'slug' => $story->slug,
        ], 2);
        $response = $this->get($story->url)->assertOk();
        $page = $this->document($response->getContent());
        $this->assertCount(1, $page->query('//details[contains(@class, "article-share-disclosure")]/summary'));
        $this->assertSame($story->url, $page->evaluate('string(//*[@data-copy-link]/@data-share-url)'));
        $this->assertCount(5, $page->query('//*[@data-share-target]'));
        $this->assertCount(1, $page->query('//*[@data-article-chat-slot]'));
        $this->assertCount(1, $page->query('//*[@data-outline-back and @hidden]'));
    }

    private function page(string $path): DOMXPath
    {
        $response = $this->get($path)->assertOk()->assertSee('css/reader-archive.css');

        return $this->document($response->getContent());
    }

    private function document(string $markup): DOMXPath
    {
        $document = new DOMDocument();
        $document->loadHTML('<?xml encoding="utf-8">' . $markup, LIBXML_NOERROR | LIBXML_NOWARNING | LIBXML_NONET);

        return new DOMXPath($document);
    }
}
