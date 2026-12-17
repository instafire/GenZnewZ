/* Shared by the Saved drawer in the site header and the Save button on articles. */
(function () {
    'use strict';

    var SAVED_KEY = 'gzn_saved_articles';
    var SAVED_LIMIT = 60;

    function onReady(callback) {
        if (document.readyState !== 'loading') {
            callback();
        } else {
            document.addEventListener('DOMContentLoaded', callback, { once: true });
        }
    }

    function readSaved() {
        try {
            var raw = window.localStorage.getItem(SAVED_KEY);
            var parsed = raw ? JSON.parse(raw) : [];
            return Array.isArray(parsed) ? parsed.filter(function (item) {
                if (!item || typeof item.url !== 'string' || !item.url) {
                    return false;
                }
                try {
                    return new URL(item.url, location.href).origin === location.origin;
                } catch (error) {
                    return false;
                }
            }) : [];
        } catch (error) {
            // Private browsing and disabled storage both throw; degrade to an
            // empty list rather than breaking the rest of the page.
            return [];
        }
    }

    function writeSaved(list) {
        try {
            window.localStorage.setItem(SAVED_KEY, JSON.stringify(list.slice(0, SAVED_LIMIT)));
            return true;
        } catch (error) {
            return false;
        }
    }

    function isSaved(url) {
        return readSaved().some(function (item) {
            return item && item.url === url;
        });
    }

    /* ---------------------------------------------------------------------
     * Save for later
     * ------------------------------------------------------------------- */

    function updateSaveButton(button) {
        var url = button.getAttribute('data-article-url');
        var label = button.querySelector('[data-save-label]');
        var saved = isSaved(url);

        button.setAttribute('aria-pressed', saved ? 'true' : 'false');
        button.classList.toggle('is-saved', saved);

        if (label) {
            label.textContent = saved ? 'Saved' : 'Save';
        }
    }

    function initSaveButton() {
        var button = document.querySelector('[data-save-article]');

        if (!button) {
            return;
        }

        updateSaveButton(button);
        document.addEventListener('gzn:saved-changed', function () { updateSaveButton(button); });

        button.addEventListener('click', function () {
            var url = button.getAttribute('data-article-url');
            var list = readSaved().filter(function (item) {
                return item && item.url !== url;
            });

            if (!isSaved(url)) {
                list.unshift({
                    url: url,
                    title: button.getAttribute('data-article-title') || document.title,
                    image: button.getAttribute('data-article-image') || '',
                    savedAt: Date.now(),
                });
            }

            if (!writeSaved(list)) {
                return;
            }

            document.dispatchEvent(new CustomEvent('gzn:saved-changed'));
        });
    }

    /* ---------------------------------------------------------------------
     * Saved stories drawer (rendered wherever the header mounts it)
     * ------------------------------------------------------------------- */

    function initSavedDrawer() {
        var drawer = document.getElementById('savedDrawer');

        if (!drawer) {
            return;
        }

        var list = drawer.querySelector('[data-saved-list]');
        var empty = drawer.querySelector('[data-saved-empty]');
        var countBadges = document.querySelectorAll('[data-saved-count]');

        function render() {
            var items = readSaved();

            countBadges.forEach(function (badge) {
                badge.textContent = String(items.length);
                badge.hidden = items.length === 0;
            });

            if (!list) {
                return;
            }

            list.innerHTML = '';

            if (empty) {
                empty.hidden = items.length > 0;
            }

            items.forEach(function (item) {
                var entry = document.createElement('li');
                entry.className = 'saved-item';

                var link = document.createElement('a');
                link.className = 'saved-item-link';
                link.href = item.url;

                if (item.image) {
                    var img = document.createElement('img');
                    img.className = 'saved-item-image';
                    img.src = item.image;
                    img.alt = '';
                    img.loading = 'lazy';
                    img.width = 64;
                    img.height = 48;
                    link.appendChild(img);
                }

                var title = document.createElement('span');
                title.className = 'saved-item-title';
                title.textContent = item.title;
                link.appendChild(title);

                entry.appendChild(link);

                var remove = document.createElement('button');
                remove.type = 'button';
                remove.className = 'saved-item-remove';
                remove.setAttribute('aria-label', 'Remove "' + item.title + '" from saved stories');
                remove.textContent = '×';
                remove.addEventListener('click', function () {
                    var remaining = readSaved().filter(function (candidate) {
                        return candidate.url !== item.url;
                    });
                    if (writeSaved(remaining)) {
                        document.dispatchEvent(new CustomEvent('gzn:saved-changed'));
                        if (close) close.focus();
                    }
                });

                entry.appendChild(remove);
                list.appendChild(entry);
            });
        }

        var toggle = document.querySelector('[data-saved-toggle]');
        var close = drawer.querySelector('[data-saved-close]');

        function setOpen(open) {
            drawer.hidden = !open;
            if (toggle) toggle.setAttribute('aria-expanded', String(open));
            if (open && close) close.focus();
            if (!open && toggle) toggle.focus();
        }

        if (toggle) toggle.addEventListener('click', function () { setOpen(drawer.hidden); });
        if (close) close.addEventListener('click', function () { setOpen(false); });

        render();

        document.addEventListener('gzn:saved-changed', render);
        window.addEventListener('pageshow', function (event) {
            if (event.persisted) document.dispatchEvent(new CustomEvent('gzn:saved-changed'));
        });
        window.addEventListener('storage', function (event) {
            if (event.key === SAVED_KEY || event.key === null) {
                document.dispatchEvent(new CustomEvent('gzn:saved-changed'));
            }
        });
        document.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && !drawer.hasAttribute('hidden')) {
                setOpen(false);
            }
        });
    }

    onReady(function () {
        initSaveButton();
        initSavedDrawer();
    });
}());
