/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
(function () {
    /*
     * Follow-up questions: data-show-if="field=value" is visible while that
     * answer is picked. "field=a|b" accepts either answer. Hidden fields are disabled, so they are not sent.
     */
    var conditional = Array.prototype.slice.call(document.querySelectorAll('[data-show-if]'));

    function isPicked(condition) {
        var parts = condition.split('=');
        var values = parts[1].split('|');
        return Array.prototype.some.call(document.querySelectorAll('[name="' + parts[0] + '"], [name="' + parts[0] + '[]"]'), function (input) {
            return input.checked && !input.disabled && values.indexOf(input.value) !== -1;
        });
    }

    function updateConditional() {
        // Parents come first in the document, so nested questions see the
        // disabled state their parent has just set.
        conditional.forEach(function (box) {
            var visible = isPicked(box.getAttribute('data-show-if')) && !(box.parentElement && box.parentElement.closest('[data-show-if].is-hidden'));
            box.classList.toggle('is-hidden', !visible);
            box.querySelectorAll('input, select, textarea').forEach(function (input) {
                input.disabled = !visible;
            });
        });
    }

    var wizard = document.querySelector('[data-wizard]');
    if (wizard) {
        wizard.addEventListener('change', updateConditional);
        updateConditional();
        startWizard(wizard);
    }

    function startWizard(form) {
        var steps = Array.prototype.slice.call(form.querySelectorAll('[data-wizard-step]'));
        var links = Array.prototype.slice.call(form.querySelectorAll('[data-wizard-link]'));
        var back = form.querySelector('[data-wizard-back]');
        var next = form.querySelector('[data-wizard-next]');
        var progress = form.querySelector('[data-wizard-progress]');
        var current = steps[0];

        function available() {
            return steps.filter(function (step) {
                return !step.classList.contains('is-hidden');
            });
        }

        function show(step, moveFocus) {
            current = step;
            steps.forEach(function (item) {
                item.classList.toggle('is-current', item === step);
            });
            links.forEach(function (link) {
                if (link.getAttribute('data-wizard-link') === step.id) {
                    link.setAttribute('aria-current', 'step');
                } else {
                    link.removeAttribute('aria-current');
                }
            });
            var list = available();
            back.disabled = list.indexOf(step) === 0;
            next.hidden = list.indexOf(step) === list.length - 1;
            showProgress();
            // On a phone the steps are one row that scrolls sideways.
            links.forEach(function (link) {
                if (link.hasAttribute('aria-current')) {
                    var row = link.parentElement;
                    row.scrollLeft = link.offsetLeft - (row.clientWidth - link.offsetWidth) / 2;
                }
            });
            if (moveFocus) {
                form.scrollIntoView();
                step.querySelector('h2').focus({ preventScroll: true });
            }
        }

        function showProgress() {
            var list = available();
            progress.textContent = 'Step ' + (list.indexOf(current) + 1) + ' of ' + list.length;
        }

        function move(offset) {
            var list = available();
            var target = list[list.indexOf(current) + offset];
            if (target) {
                show(target, true);
            }
        }

        links.forEach(function (link) {
            link.addEventListener('click', function (event) {
                event.preventDefault();
                show(document.getElementById(link.getAttribute('data-wizard-link')), true);
            });
        });
        back.addEventListener('click', function () { move(-1); });
        next.addEventListener('click', function () { move(1); });
        // Enter in a text field would otherwise submit from the first step.
        form.addEventListener('keydown', function (event) {
            if (event.key === 'Enter' && event.target.tagName === 'INPUT' && !next.hidden) {
                event.preventDefault();
                move(1);
            }
        });

        // Ticking "This is a game" or the health question adds a step.
        form.addEventListener('change', showProgress);

        progress.hidden = false;
        form.classList.add('is-stepped');
        form.querySelector('[data-wizard-buttons]').hidden = false;
        show(steps[0], false);
    }

    /* Editor: put draft wording before the closing sections. Saving stays manual. */
    document.querySelectorAll('[data-insert-text]').forEach(function (button) {
        button.addEventListener('click', function () {
            var box = document.querySelector(button.getAttribute('data-insert-into'));
            var text = button.getAttribute('data-insert-text').trim();
            var match = box.value.match(/^## (Changes to|Contact)/m);
            var at = match && text.indexOf('## Contact') !== 0 ? match.index : box.value.length;
            var before = box.value.slice(0, at).replace(/\s+$/, '');
            box.value = before + '\n\n' + text + '\n\n' + box.value.slice(at);
            button.disabled = true;
            button.textContent = 'Inserted, not saved yet';
            box.dispatchEvent(new Event('input', { bubbles: true }));
            box.focus();
            box.setSelectionRange(before.length + 2, before.length + 2 + text.length);
        });
    });

    var profileSelector = document.querySelector('[data-profile-selector]');
    var profileData = document.getElementById('profile-data');

    if (profileSelector && profileData) {
        var profiles = {};
        try {
            profiles = JSON.parse(profileData.textContent || '{}');
        } catch (error) {
            profiles = {};
        }

        profileSelector.addEventListener('change', function () {
            var selected = profiles[profileSelector.value];
            if (!selected) {
                return;
            }

            Object.keys(selected).forEach(function (name) {
                var input = document.querySelector('[name="' + name + '"]');
                if (input) {
                    input.value = selected[name] || '';
                }
            });
        });
    }

    /* Policy list: search by name, package or ID, and by status. */
    var filter = document.querySelector('[data-filter]');
    if (filter) {
        var words = filter.querySelector('[data-filter-text]');
        var status = filter.querySelector('[data-filter-status]');
        var applyFilter = function () {
            var wanted = words.value.trim().toLowerCase();
            var shown = 0;
            document.querySelectorAll('[data-filter-row]').forEach(function (row) {
                var match = row.getAttribute('data-filter-row').toLowerCase().indexOf(wanted) !== -1
                    && (status.value === '' || row.getAttribute('data-status') === status.value);
                row.hidden = !match;
                shown += match ? 1 : 0;
            });
            document.querySelector('[data-filter-none]').hidden = shown > 0;
        };
        filter.hidden = false;
        filter.addEventListener('input', applyFilter);
        applyFilter();
    }

    /* Row menus are plain <details>. Close them on a click elsewhere or Escape. */
    var menus = document.querySelectorAll('.row-menu');
    document.addEventListener('click', function (event) {
        menus.forEach(function (menu) {
            if (!menu.contains(event.target)) {
                menu.open = false;
            }
        });
    });
    menus.forEach(function (menu) {
        menu.addEventListener('keydown', function (event) {
            if (event.key === 'Escape' && menu.open) {
                menu.open = false;
                menu.querySelector('summary').focus();
            }
        });
    });

    document.querySelectorAll('[data-copy]').forEach(function (button) {
        var label = button.querySelector('span');
        var original = label.textContent;
        button.addEventListener('click', function () {
            var address = button.getAttribute('data-copy');
            var done = function () {
                label.textContent = 'Copied';
                window.setTimeout(function () { label.textContent = original; }, 2000);
            };
            // Browsers only offer the clipboard on https and localhost.
            if (navigator.clipboard) {
                navigator.clipboard.writeText(address).then(done, function () { window.prompt('Copy this address:', address); });
            } else {
                window.prompt('Copy this address:', address);
            }
        });
    });

    /* Editor: warn before unsaved text is lost. */
    var editor = document.querySelector('[data-unsaved]');
    if (editor) {
        var unsaved = false;
        editor.addEventListener('input', function () {
            unsaved = true;
            editor.querySelector('[data-unsaved-note]').textContent = 'Changes not saved yet';
        });
        editor.addEventListener('submit', function () { unsaved = false; });
        window.addEventListener('beforeunload', function (event) {
            if (unsaved) {
                event.preventDefault();
            }
        });
    }

    /*
     * Confirmation dialogs live here rather than in onsubmit="" attributes so
     * the Content-Security-Policy can forbid inline script entirely.
     */
    document.querySelectorAll('[data-confirm]').forEach(function (form) {
        form.addEventListener('submit', function (event) {
            if (!window.confirm(form.getAttribute('data-confirm'))) {
                event.preventDefault();
            }
        });
    });
})();
