/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
(function () {
    /*
     * Follow-up questions: data-show-if="field=value" is visible while that
     * answer is picked. Hidden fields are disabled, so they are not sent.
     */
    var conditional = Array.prototype.slice.call(document.querySelectorAll('[data-show-if]'));

    function isPicked(condition) {
        var parts = condition.split('=');
        return Array.prototype.some.call(document.querySelectorAll('[name="' + parts[0] + '"], [name="' + parts[0] + '[]"]'), function (input) {
            return input.checked && !input.disabled && input.value === parts[1];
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
            if (moveFocus) {
                form.scrollIntoView();
                step.querySelector('h2').focus({ preventScroll: true });
            }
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
