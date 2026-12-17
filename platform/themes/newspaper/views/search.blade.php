@php
    use Botble\SeoHelper\Facades\SeoHelper;
    use Illuminate\Support\Str;

    Theme::asset()->usePath()->add(
        'reader-archive-css', 'css/reader-archive.css', ['theme-dark-css'], [],
        (string) filemtime(platform_path('themes/newspaper/public/css/reader-archive.css'))
    );
    SeoHelper::meta()->addMeta('robots', 'noindex, follow');
    $searchUrl = route('public.search');
    $topicLabel = $selectedTopic?->name;
    $hasFilters = $filters !== [];
@endphp

<section class="reader-archive" aria-labelledby="archive-title">
    <header class="reader-archive-heading">
        <p class="reader-archive-kicker">{{ __('GenZ NewZ archive') }}</p>
        <h1 id="archive-title">{{ __('Find a story') }}</h1>
        <p>{{ __('Search headlines and summaries, or explore a topic.') }}</p>
    </header>

    <form action="{{ $searchUrl }}" method="get" role="search" aria-label="{{ __('Story archive') }}" class="reader-archive-form">
        <div class="reader-archive-field reader-archive-query">
            <label for="archive-query">{{ __('Keywords') }}</label>
            <input type="search" id="archive-query" name="q" value="{{ $query }}" maxlength="80"
                placeholder="{{ __('Try a title, person or place') }}">
        </div>
        <div class="reader-archive-field">
            <label for="archive-topic">{{ __('Topic') }}</label>
            <select id="archive-topic" name="topic">
                <option value="">{{ __('All topics') }}</option>
                @foreach ($topics as $topic)
                    <option value="{{ $topic->slugable->key }}" @selected($selectedTopic?->is($topic))>{{ $topic->name }}</option>
                @endforeach
            </select>
        </div>
        <div class="reader-archive-field">
            <label for="archive-sort">{{ __('Sort by') }}</label>
            <select id="archive-sort" name="sort">
                <option value="recent" @selected($sort === 'recent')>{{ __('Newest first') }}</option>
                <option value="popular" @selected($sort === 'popular')>{{ __('Most read') }}</option>
            </select>
        </div>
        <button class="reader-archive-submit" type="submit">{{ __('Search') }}</button>
    </form>
    @if ($unavailableTopic)
        <p class="reader-archive-notice">{{ __('That topic isn’t available. Showing all topics instead.') }}</p>
    @endif

    <section class="reader-archive-results" aria-labelledby="archive-results-title">
        <header class="reader-archive-summary">
            <div>
                <h2 id="archive-results-title">
                    @if ($query !== '')
                        {{ __('Results for “:query”', ['query' => $query]) }}
                    @elseif ($topicLabel)
                        {{ $topicLabel }}
                    @else
                        {{ __('Browse all stories') }}
                    @endif
                </h2>
                <p>
                    {{ trans_choice(':count story|:count stories', $posts->total(), ['count' => number_format($posts->total())]) }}
                    @if ($query !== '' && $topicLabel)
                        <span aria-hidden="true"> · </span>{{ $topicLabel }}
                    @endif
                    @if ($posts->hasPages() && $posts->isNotEmpty())
                        <span aria-hidden="true"> · </span>{{ __('Page :page of :last', ['page' => $posts->currentPage(), 'last' => $posts->lastPage()]) }}
                    @endif
                </p>
            </div>
            @if ($hasFilters)
                <a class="reader-archive-clear" href="{{ $searchUrl }}">{{ __('Clear filters') }}</a>
            @endif
        </header>

        @forelse ($posts as $post)
            @php
                $storyTopic = $selectedTopic ?: $post->categories->first();
                $author = $post->author;
                $authorUrl = $author instanceof \App\Models\AIReporter ? $author->profile_url : $author?->url;
            @endphp
            <article @class(['reader-archive-card', 'reader-archive-card--image' => $post->image])>
                <div class="reader-archive-copy">
                    @if ($storyTopic)
                        <p class="reader-archive-topic">{{ $storyTopic->name }}</p>
                    @endif
                    <h3><a href="{{ $post->url }}">{{ strip_tags($post->name) }}</a></h3>
                    @if ($post->description)
                        <p class="reader-archive-excerpt">{{ Str::limit(strip_tags($post->description), 164) }}</p>
                    @endif
                    <p class="reader-archive-meta">
                        @if ($author?->name)
                            @if ($authorUrl && $authorUrl !== url('/'))
                                <a href="{{ $authorUrl }}">{{ $author->name }}</a>
                            @else
                                <span>{{ $author->name }}</span>
                            @endif
                        @endif
                        <time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('M j, Y') }}</time>
                        @if ($sort === 'popular')
                            <span>{{ trans_choice(':count view|:count views', (int) $post->views, ['count' => number_format((int) $post->views)]) }}</span>
                        @endif
                    </p>
                </div>
                @if ($post->image)
                    <a href="{{ $post->url }}" class="reader-archive-image" tabindex="-1" aria-hidden="true">
                        @include('theme::partials.image', [
                            'image' => $post->image,
                            'alt' => $post->name,
                            'size' => 'thumb',
                            'lazy' => true,
                        ])
                    </a>
                @endif
            </article>
        @empty
            <div class="reader-archive-empty">
                @if ($posts->currentPage() > 1 && $posts->total())
                    <h3>{{ __('There are no stories on this page') }}</h3>
                    <a href="{{ $searchUrl . ($hasFilters ? '?' . http_build_query($filters) : '') }}">{{ __('Return to the first page') }}</a>
                @elseif ($hasFilters)
                    <h3>{{ __('No matching stories') }}</h3>
                    <p>{{ __('Try a shorter phrase or search across all topics.') }}</p>
                    @if ($selectedTopic)
                        <a href="{{ route('public.search', collect($filters)->except('topic')->all()) }}">{{ __('Search all topics') }}</a>
                    @endif
                @else
                    <h3>{{ __('No stories have been published yet') }}</h3>
                    <p>{{ __('Check back for the latest headlines.') }}</p>
                @endif
            </div>
        @endforelse

        @if ($posts->hasPages() && $posts->isNotEmpty())
            <div class="reader-archive-pagination">
                {{ $posts->onEachSide(1)->links() }}
            </div>
        @endif
    </section>
</section>
