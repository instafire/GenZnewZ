/**
 * Keyboard-operable suggestions. The underlying GET form always works,
 * including when suggestions are unavailable or JavaScript is disabled.
 */
(function () {
    'use strict';

    var RECENT_KEY = 'gzn_recent_searches';
    var RECENT_LIMIT = 5;
    var DEBOUNCE_MS = 180;
    var MIN_LENGTH = 2;

    function readRecent() {
        try {
            var list = JSON.parse(window.localStorage.getItem(RECENT_KEY) || '[]');
            return Array.isArray(list) ? list.filter(function (value) {
                return typeof value === 'string' && value.trim().length >= MIN_LENGTH;
            }).slice(0, RECENT_LIMIT) : [];
        } catch (error) {
            return [];
        }
    }

    function rememberSearch(term) {
        if (term.length < MIN_LENGTH) return;
        try {
            var list = readRecent().filter(function (item) {
                return item.toLowerCase() !== term.toLowerCase();
            });
            list.unshift(term);
            window.localStorage.setItem(RECENT_KEY, JSON.stringify(list.slice(0, RECENT_LIMIT)));
        } catch (error) {
            // Suggestions also work in a browser that disallows local storage.
        }
    }

    function init() {
        var overlay = document.getElementById('searchOverlay');
        var form = overlay && overlay.querySelector('form');
        var input = form && form.querySelector('.search-input');
        var panel = overlay && overlay.querySelector('#searchSuggest');
        if (!input || !panel) return;

        var list = panel.querySelector('[data-suggest-list]');
        var recents = panel.querySelector('[data-suggest-recents]');
        var submit = panel.querySelector('[data-suggest-submit]');
        var status = overlay.querySelector('[data-suggest-status]');
        if (!list || !recents || !submit || !status) return;

        var endpoint = panel.dataset.suggestEndpoint;
        if (!endpoint) return;
        var options = [];
        var activeIndex = -1;
        var controller = null;
        var debounceTimer = null;
        var requestSeq = 0;

        input.setAttribute('role', 'combobox');
        input.setAttribute('aria-autocomplete', 'list');
        input.setAttribute('aria-controls', list.id);
        input.setAttribute('aria-expanded', 'false');

        function clearOptions() {
            options = [];
            activeIndex = -1;
            list.replaceChildren();
            recents.replaceChildren();
            recents.hidden = true;
            submit.hidden = true;
            list.hidden = true;
            panel.hidden = true;
            input.setAttribute('aria-expanded', 'false');
            input.removeAttribute('aria-activedescendant');
            status.textContent = '';
        }

        function cancelPending() {
            window.clearTimeout(debounceTimer);
            requestSeq += 1;
            if (controller) controller.abort();
            controller = null;
            clearOptions();
        }

        function setActive(index) {
            if (options[activeIndex]) {
                options[activeIndex].classList.remove('is-active');
                options[activeIndex].setAttribute('aria-selected', 'false');
            }
            activeIndex = (index + options.length) % options.length;
            var option = options[activeIndex];
            option.classList.add('is-active');
            option.setAttribute('aria-selected', 'true');
            input.setAttribute('aria-activedescendant', option.id);
            option.scrollIntoView({ block: 'nearest' });
        }

        function label(text) {
            var section = document.createElement('div');
            section.className = 'search-suggest-section';
            section.textContent = text;
            return section;
        }

        function renderGroup(title, data) {
            var group = document.createElement('div');
            group.setAttribute('role', 'group');
            group.setAttribute('aria-label', title);
            var heading = label(title);
            heading.setAttribute('aria-hidden', 'true');
            group.appendChild(heading);

            data.forEach(function (item) {
                if (!item || typeof item.title !== 'string' || typeof item.url !== 'string' || !item.url) return;
                var destination;
                try { destination = new URL(item.url, window.location.href); }
                catch (error) { return; }
                if (destination.origin !== window.location.origin) return;

                var index = options.length;
                var option = document.createElement('a');
                option.className = 'search-suggest-option';
                option.id = list.id + '-option-' + index;
                option.href = destination.href;
                option.tabIndex = -1;
                option.setAttribute('role', 'option');
                option.setAttribute('aria-selected', 'false');

                var badge = document.createElement('span');
                badge.className = 'search-suggest-badge search-suggest-badge--' + (item.type === 'category' ? 'category' : 'post');
                badge.textContent = item.type === 'category' ? 'Topic' : 'Story';
                option.appendChild(badge);
                var text = document.createElement('span');
                text.className = 'search-suggest-title';
                text.textContent = item.title;
                option.appendChild(text);
                if (item.meta) {
                    var meta = document.createElement('span');
                    meta.className = 'search-suggest-meta';
                    meta.textContent = item.meta;
                    option.appendChild(meta);
                }

                option.addEventListener('click', function () { rememberSearch(input.value.trim()); });
                options.push(option);
                group.appendChild(option);
            });

            if (group.children.length > 1) list.appendChild(group);
        }

        function render(payload) {
            clearOptions();
            var typed = input.value.trim();

            if (!typed) {
                var recent = readRecent();
                if (recent.length) {
                    recents.appendChild(label('Recent searches'));
                    var row = document.createElement('div');
                    row.className = 'search-suggest-recents';
                    recent.forEach(function (term) {
                        var chip = document.createElement('button');
                        chip.type = 'button';
                        chip.className = 'search-suggest-chip';
                        chip.textContent = term;
                        chip.addEventListener('click', function () {
                            input.value = term;
                            submitForm();
                        });
                        row.appendChild(chip);
                    });
                    recents.appendChild(row);
                    recents.hidden = false;
                }
                renderGroup('Topics to explore', Array.isArray(payload.trending) ? payload.trending : []);
            } else {
                renderGroup('Suggestions', Array.isArray(payload.suggestions) ? payload.suggestions : []);
            }

            submit.textContent = typed ? 'Search all stories for “' + typed + '”' : 'Browse the archive';
            submit.hidden = false;
            list.hidden = options.length === 0;
            panel.hidden = false;
            input.setAttribute('aria-expanded', String(options.length > 0));
            if (typed.length >= MIN_LENGTH) {
                status.textContent = options.length
                    ? options.length + (options.length === 1 ? ' suggestion available' : ' suggestions available')
                    : 'No matching suggestions. You can still search the archive.';
            }
        }

        function submitForm() {
            if (typeof form.requestSubmit === 'function') form.requestSubmit();
            else {
                rememberSearch(input.value.trim());
                form.submit();
            }
        }

        function fetchSuggestions(term) {
            var seq = ++requestSeq;
            var request = { headers: { Accept: 'application/json' } };
            if (typeof AbortController === 'function') {
                controller = new AbortController();
                request.signal = controller.signal;
            }

            fetch(endpoint + '?q=' + encodeURIComponent(term), request)
                .then(function (response) { return response.ok ? response.json() : null; })
                .then(function (payload) {
                    if (payload && seq === requestSeq) render(payload);
                })
                .catch(function () {
                    // The still-editable input can submit a full search.
                });
        }

        function refresh() {
            cancelPending();
            var term = input.value.trim();
            if (term.length >= MIN_LENGTH || !term) {
                debounceTimer = window.setTimeout(function () { fetchSuggestions(term); }, DEBOUNCE_MS);
            }
        }

        input.addEventListener('input', refresh);
        input.addEventListener('keydown', function (event) {
            if (event.isComposing) return;
            if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && options.length) {
                event.preventDefault();
                setActive(activeIndex === -1
                    ? (event.key === 'ArrowDown' ? 0 : options.length - 1)
                    : activeIndex + (event.key === 'ArrowDown' ? 1 : -1));
            } else if (event.key === 'Enter' && options[activeIndex]) {
                event.preventDefault();
                options[activeIndex].click();
            }
        });
        form.addEventListener('submit', function () { rememberSearch(input.value.trim()); });
        submit.addEventListener('click', submitForm);

        document.addEventListener('gzn:search-opened', refresh);
        document.addEventListener('gzn:search-closed', cancelPending);
    }

    if (document.readyState !== 'loading') init();
    else document.addEventListener('DOMContentLoaded', init, { once: true });
}());
