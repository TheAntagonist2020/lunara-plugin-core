/*
 * Debrief Studio film picker. Private admin UI on the Review editor.
 *
 * Each film field holds a plain select with the saved choice. This script
 * adds the search: it asks WordPress for matching Film Dossiers and puts the
 * chosen one into that select. With no script the select still saves.
 */
(function () {
    'use strict';

    var config = window.LunaraDebriefStudio || {};
    var DELAY = 250;

    function text(value) {
        return value === null || typeof value === 'undefined' ? '' : String(value);
    }

    function string(key, fallback) {
        return (config.strings && config.strings[key]) || fallback;
    }

    function part(field, name) {
        return field ? field.querySelector('[data-lunara-debrief-movie-' + name + ']') : null;
    }

    function setStatus(field, message) {
        var status = part(field, 'status');
        if (status) {
            status.textContent = text(message);
        }
    }

    function closeResults(field) {
        var results = part(field, 'results');
        if (results) {
            results.textContent = '';
            results.hidden = true;
        }
    }

    function nextGeneration(field) {
        field._lunaraSearchGeneration = Number(field._lunaraSearchGeneration || 0) + 1;
        return field._lunaraSearchGeneration;
    }

    function request(term) {
        var body = new window.URLSearchParams();
        body.set('action', text(config.action));
        body.set('nonce', text(config.nonce));
        body.set('review_id', text(config.reviewId || 0));
        body.set('term', term);

        return window.fetch(text(config.ajaxUrl), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        }).then(function (response) {
            return response.json().then(function (payload) {
                if (!response.ok || !payload || payload.success !== true) {
                    throw new Error('search failed');
                }
                return payload.data && Array.isArray(payload.data.movies) ? payload.data.movies : [];
            });
        });
    }

    function renderResults(field, movies) {
        var results = part(field, 'results');
        if (!results) {
            return;
        }

        results.textContent = '';
        movies.forEach(function (movie) {
            var id = Number(movie && movie.id || 0);
            var item;
            var button;
            var meta;
            var details = [];

            if (!id) {
                return;
            }

            item = document.createElement('li');
            button = document.createElement('button');
            button.type = 'button';
            button.className = 'lunara-debrief-result';
            button.setAttribute('data-lunara-debrief-movie-choice', String(id));
            button.setAttribute('data-label', text(movie.label));
            button.setAttribute('data-status', text(movie.status));
            button.setAttribute('data-imdb-id', text(movie.imdb_title_id));
            button.setAttribute(
                'data-public',
                typeof movie.public !== 'undefined'
                    ? (movie.public ? '1' : '0')
                    : ((text(movie.status) === 'publish' && text(movie.imdb_title_id) !== '') ? '1' : '0')
            );
            button.textContent = text(movie.label);

            if (movie.imdb_title_id) {
                details.push(text(movie.imdb_title_id));
            }
            if (text(movie.status) === 'draft') {
                details.push(string('draft', 'Draft'));
            }
            if (details.length) {
                meta = document.createElement('span');
                meta.className = 'lunara-debrief-result-meta';
                meta.textContent = details.join(' | ');
                button.appendChild(meta);
            }

            item.appendChild(button);
            results.appendChild(item);
        });
        results.hidden = !results.children.length;
    }

    function search(field) {
        var input = part(field, 'search');
        var term = input ? text(input.value).trim() : '';
        var generation = nextGeneration(field);

        if (term.length < 2) {
            closeResults(field);
            setStatus(field, term ? string('tooShort', 'Type at least two characters, or an IMDb title ID.') : '');
            return;
        }

        setStatus(field, string('searching', 'Searching Film Dossiers...'));
        request(term).then(function (movies) {
            if (generation !== field._lunaraSearchGeneration) {
                return;
            }
            renderResults(field, movies);
            setStatus(field, movies.length
                ? string('found', 'Choose a film from the list.')
                : string('none', 'No Film Dossier matches. Check the spelling, or import the film below.'));
        }).catch(function () {
            if (generation !== field._lunaraSearchGeneration) {
                return;
            }
            closeResults(field);
            setStatus(field, string('failed', 'The search could not be completed. Refresh the editor and try again.'));
        });
    }

    function choose(field, id, label, meta) {
        var select = field.querySelector('select[data-lunara-debrief-movie]');
        var input = part(field, 'search');
        var value = String(id);
        var option;

        if (!select || !Number(id)) {
            return;
        }

        option = Array.prototype.filter.call(select.options, function (item) {
            return item.value === value;
        })[0];
        if (!option) {
            option = document.createElement('option');
            option.value = value;
            select.appendChild(option);
        }
        option.textContent = text(label);
        if (meta) {
            if (typeof meta.status === 'string') {
                option.setAttribute('data-status', meta.status);
            }
            if (typeof meta.imdbId === 'string') {
                option.setAttribute('data-imdb-id', meta.imdbId);
            }
            if (typeof meta.isPublic === 'string' && meta.isPublic !== '') {
                option.setAttribute('data-public', meta.isPublic);
            }
        }
        select.value = value;
        select.dispatchEvent(new window.Event('change', { bubbles: true }));

        // An empty search box is not an unsaved edit of its own.
        if (input) {
            input.value = '';
        }
        nextGeneration(field);
        closeResults(field);
        setStatus(field, string('selected', 'Selected. Update the Review to save it.'));
        select.focus();
    }

    function closest(event, selector) {
        var target = event.target;
        return target && typeof target.closest === 'function' ? target.closest(selector) : null;
    }

    document.addEventListener('input', function (event) {
        var input = closest(event, '[data-lunara-debrief-movie-search]');
        var field = input ? input.closest('[data-lunara-debrief-film-field]') : null;
        if (!field) {
            return;
        }

        window.clearTimeout(field._lunaraSearchTimer);
        field._lunaraSearchTimer = window.setTimeout(function () {
            search(field);
        }, DELAY);
    });

    document.addEventListener('keydown', function (event) {
        var input = closest(event, '[data-lunara-debrief-movie-search]');
        var field = closest(event, '[data-lunara-debrief-film-field]');
        var results = part(field, 'results');
        if (!field) {
            return;
        }

        if (event.key === 'Escape' && results && !results.hidden) {
            event.preventDefault();
            nextGeneration(field);
            closeResults(field);
            setStatus(field, '');
            if (part(field, 'search')) {
                part(field, 'search').focus();
            }
            return;
        }

        // Enter searches now. It must never submit the Review form.
        if (input && event.key === 'Enter' && !event.isComposing) {
            event.preventDefault();
            window.clearTimeout(field._lunaraSearchTimer);
            search(field);
        }
    });

    document.addEventListener('click', function (event) {
        var choice = closest(event, '[data-lunara-debrief-movie-choice]');
        var field = choice ? choice.closest('[data-lunara-debrief-film-field]') : null;
        if (!field) {
            return;
        }

        event.preventDefault();
        choose(
            field,
            choice.getAttribute('data-lunara-debrief-movie-choice'),
            choice.getAttribute('data-label'),
            {
                status: text(choice.getAttribute('data-status')),
                imdbId: text(choice.getAttribute('data-imdb-id')),
                isPublic: text(choice.getAttribute('data-public'))
            }
        );
    });
}());
