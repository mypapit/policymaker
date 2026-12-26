<?php
/*
 * PolicyMaker
 * GitHub: https://github.com/mypapit/policymaker
 * Copyright (c) 2026 Mohammad Hafiz bin Ismail <mypapit@gmail.com>.
 * Licensed under the Simple 2-Clause BSD license. See LICENSE for details.
 */
declare(strict_types=1);

require_once __DIR__ . '/store_rules.php';

/* Small HTML helpers, so that wizard.php reads as a list of questions. */

function field_text(array $a, string $name, string $label, string $placeholder = '', string $help = '', string $type = 'text'): string
{
    $id = 'f_' . $name;

    return '<div class="mb-3"><label class="form-label" for="' . h($id) . '">' . h($label) . '</label>'
        . '<input class="form-control" id="' . h($id) . '" name="' . h($name) . '" type="' . h($type) . '" value="' . h($a[$name]) . '" placeholder="' . h($placeholder) . '">'
        . ($help !== '' ? '<div class="form-text">' . h($help) . '</div>' : '') . '</div>';
}

function field_switch(array $a, string $name, string $label): string
{
    $id = 'f_' . $name;

    return '<div class="form-check form-switch"><input class="form-check-input" type="checkbox" role="switch" id="' . h($id) . '" name="' . h($name) . '" value="1"' . ($a[$name] === '1' ? ' checked' : '') . '>'
        . '<label class="form-check-label fw-semibold" for="' . h($id) . '">' . h($label) . '</label></div>';
}

function field_choice(array $a, string $name, string $label): string
{
    $html = '<fieldset class="mb-3"><legend class="form-label">' . h($label) . '</legend>';
    foreach (ANSWER_CHOICES[$name] as $value => $text) {
        $id = 'f_' . $name . '_' . $value;
        $html .= '<div class="form-check"><input class="form-check-input" type="radio" id="' . h($id) . '" name="' . h($name) . '" value="' . h($value) . '"' . ($a[$name] === $value ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="' . h($id) . '">' . h($text) . '</label></div>';
    }

    return $html . '</fieldset>';
}

/* $prefix lets the classify page use the same boxes inside policies[ID]. */
function field_list(array $picked, string $name, string $label, array $options, string $prefix = ''): string
{
    $html = '<fieldset class="mb-3"><legend class="form-label">' . h($label) . '</legend><div' . (count($options) > 6 ? ' class="choices-wide"' : '') . '>';
    foreach ($options as $value => $text) {
        $full = $prefix === '' ? $name . '[]' : $prefix . '[' . $name . '][]';
        $id = 'f_' . preg_replace('/\W+/', '_', $prefix . $name . '_' . $value);
        $html .= '<div class="form-check"><input class="form-check-input" type="checkbox" id="' . h($id) . '" name="' . h($full) . '" value="' . h($value) . '"' . (in_array($value, $picked, true) ? ' checked' : '') . '>'
            . '<label class="form-check-label" for="' . h($id) . '">' . h($text) . '</label></div>';
    }

    return $html . '</div></fieldset>';
}

/*
 * Follow-up questions. assets/app.js hides them until the condition is met.
 * "field=a|b" is met by either answer.
 */
function show_if(string $condition, string ...$fields): string
{
    return '<div class="follow-up" data-show-if="' . h($condition) . '">' . implode('', $fields) . '</div>';
}

function question(string ...$parts): string
{
    return '<div class="question-row">' . implode('', $parts) . '</div>';
}

function store_names(): array
{
    return array_map(static fn (array $store): string => $store['name'] . ' (' . $store['platform'] . ')', STORES);
}

function store_badges(array $stores, bool $isGame): string
{
    $html = '';
    foreach ($stores as $key) {
        $html .= '<span class="tag"><i class="' . h(STORES[$key]['icon']) . '" aria-hidden="true"></i> ' . h(STORES[$key]['name']) . '</span>';
    }

    return $html . ($isGame ? '<span class="tag tag-game"><i class="fa-solid fa-gamepad" aria-hidden="true"></i> Game</span>' : '');
}

function audit_summary(array $audit): string
{
    $missing = count(array_filter($audit, static fn (array $item): bool => $item['status'] === 'missing'));
    $parts = [];
    if ($missing > 0) {
        $parts[] = $missing . ($missing === 1 ? ' topic' : ' topics') . ' not found';
    }
    if (in_array('mismatch', array_column($audit, 'status'), true)) {
        $parts[] = 'wrong platform in text';
    }

    return implode(', ', $parts);
}

/* $row is given in the editor, where missing topics can be inserted. */
function audit_list(array $audit, ?array $row = null): string
{
    $html = '<ul class="list-unstyled vstack gap-2 mb-0">';
    foreach ($audit as $item) {
        $found = $item['status'] === 'found';
        $note = ['found' => 'Found', 'missing' => 'Not found', 'mismatch' => 'Check the wording'][$item['status']];
        $html .= '<li><div><i class="fa-solid ' . ($found ? 'fa-circle-check text-success' : 'fa-circle-exclamation text-warning') . '"></i> ' . h($item['label']) . ' <span class="small text-secondary">' . h($note) . '</span></div>';
        if (!$found) {
            foreach ($item['sources'] as $store => $url) {
                $html .= '<a class="small me-2" href="' . h($url) . '" target="_blank" rel="noopener noreferrer">' . h(STORES[$store]['name'] ?? 'PDPA') . ' rule</a>';
            }
            $text = $row !== null && $item['can_insert'] ? suggested_section($row, $item['key']) : '';
            if ($text !== '') {
                $html .= '<button class="btn btn-sm btn-outline-secondary" type="button" data-insert-into="#content" data-insert-text="' . h($text) . '">Insert suggested section</button>';
            } elseif ($row !== null && $item['can_insert']) {
                $html .= '<span class="small">Add it to the section you already have.</span>';
            }
        }
        $html .= '</li>';
    }

    return $html . '</ul>';
}

/* Mark the lines of $text that do not appear in $other. */
function text_with_changes(string $text, string $other): string
{
    $split = static fn (string $value): array => array_map('trim', explode("\n", str_replace("\r", '', $value)));
    $known = array_flip($split($other));
    $html = '';
    foreach ($split(trim($text)) as $line) {
        $html .= $line !== '' && !isset($known[$line]) ? '<mark>' . h($line) . "</mark>\n" : h($line) . "\n";
    }

    return '<pre class="policy-compare">' . $html . '</pre>';
}
