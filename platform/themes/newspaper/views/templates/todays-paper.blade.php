@php
    use App\Services\MarketTickerService;
    use App\Services\TodaysPaperService;
    use Botble\SeoHelper\Facades\SeoHelper;

    Theme::asset()->style('paper-font', 'https://fonts.googleapis.com/css2?family=UnifrakturMaguntia&display=swap');
    Theme::set('frontPageTools', true);
    Theme::asset()->usePath()->add(
        'front-page-css', 'css/front-page.css', ['theme-dark-css'], [],
        (string) filemtime(platform_path('themes/newspaper/public/css/front-page.css'))
    );

    ['lead' => $lead, 'sections' => $sections] = app(TodaysPaperService::class)->edition();
    $marketSnapshot = app(MarketTickerService::class)->getMarketSnapshot();
    $today = now();

    SeoHelper::setTitle("Today's Paper | GenZ NewZ");
    SeoHelper::setDescription("Read today's GenZ NewZ front page with the latest headlines, market snapshot, and stories from across the newsroom.");
@endphp

<div class="paper-edition" id="paper-top">
    <header class="paper-masthead">
        <h1>Today's Paper</h1>
        <span class="paper-name">GenZ NewZ</span>
        <time datetime="{{ $today->toDateString() }}">{{ $today->format('l, F j, Y') }}</time>
    </header>

    @if ($lead)
        <article class="paper-lead">
            <div class="front-dateline">
                <span>{{ $lead->categories->first()?->name ?? 'Top story' }}</span>
                <time datetime="{{ $lead->created_at->toAtomString() }}">{{ $lead->created_at->format('M j, g:i A T') }}</time>
            </div>
            <h2><a href="{{ $lead->url }}">{{ $lead->name }}</a></h2>
            @if ($lead->description)
                <p>{{ $lead->description }}</p>
            @endif
            @include('theme::partials.front-byline', ['post' => $lead])
            <a class="paper-read" href="{{ $lead->url }}">Read the story <span aria-hidden="true">→</span></a>
        </article>

        @if ($sections)
            <nav class="paper-index" aria-label="Jump to section">
                <span>In this edition</span>
                @foreach ($sections as $id => $section)
                    <a href="#paper-{{ $id }}">{{ $section['title'] }} <span>({{ count($section['items']) }})</span></a>
                @endforeach
            </nav>
        @endif

        @foreach ($sections as $id => $section)
            <section class="paper-desk" aria-labelledby="paper-{{ $id }}">
                <h2 id="paper-{{ $id }}" tabindex="-1">{{ $section['title'] }}</h2>
                <div class="paper-stories">
                    @foreach ($section['items'] as $item)
                        @php $post = $item['post']; @endphp
                        <article class="paper-story">
                            <div class="front-dateline">
                                <span>{{ $item['topic'] }}</span>
                                <time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->format('M j, g:i A T') }}</time>
                            </div>
                            <h3><a href="{{ $post->url }}">{{ $post->name }}</a></h3>
                            @if ($id !== 'briefs' && $post->description)
                                <p>{{ Str::limit($post->description, 145) }}</p>
                            @endif
                            @include('theme::partials.front-byline', ['post' => $post])
                        </article>
                    @endforeach
                </div>
            </section>
        @endforeach
    @else
        <p class="front-empty">There are no published stories in this edition yet.</p>
    @endif

    @if ($marketSnapshot)
        <section class="paper-desk" aria-labelledby="paper-markets">
            <h2 id="paper-markets">Market snapshot</h2>
            <dl class="paper-markets">
                @foreach ($marketSnapshot as $data)
                    <div>
                        <dt>{{ $data['label'] }}</dt>
                        <dd><span aria-hidden="true">{{ $data['trend'] }}</span> {{ $data['value'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </section>
    @endif

    <footer class="paper-footer">
        <a href="{{ route('public.single') }}">Back to homepage</a>
        <a href="#paper-top">Back to top <span aria-hidden="true">↑</span></a>
    </footer>
</div>
