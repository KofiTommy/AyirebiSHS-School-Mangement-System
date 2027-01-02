(function () {
    'use strict';

    var categories = {
        student: {
            'student-tasks.php': 'learning',
            'lesson-timetable-report.php': 'learning',
            'online-class.php': 'learning',
            'individual-terminal-report.php': 'learning',
            'examinationtimetablereport.php': 'learning',
            'student-attendance-report.php': 'learning',
            'academic-plan-view.php': 'learning',
            'student-course-registration.php': 'learning',
            'student-fee-payment.php': 'finance',
            'account-statements.php': 'finance',
            'student-permission-request.php': 'wellbeing',
            'student-exeat-request.php': 'wellbeing',
            'guidance-counselling.php': 'wellbeing',
            'messages.php': 'community',
            'student-chat.php': 'community',
            'clubs.php': 'community',
            'online-voting.php': 'community'
        },
        teacher: {
            'student-attendance.php': 'teaching',
            'student-attendance-report.php': 'teaching',
            'lesson-timetable-report.php': 'teaching',
            'teacher-tasks.php': 'teaching',
            'teacher-task-submissions.php': 'teaching',
            'view-teacher-subject.php': 'teaching',
            'teacher-course-registration.php': 'teaching',
            'academic-plan-view.php': 'teaching',
            'online-class.php': 'teaching',
            'student-terminal-data.php': 'teaching',
            'pta-teacher.php': 'teaching',
            'class-score-entry.php': 'assessment',
            'exam-score-entry.php': 'assessment',
            'department-result-approval.php': 'assessment',
            'upload-class-score-entry.php': 'assessment',
            'upload-exam-score-entry.php': 'assessment',
            'upload-cbe-scores.php': 'assessment',
            'terminal-report.php': 'assessment',
            'smartmark.php': 'assessment',
            'scores-report.php': 'assessment',
            'student-permission-review.php': 'wellbeing',
            'teacher-welfare-report.php': 'wellbeing',
            'guidance-counselling.php': 'wellbeing',
            'safeguarding-dashboard.php': 'wellbeing',
            'staff-permission-request.php': 'administration',
            'payments.php': 'administration',
            'online-voting.php': 'administration',
            'teacher-store-requisition.php': 'administration',
            'messages.php': 'administration'
        }
    };

    var favouriteDefaults = {
        student: ['student-tasks.php', 'lesson-timetable-report.php', 'individual-terminal-report.php', 'messages.php'],
        teacher: ['student-attendance.php', 'class-score-entry.php', 'teacher-tasks.php', 'teacher-task-submissions.php']
    };
    var favouriteLimit = 6;

    function initialiseToolGrid(grid) {
        var role = grid.getAttribute('data-portal-tool-grid') || 'student';
        var cards = Array.prototype.slice.call(grid.querySelectorAll(':scope > .student-action-card, :scope > .teacher-action-card'));
        var section = grid.closest('.student-section, .teacher-section');
        if (!section || cards.length === 0) {
            return;
        }

        var toolbar = section.querySelector('.portal-tools-toolbar');
        var footer = section.querySelector('.portal-tools-footer');
        var button = footer ? footer.querySelector('[data-portal-tools-toggle]') : null;
        var label = button ? button.querySelector('[data-portal-tools-label]') : null;
        var status = footer ? footer.querySelector('[data-portal-tools-status]') : null;
        var search = section.querySelector('[data-portal-tool-search]');
        var filters = Array.prototype.slice.call(section.querySelectorAll('[data-portal-tool-filter]'));
        var empty = section.querySelector('[data-portal-tools-empty]');
        var visibleLimit = 8;
        var expanded = false;
        var activeFilter = 'all';
        var items = [];
        var itemsByHref = {};
        var userKey = grid.getAttribute('data-portal-user') || 'current-user';
        var storageKey = 'livecampus.toolFavourites.v1.' + role + '.' + userKey;
        var favourites = [];
        var favouriteRegion;
        var favouriteList;
        var favouriteEmpty;
        var favouriteCount;
        var favouriteNote;

        function cleanTitle(card) {
            var heading = card.querySelector('h3');
            if (!heading) {
                return 'School tool';
            }
            var copy = heading.cloneNode(true);
            Array.prototype.forEach.call(copy.querySelectorAll('.student-action-card__badge, .teacher-action-card__badge'), function (badge) {
                badge.remove();
            });
            return copy.textContent.replace(/\s+/g, ' ').trim() || 'School tool';
        }

        function buildFavouriteRegion() {
            favouriteRegion = document.createElement('section');
            favouriteRegion.className = 'portal-favourites';
            favouriteRegion.setAttribute('aria-label', 'My favourite tools');
            favouriteRegion.innerHTML = '<div class="portal-favourites__heading"><div><span class="portal-eyebrow">Quick access</span><h3>My favourites</h3><p>Pin the tools you use most. Your choices are saved in this browser.</p></div><span class="portal-favourites__count" data-portal-favourites-count>0/6</span></div>' +
                '<div class="portal-favourites__list" data-portal-favourites-list></div>' +
                '<p class="portal-favourites__empty" data-portal-favourites-empty><i class="fa fa-star-o" aria-hidden="true"></i> Choose the star on any tool to add your first favourite.</p>' +
                '<p class="portal-sr-only" data-portal-favourites-note aria-live="polite"></p>';
            favouriteList = favouriteRegion.querySelector('[data-portal-favourites-list]');
            favouriteEmpty = favouriteRegion.querySelector('[data-portal-favourites-empty]');
            favouriteCount = favouriteRegion.querySelector('[data-portal-favourites-count]');
            favouriteNote = favouriteRegion.querySelector('[data-portal-favourites-note]');
            section.insertBefore(favouriteRegion, toolbar || grid);
        }

        function saveFavourites() {
            try {
                localStorage.setItem(storageKey, JSON.stringify(favourites));
            } catch (error) {
                favouriteNote.textContent = 'Favourites are available for this session, but this browser could not save them.';
            }
        }

        function readFavourites() {
            var saved = null;
            try {
                saved = localStorage.getItem(storageKey);
            } catch (error) {
                saved = null;
            }
            if (saved === null) {
                return (favouriteDefaults[role] || []).filter(function (href) {
                    return !!itemsByHref[href];
                }).slice(0, favouriteLimit);
            }
            try {
                var parsed = JSON.parse(saved);
                if (!Array.isArray(parsed)) {
                    return [];
                }
                return parsed.filter(function (href, index) {
                    return typeof href === 'string' && !!itemsByHref[href] && parsed.indexOf(href) === index;
                }).slice(0, favouriteLimit);
            } catch (error) {
                return [];
            }
        }

        function announce(message) {
            favouriteNote.textContent = '';
            window.setTimeout(function () {
                favouriteNote.textContent = message;
            }, 20);
        }

        function toggleFavourite(href) {
            var item = itemsByHref[href];
            if (!item) {
                return;
            }
            var index = favourites.indexOf(href);
            if (index >= 0) {
                favourites.splice(index, 1);
                announce(item.title + ' removed from favourites.');
            } else {
                if (favourites.length >= favouriteLimit) {
                    announce('You can pin up to six favourites. Remove one before adding another.');
                    return;
                }
                favourites.push(href);
                announce(item.title + ' added to favourites.');
            }
            saveFavourites();
            renderFavourites();
        }

        function renderFavourites() {
            favouriteList.textContent = '';
            favourites.forEach(function (href) {
                var item = itemsByHref[href];
                if (!item) {
                    return;
                }
                var wrapper = document.createElement('div');
                wrapper.className = 'portal-favourite-item';

                var link = document.createElement('a');
                link.className = 'portal-favourite-link';
                link.href = item.card.getAttribute('href');
                link.setAttribute('aria-label', 'Open ' + item.title);

                var icon = document.createElement('span');
                icon.className = 'portal-favourite-link__icon';
                var iconGlyph = document.createElement('i');
                iconGlyph.className = item.iconClass;
                iconGlyph.setAttribute('aria-hidden', 'true');
                icon.appendChild(iconGlyph);

                var title = document.createElement('span');
                title.className = 'portal-favourite-link__title';
                title.textContent = item.title;
                link.appendChild(icon);
                link.appendChild(title);

                var remove = document.createElement('button');
                remove.className = 'portal-favourite-remove';
                remove.type = 'button';
                remove.title = 'Remove ' + item.title + ' from favourites';
                remove.setAttribute('aria-label', 'Remove ' + item.title + ' from favourites');
                remove.setAttribute('aria-pressed', 'true');
                remove.innerHTML = '<i class="fa fa-star" aria-hidden="true"></i>';
                remove.addEventListener('click', function () {
                    toggleFavourite(href);
                });

                wrapper.appendChild(link);
                wrapper.appendChild(remove);
                favouriteList.appendChild(wrapper);
            });

            favouriteCount.textContent = favourites.length + '/' + favouriteLimit;
            favouriteList.hidden = favourites.length === 0;
            favouriteEmpty.hidden = favourites.length !== 0;

            items.forEach(function (item) {
                var selected = favourites.indexOf(item.href) >= 0;
                item.pin.classList.toggle('is-favourite', selected);
                item.pin.setAttribute('aria-pressed', selected ? 'true' : 'false');
                item.pin.setAttribute('aria-label', (selected ? 'Remove ' : 'Add ') + item.title + (selected ? ' from' : ' to') + ' favourites');
                item.pin.title = (selected ? 'Remove from' : 'Add to') + ' favourites';
                var glyph = item.pin.querySelector('i');
                glyph.className = selected ? 'fa fa-star' : 'fa fa-star-o';
            });
        }

        buildFavouriteRegion();

        cards.forEach(function (card) {
            var href = (card.getAttribute('href') || '').split('?')[0];
            var category = categories[role] && categories[role][href] ? categories[role][href] : (role === 'teacher' ? 'teaching' : 'learning');
            var icon = card.querySelector('.student-action-card__icon i, .teacher-action-card__icon i');
            var wrapper = document.createElement('div');
            var pin = document.createElement('button');
            var item = {
                card: card,
                wrapper: wrapper,
                pin: pin,
                href: href,
                title: cleanTitle(card),
                iconClass: icon ? icon.className : 'fa fa-th-large'
            };

            card.setAttribute('data-portal-category', category);
            card.setAttribute('data-portal-search-text', card.textContent.replace(/\s+/g, ' ').toLowerCase());
            wrapper.className = 'portal-tool-item';
            wrapper.setAttribute('data-portal-category', category);
            card.parentNode.insertBefore(wrapper, card);
            wrapper.appendChild(card);

            pin.className = 'portal-tool-pin';
            pin.type = 'button';
            pin.setAttribute('aria-pressed', 'false');
            pin.innerHTML = '<i class="fa fa-star-o" aria-hidden="true"></i>';
            pin.addEventListener('click', function () {
                toggleFavourite(href);
            });
            wrapper.appendChild(pin);
            items.push(item);
            if (!itemsByHref[href]) {
                itemsByHref[href] = item;
            }
        });

        favourites = readFavourites();

        function render() {
            var query = search ? search.value.trim().toLowerCase() : '';
            var browsing = activeFilter !== 'all' || query !== '';
            var matching = 0;
            var visible = 0;

            items.forEach(function (item, index) {
                var matchesFilter = activeFilter === 'all' || item.card.getAttribute('data-portal-category') === activeFilter;
                var matchesSearch = query === '' || item.card.getAttribute('data-portal-search-text').indexOf(query) !== -1;
                var matches = matchesFilter && matchesSearch;
                if (matches) {
                    matching++;
                }
                item.card.hidden = !matches || (!browsing && !expanded && index >= visibleLimit);
                item.wrapper.hidden = item.card.hidden;
                if (!item.card.hidden) {
                    visible++;
                }
            });

            filters.forEach(function (filterButton) {
                filterButton.setAttribute('aria-pressed', filterButton.getAttribute('data-portal-tool-filter') === activeFilter ? 'true' : 'false');
            });

            grid.hidden = matching === 0;
            if (empty) {
                empty.hidden = matching !== 0;
            }
            if (footer) {
                footer.hidden = browsing || items.length <= visibleLimit;
            }
            if (button) {
                button.setAttribute('aria-expanded', expanded ? 'true' : 'false');
            }
            if (label) {
                label.textContent = expanded ? 'Show fewer tools' : 'Show all ' + items.length + ' tools';
            }
            if (status) {
                status.textContent = browsing
                    ? visible + ' matching tool' + (visible === 1 ? '' : 's')
                    : (expanded ? items.length + ' tools shown' : 'Showing ' + Math.min(visibleLimit, items.length) + ' of ' + items.length + ' tools');
            }
        }

        if (button) {
            button.addEventListener('click', function () {
                expanded = !expanded;
                render();
            });
        }
        if (search) {
            search.addEventListener('input', render);
            search.addEventListener('search', render);
        }
        filters.forEach(function (filterButton) {
            filterButton.addEventListener('click', function () {
                activeFilter = filterButton.getAttribute('data-portal-tool-filter') || 'all';
                render();
            });
        });

        window.addEventListener('storage', function (event) {
            if (event.key === storageKey) {
                favourites = readFavourites();
                renderFavourites();
            }
        });

        renderFavourites();
        render();
    }

    function initialise() {
        document.querySelectorAll('[data-portal-tool-grid]').forEach(initialiseToolGrid);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initialise, { once: true });
    } else {
        initialise();
    }
}());
