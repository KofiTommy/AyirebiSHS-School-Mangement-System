(function () {
    'use strict';

    var page = document.querySelector('.student-id-card-page');
    var grid = document.getElementById('student-id-card-grid');
    if (!page || !grid) {
        return;
    }

    var cards = Array.prototype.slice.call(grid.querySelectorAll('[data-student-card]'));
    var selectedTotal = document.getElementById('student-id-selected-total');
    var selectedPdfButton = document.getElementById('student-id-download-selected');
    var printButton = document.getElementById('student-id-print-selected');
    var selectAllButton = document.getElementById('student-id-select-all');
    var clearButton = document.getElementById('student-id-clear-selection');
    var searchInput = document.getElementById('student-id-card-search');
    var searchEmpty = document.getElementById('student-id-card-search-empty');
    var feedback = document.getElementById('student-id-card-feedback');
    var pdfForm = document.getElementById('student-id-pdf-form');
    var activeSide = 'front';

    function setFeedback(message, isError) {
        if (!feedback) {
            return;
        }
        feedback.textContent = message || '';
        feedback.classList.toggle('is-error', Boolean(isError));
    }

    function checkedCards() {
        return cards.filter(function (unit) {
            var checkbox = unit.querySelector('input[type="checkbox"]');
            return checkbox && checkbox.checked;
        });
    }

    function updateSelection() {
        var count = checkedCards().length;
        cards.forEach(function (unit) {
            var checkbox = unit.querySelector('input[type="checkbox"]');
            unit.classList.toggle('is-selected', Boolean(checkbox && checkbox.checked));
        });
        if (selectedTotal) {
            selectedTotal.textContent = String(count);
        }
        if (selectedPdfButton) {
            selectedPdfButton.disabled = count === 0;
        }
        if (printButton) {
            printButton.disabled = count === 0;
        }
        return count;
    }

    function requireSelection() {
        if (updateSelection() > 0) {
            return true;
        }
        setFeedback('Select at least one student first, or use Full class PDF.', true);
        return false;
    }

    cards.forEach(function (unit) {
        var checkbox = unit.querySelector('input[type="checkbox"]');
        if (checkbox) {
            checkbox.addEventListener('change', function () {
                updateSelection();
                setFeedback('');
            });
        }
    });

    if (selectAllButton) {
        selectAllButton.addEventListener('click', function () {
            cards.forEach(function (unit) {
                var checkbox = unit.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    checkbox.checked = true;
                }
            });
            updateSelection();
            setFeedback(cards.length + ' student(s) selected.');
        });
    }

    if (clearButton) {
        clearButton.addEventListener('click', function () {
            cards.forEach(function (unit) {
                var checkbox = unit.querySelector('input[type="checkbox"]');
                if (checkbox) {
                    checkbox.checked = false;
                }
            });
            updateSelection();
            setFeedback('Selection cleared.');
        });
    }

    document.querySelectorAll('[data-show-side]').forEach(function (button) {
        button.addEventListener('click', function () {
            activeSide = button.getAttribute('data-show-side') === 'back' ? 'back' : 'front';
            page.classList.toggle('show-card-backs', activeSide === 'back');
            document.querySelectorAll('[data-show-side]').forEach(function (sideButton) {
                sideButton.setAttribute('aria-pressed', sideButton === button ? 'true' : 'false');
            });
            setFeedback(activeSide === 'back' ? 'Showing card backs with verification QR codes.' : 'Showing card fronts.');
        });
    });

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            var query = searchInput.value.toLowerCase().trim();
            var visible = 0;
            cards.forEach(function (unit) {
                var matches = query === '' || (unit.getAttribute('data-search') || '').indexOf(query) !== -1;
                unit.hidden = !matches;
                if (matches) {
                    visible += 1;
                }
            });
            if (searchEmpty) {
                searchEmpty.hidden = visible !== 0;
            }
        });
    }

    if (pdfForm) {
        pdfForm.addEventListener('submit', function (event) {
            var submitter = event.submitter;
            if (submitter && submitter.name === 'all_students') {
                setFeedback('Preparing the full class PDF…');
                return;
            }
            if (!requireSelection()) {
                event.preventDefault();
                return;
            }
            setFeedback('Preparing the selected student PDF…');
        });
    }

    if (printButton) {
        printButton.addEventListener('click', function () {
            if (!requireSelection()) {
                return;
            }
            setFeedback('Opening the print dialog. Choose actual size / 100% scale for CR80 output.');
            window.print();
        });
    }

    function waitForImages(card) {
        var images = Array.prototype.slice.call(card.querySelectorAll('img'));
        return Promise.all(images.map(function (image) {
            if (image.complete && image.naturalWidth > 0) {
                return typeof image.decode === 'function' ? image.decode().catch(function () {}) : Promise.resolve();
            }
            return new Promise(function (resolve) {
                image.addEventListener('load', resolve, { once: true });
                image.addEventListener('error', resolve, { once: true });
            });
        }));
    }

    grid.querySelectorAll('[data-download-png]').forEach(function (button) {
        button.addEventListener('click', async function () {
            var unit = button.closest('[data-student-card]');
            var card = unit ? unit.querySelector('[data-card-side="' + activeSide + '"]') : null;
            if (!card) {
                setFeedback('The selected card side could not be found.', true);
                return;
            }
            if (typeof window.htmlToImage === 'undefined' || typeof window.htmlToImage.toPng !== 'function') {
                setFeedback('PNG export is unavailable. Reload the page and try again.', true);
                return;
            }

            var studentId = button.getAttribute('data-student-id') || 'student';
            var originalHtml = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<i class="fa fa-circle-o-notch fa-spin" aria-hidden="true"></i><span>Wait</span>';
            setFeedback('Rendering ' + studentId + ' ' + activeSide + ' side as PNG…');

            try {
                await waitForImages(card);
                var pixelRatio = Math.max(3, Math.ceil(1011 / Math.max(card.offsetWidth, 1)));
                var dataUrl = await window.htmlToImage.toPng(card, {
                    backgroundColor: '#f8fafb',
                    cacheBust: true,
                    pixelRatio: pixelRatio,
                    skipFonts: true
                });
                var link = document.createElement('a');
                link.download = studentId.replace(/[^a-z0-9_-]+/gi, '-') + '-' + activeSide + '.png';
                link.href = dataUrl;
                document.body.appendChild(link);
                link.click();
                link.remove();
                setFeedback(studentId + ' ' + activeSide + ' side downloaded as PNG.');
            } catch (error) {
                console.error('Student ID card PNG export failed:', error);
                setFeedback('PNG export failed. Reload the page or use the PDF download instead.', true);
            } finally {
                button.disabled = false;
                button.innerHTML = originalHtml;
            }
        });
    });

    updateSelection();
}());
