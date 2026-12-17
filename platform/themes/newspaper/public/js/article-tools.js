/**
 * Article reading tools: progress bar, auto outline and sharing.
 *
 * Everything is progressive enhancement — with this script absent the article
 * still reads correctly, it just loses the progress bar, outline and copy-link
 * feedback. Saved stories are shared with the header in saved-stories.js.
 */
(function () {
    'use strict';

    var MIN_OUTLINE_HEADINGS = 3;

    function onReady(callback) {
        if (document.readyState !== 'loading') {
            callback();
        } else {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
        }
    }

    /* ---------------------------------------------------------------------
     * Reading progress
     * ------------------------------------------------------------------- */

    function initReadingProgress() {
        var bar = document.getElementById('readingProgressBar');
        var wrapper = document.getElementById('readingProgress');
        var article = document.querySelector('.article-body');

        if (!bar || !wrapper || !article) {
            return;
        }

        wrapper.setAttribute('aria-hidden', 'false');

        var ticking = false;

        function update() {
            ticking = false;

            var rect = article.getBoundingClientRect();
            var scrollTop = window.pageYOffset || document.documentElement.scrollTop;
            var articleTop = rect.top + scrollTop;
            var articleHeight = article.offsetHeight;
            var viewportHeight = window.innerHeight;

            // Progress completes as the end of the body reaches the bottom of
            // the viewport, which is when a reader has actually finished it.
            var travelled = scrollTop + viewportHeight - articleTop;
            var total = articleHeight;

            if (total <= 0) {
                return;
            }

            var ratio = travelled / total;

            if (ratio < 0) {
                ratio = 0;
            }

            if (ratio > 1) {
                ratio = 1;
            }

            var percent = Math.round(ratio * 100);
            bar.style.width = percent + '%';
            wrapper.setAttribute('aria-valuenow', String(percent));
        }

        function requestUpdate() {
            if (ticking) {
                return;
            }

            ticking = true;
            window.requestAnimationFrame(update);
        }

        window.addEventListener('scroll', requestUpdate, { passive: true });
        window.addEventListener('resize', requestUpdate);
        update();
    }

    /* ---------------------------------------------------------------------
     * Auto outline
     * ------------------------------------------------------------------- */

    function slugify(text) {
        return text
            .toLowerCase()
            .replace(/[^\w\s-]/g, '')
            .trim()
            .replace(/\s+/g, '-')
            .slice(0, 60) || 'section';
    }

    function initOutline() {
        var nav = document.getElementById('articleOutline');
        var list = document.getElementById('articleOutlineList');
        var article = document.querySelector('.article-body');

        if (!nav || !list || !article) {
            return;
        }

        var headings = Array.prototype.slice
            .call(article.querySelectorAll('h2, h3'))
            .filter(function (heading) {
                return heading.textContent.trim().length > 0;
            });

        // A two-heading story does not need a table of contents; showing one
        // adds noise above the fold.
        if (headings.length < MIN_OUTLINE_HEADINGS) {
            return;
        }

        var usedIds = new Set();

        headings.forEach(function (heading, index) {
            var id = heading.id;

            if (!id || usedIds.has(id) || document.getElementById(id) !== heading) {
                id = slugify(heading.textContent);
                var base = id;
                var suffix = 2;

                while (usedIds.has(id) || document.getElementById(id)) {
                    id = base + '-' + suffix;
                    suffix += 1;
                }

                heading.id = id;
            }

            usedIds.add(id);
            // Native fragment navigation can focus the heading without adding
            // another stop to every keyboard Tab sequence.
            if (!heading.hasAttribute('tabindex')) {
                heading.setAttribute('tabindex', '-1');
            }

            var item = document.createElement('li');
            item.className = 'article-outline-item' + (heading.tagName === 'H3' ? ' article-outline-item--sub' : '');

            var link = document.createElement('a');
            link.href = '#' + encodeURIComponent(id);
            link.className = 'article-outline-link';
            link.textContent = heading.textContent.trim();
            link.setAttribute('data-outline-index', String(index));
            link.addEventListener('click', function (event) {
                if (!event.defaultPrevented && !event.metaKey && !event.ctrlKey && !event.altKey && !event.shiftKey) {
                    heading.focus({ preventScroll: true });
                    setActive(index);
                }
            });

            item.appendChild(link);
            list.appendChild(item);
        });

        nav.hidden = false;
        var backToContents = document.querySelector('[data-outline-back]');
        if (backToContents) backToContents.hidden = false;

        // Track which section the reader is in using the headings themselves,
        // so the highlight matches what is on screen.
        var links = Array.prototype.slice.call(list.querySelectorAll('.article-outline-link'));
        var current = -1;

        function setActive(index) {
            if (index === current) {
                return;
            }

            if (links[current]) {
                links[current].classList.remove('is-active');
                links[current].removeAttribute('aria-current');
            }

            current = index;

            if (links[current]) {
                links[current].classList.add('is-active');
                links[current].setAttribute('aria-current', 'location');
            }
        }

        // Return to an existing URL fragment even when this script generated
        // the ID after the browser initially looked for it.
        function syncHash() {
            var id;
            try {
                id = decodeURIComponent(window.location.hash.slice(1));
            } catch (error) {
                return;
            }
            if (!id) return;
            var index = headings.findIndex(function (heading) { return heading.id === id; });
            if (index === -1) return;
            setActive(index);
            var heading = headings[index];
            var top = heading.getBoundingClientRect().top;
            if (top < 0 || top > window.innerHeight) heading.scrollIntoView();
        }
        window.addEventListener('hashchange', syncHash);
        if (document.readyState === 'complete') syncHash();
        else window.addEventListener('load', syncHash, { once: true });

        if ('IntersectionObserver' in window) {
            var observer = new IntersectionObserver(
                function (entries) {
                    entries.forEach(function (entry) {
                        if (entry.isIntersecting) setActive(headings.indexOf(entry.target));
                    });
                },
                { rootMargin: '-18% 0px -72% 0px', threshold: 0 }
            );
            headings.forEach(function (heading) { observer.observe(heading); });
        }
    }

    /* ---------------------------------------------------------------------
     * Sharing
     * ------------------------------------------------------------------- */

    function initShare() {
        var nativeButton = document.querySelector('[data-share-native]');
        var container = document.querySelector('[data-article-tools]');

        if (!container) {
            return;
        }

        var chatSlot = container.querySelector('[data-article-chat-slot]');
        var chatWidget = document.getElementById('gzn-news-chat');
        if (chatSlot && chatWidget) chatSlot.appendChild(chatWidget);

        if (nativeButton && typeof navigator.share === 'function') {
            nativeButton.hidden = false;

            nativeButton.addEventListener('click', function () {
                var title = document.title;

                navigator
                    .share({ title: title, url: container.querySelector('[data-share-url]').dataset.shareUrl })
                    .catch(function () {
                        // A cancelled share sheet rejects; that is not an error
                        // worth surfacing.
                    });
            });
        }

        var copyButton = document.querySelector('[data-copy-link]');

        if (!copyButton) {
            return;
        }

        var label = copyButton.querySelector('[data-copy-label]');
        var original = label ? label.textContent : '';
        var status = container.querySelector('[data-copy-status]');
        var restoreLabel;
        copyButton.hidden = false;

        copyButton.addEventListener('click', function () {
            var announce = function (message) {
                if (status) status.textContent = message;
                if (!label) return;
                window.clearTimeout(restoreLabel);
                label.textContent = message;
                restoreLabel = window.setTimeout(function () {
                    label.textContent = original;
                    if (status) status.textContent = '';
                }, 2000);
            };

            var url = copyButton.dataset.shareUrl || window.location.href.split('#')[0];

            var fallbackCopy = function () {
                var field = document.createElement('textarea');
                field.value = url;
                field.setAttribute('readonly', 'readonly');
                field.style.position = 'fixed';
                field.style.opacity = '0';
                document.body.appendChild(field);
                field.select();

                var copied = false;

                try {
                    copied = document.execCommand('copy');
                } catch (error) {
                    copied = false;
                }

                document.body.removeChild(field);
                copyButton.focus();
                announce(copied ? 'Copied' : 'Copy unavailable');
            };

            if (navigator.clipboard && window.isSecureContext) {
                navigator.clipboard.writeText(url).then(function () {
                    announce('Copied');
                }, fallbackCopy);

                return;
            }

            fallbackCopy();
        });
    }

    onReady(function () {
        initReadingProgress();
        initOutline();
        initShare();
    });
}());
