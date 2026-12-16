@php
    $lead = $placement === 'lead';
    $thumbnail = $placement === 'headline';
@endphp
<article class="front-story front-story--{{ $placement }}">
    <div class="front-story-copy">
        <div class="front-dateline">
            @if ($topic = $post->categories->first())
                <span>{{ $topic->name }}</span>
            @endif
            @if ($post->is_featured && $placement !== 'featured')
                <span>{{ __('Featured') }}</span>
            @endif
            <time datetime="{{ $post->created_at->toAtomString() }}">{{ $post->created_at->diffForHumans() }}</time>
        </div>
        @if ($placement === 'featured')
            <h3><a href="{{ $post->url }}">{{ $post->name }}</a></h3>
        @else
            <h2><a href="{{ $post->url }}">{{ $post->name }}</a></h2>
        @endif
        @if ($lead && $post->description)
            <p>{{ Str::limit($post->description, 210) }}</p>
        @endif
        @include('theme::partials.front-byline', ['post' => $post])
    </div>
    @if ($post->image)
        @include('theme::partials.image', [
            'image' => $post->image,
            'alt' => $post->name,
            'size' => $lead ? 'large' : ($thumbnail ? 'thumb' : 'medium'),
            'class' => 'front-photo',
            'lazy' => ! $lead,
            'fetchPriority' => $lead ? 'high' : null,
            'imageSizes' => $lead ? '(max-width: 760px) 100vw, (max-width: 1240px) 56vw, 690px' : ($thumbnail ? '96px' : '150px'),
        ])
    @endif
</article>
