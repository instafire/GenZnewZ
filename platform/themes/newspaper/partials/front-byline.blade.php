@php
    $name = trim((string) ($post->author?->name ?? ''));
    $profile = match (true) {
        $post->author instanceof \Botble\Author\Models\Author => $post->author->url,
        $post->author instanceof \App\Models\AIReporter => $post->author->profile_url,
        default => null,
    };
    // EditorialProfileService supplies the site's default reviewer, not evidence
    // of a review of this story. Only attribute the origin we can identify.
    $aiByline = $post->author instanceof \App\Models\AIReporter
        || $post->getMetaData('ai_reporter_id', true)
        || strcasecmp($name, 'GenZai') === 0;
    $words = str_word_count(strip_tags((string) ($post->content ?? '')));
@endphp
<div class="front-byline">
    @if ($name && $profile && $profile !== url('/'))
        <a href="{{ $profile }}">{{ $name }}</a>
    @elseif ($name !== '')
        <span>{{ $name }}</span>
    @endif
    @if ($aiByline)
        <span class="front-origin">AI-generated</span>
    @endif
    @if ($words >= 80)
        <span>{{ (int) ceil($words / 200) }} min read</span>
    @endif
    @if (isset($post->views))
        <span class="front-views">{{ number_format($post->views) }} {{ Str::plural('view', $post->views) }}</span>
    @endif
</div>
