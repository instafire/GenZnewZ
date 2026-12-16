@php
    // Read time is derived from the same normalised body the page renders, so
    // it cannot drift from what the reader actually sees.
    $articleBody = $normalizedArticleBody ?? (string) $post->content;
    $articleWordCount = str_word_count(strip_tags($articleBody));
    $articleReadMinutes = max(1, (int) ceil($articleWordCount / 200));

    $shareUrl = $post->url;
    $shareTitle = html_entity_decode(strip_tags((string) $post->name), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $shareEncodedUrl = rawurlencode($shareUrl);
    $shareEncodedTitle = rawurlencode($shareTitle);

    $shareTargets = [
        ['label' => 'X', 'short' => 'X', 'slug' => 'x', 'url' => 'https://twitter.com/intent/tweet?url=' . $shareEncodedUrl . '&text=' . $shareEncodedTitle],
        ['label' => 'Facebook', 'short' => 'f', 'slug' => 'facebook', 'url' => 'https://www.facebook.com/sharer/sharer.php?u=' . $shareEncodedUrl],
        ['label' => 'LinkedIn', 'short' => 'in', 'slug' => 'linkedin', 'url' => 'https://www.linkedin.com/sharing/share-offsite/?url=' . $shareEncodedUrl],
        ['label' => 'WhatsApp', 'short' => 'WA', 'slug' => 'whatsapp', 'url' => 'https://api.whatsapp.com/send?text=' . $shareEncodedTitle . '%20' . $shareEncodedUrl],
        ['label' => 'Email', 'short' => '✉', 'slug' => 'email', 'url' => 'mailto:?subject=' . $shareEncodedTitle . '&body=' . $shareEncodedUrl],
    ];
@endphp

{{-- Reading progress; driven by article-tools.js and hidden when the script does not run. --}}
<div class="reading-progress" id="readingProgress" role="progressbar" aria-label="Reading progress" aria-hidden="true">
    <span class="reading-progress-bar" id="readingProgressBar"></span>
</div>

<div class="article-utilities" data-article-tools>
    <div class="article-utilities-left">
        <span class="article-read-time" title="{{ number_format($articleWordCount) }} words">
            <svg viewBox="0 0 24 24" width="15" height="15" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
            {{ $articleReadMinutes }} min read
        </span>
    </div>

    <div class="article-utilities-right">
        <button
            type="button"
            class="article-save-btn"
            data-save-article
            data-article-url="{{ $shareUrl }}"
            data-article-title="{{ $shareTitle }}"
            data-article-image="{{ $post->image ? RvMedia::getImageUrl($post->image, 'small', false, '') : '' }}"
            aria-pressed="false"
        >
            <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M6 3h12a1 1 0 0 1 1 1v17l-7-4-7 4V4a1 1 0 0 1 1-1z"/></svg>
            <span data-save-label>Save</span>
        </button>

        <details class="article-share article-share-disclosure">
            <summary>{{ __('Share') }}</summary>
            <div class="article-share-panel">
                <div class="article-share-actions">
                    <button type="button" class="article-share-native" data-share-native hidden>{{ __('Share with an app') }}</button>
                    <button type="button" class="article-share-copy" data-copy-link data-share-url="{{ $shareUrl }}" hidden>
                        <span data-copy-label>{{ __('Copy link') }}</span>
                    </button>
                    <span class="sr-only" data-copy-status role="status"></span>
                </div>
                <div class="article-share-links" aria-label="{{ __('Share on a platform') }}">
                    @foreach ($shareTargets as $target)
                        <a
                            class="article-share-link"
                            data-share-target="{{ $target['slug'] }}"
                            href="{{ $target['url'] }}"
                            target="_blank"
                            rel="noopener noreferrer nofollow"
                            aria-label="Share on {{ $target['label'] }}"
                            title="Share on {{ $target['label'] }}"
                        >{{ $target['short'] }}</a>
                    @endforeach
                </div>
            </div>
        </details>
        <div class="article-chat-slot" data-article-chat-slot></div>
    </div>
</div>

{{-- Populated client-side from the article's own headings. --}}
<nav class="article-outline" id="articleOutline" aria-label="Article outline" hidden>
    <h2 class="article-outline-title" id="articleOutlineTitle" tabindex="-1">{{ __('In this article') }}</h2>
    <ol class="article-outline-list" id="articleOutlineList"></ol>
</nav>
