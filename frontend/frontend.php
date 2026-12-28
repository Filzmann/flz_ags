<?php

defined('ABSPATH') || exit;

/**
 * Frontend-Renderer für öffentliche AG-Ausgaben.
 *
 * Frontend-Controller geben nur Daten weiter; das Markup liegt unter
 * `templates/frontend-*`.
 *
 * @param array<string,mixed> $vars Template-Variablen.
 */
function flzags_render_frontend_template(string $template, array $vars = array()): void
{
    flzags_render_template('frontend-' . $template, $vars);
}

/**
 * Rendert ein Frontend-Template als String.
 *
 * @param array<string,mixed> $vars Template-Variablen.
 */
function flzags_get_frontend_template(string $template, array $vars = array()): string
{
    return flzags_get_template('frontend-' . $template, $vars);
}

/**
 * Rendert die öffentlichen Filter für Listen oder Anmeldeformular.
 */
function flzags_render_frontend_filters(bool $include_classes, array $courses = array()): void
{
    flzags_render_frontend_template('filters', array(
        'include_classes' => $include_classes,
        'courses' => $courses,
    ));
}

/**
 * Rendert eine öffentliche AG-Karte.
 */
function flzags_render_course_card(object $course): void
{
    $card_args = flzags_course_card_args($course);
    $filter_attrs = isset($card_args['attrs']) && is_array($card_args['attrs']) ? $card_args['attrs'] : array();
    unset($card_args['attrs']);
    $registration_html = (string) ($course->registration_html ?? '');
    $registration_panel_html = '';

    if ($registration_html !== '') {
        $registration_panel_html = flzlib_ui()->floating_action_panel(array(
            'id' => 'flz-ags-list-registration-' . (int) $course->id,
            'title' => 'AG-Anmeldung: ' . (string) $course->title,
            'button_label' => 'Anmeldung',
            'button_icon' => 'view',
            'button_variant' => 'primary',
            'content' => $registration_html,
            'open' => !empty($course->registration_panel_open),
            'class' => 'flz-ags-registration-panel flz-ags-card-registration-panel',
        ));
    }

    flzags_render_frontend_template('course-card', array(
        'card_args' => $card_args,
        'filter_attrs' => $filter_attrs,
        'registration_panel_html' => $registration_panel_html,
    ));
}

/**
 * Bereitet die zentrale Kartenkomponente für eine öffentliche AG auf.
 *
 * @return array<string,mixed>
 */
function flzags_course_card_args(object $course): array
{
    $stats = flzags_course_slot_stats((array) ($course->slots ?? array()));
    $target = $course->only_grade_7
        ? 'nur Klasse 7'
        : flzags_allowed_grades_label((string) $course->allowed_grades);
    $allowed_grades = flzags_sanitize_allowed_grades((string) $course->allowed_grades);
    $grade_keys = $allowed_grades !== '' ? array_map('intval', explode(',', $allowed_grades)) : array();
    $sort_grade = !empty($course->only_grade_7) ? 7 : (!empty($grade_keys) ? min($grade_keys) : 0);
    $search_text = implode(' ', array(
        (string) $course->title,
        (string) $course->category,
        (string) $course->leader_name,
        (string) $course->short_description,
        $target,
        implode(' ', $stats['slot_lines']),
    ));

    return array(
        'class'     => 'flz-ags-card flz-ags-course-card',
        'attrs'     => flzags_course_card_attrs($course, $stats['weekdays'], $search_text, $sort_grade, $stats['sort_weekday'], $stats['all_full']),
        'image_url' => flzags_course_image_url($course->image_url ?? ''),
        'image_alt' => (string) $course->title,
        'title'     => (string) $course->title,
        'text'      => (string) $course->short_description,
        'meta'      => flzags_course_card_meta($course, $target, $stats['slot_lines'], $stats['total_max'], $stats['total_free']),
        'badge'     => $stats['all_full'] ? 'ausgebucht' : '',
        'actions'   => flzags_course_card_actions($course, $stats['all_full']),
    );
}

/**
 * Aggregiert Slot-Informationen einer AG: Wochentage, Anzeigezeilen, Platztotals und Ausgebucht-Status.
 *
 * @param object[] $slots Kursslots.
 * @return array{weekdays: array<int,string>, slot_lines: array<int,string>, total_max: int, total_free: int, all_full: bool, sort_weekday: int}
 */
function flzags_course_slot_stats(array $slots): array
{
    $weekdays = array();
    $slot_lines = array();
    $total_max = 0;
    $total_free = 0;
    $all_full = true;

    foreach ($slots as $slot) {
        $taken = FLZAGS_Registration::count_by(array('slot_id' => (int) $slot->id, 'status' => 'active'));
        $max = (int) $slot->max_participants;
        $free = $max > 0 ? max(0, $max - $taken) : null;
        $weekdays[] = (string) $slot->weekday;
        $slot_lines[] = flzags_weekday_label($slot->weekday)
            . ', '
            . flzags_format_time($slot->start_time)
            . '–'
            . flzags_format_time($slot->end_time);

        if ($max > 0) {
            $total_max += $max;
            $total_free += (int) $free;
            if ($free > 0) {
                $all_full = false;
            }
        } else {
            $all_full = false;
        }
    }

    return array(
        'weekdays'     => $weekdays,
        'slot_lines'   => $slot_lines,
        'total_max'    => $total_max,
        'total_free'   => $total_free,
        'all_full'     => $all_full,
        'sort_weekday' => !empty($weekdays) ? min(array_map('intval', $weekdays)) : 99,
    );
}

/**
 * Baut die Meta-Zeilen der AG-Karte.
 *
 * @param array<int,string> $slot_lines Slot-Anzeigezeilen.
 * @return array<string,string>
 */
function flzags_course_card_meta(object $course, string $target, array $slot_lines, int $total_max, int $total_free): array
{
    $meta = array();
    if (!empty($course->category)) {
        $meta['Bereich'] = $course->category;
    }
    if (!empty($course->leader_name)) {
        $meta['Leitung'] = $course->leader_name;
    }
    $meta['Zielgruppe'] = $target;
    $meta['Termine'] = implode(' | ', $slot_lines);
    $meta['Plätze'] = $total_max > 0 ? $total_free . ' frei von ' . $total_max : 'keine Begrenzung hinterlegt';
    return $meta;
}

/**
 * Baut die Aktionsschaltflächen der AG-Karte.
 *
 * @return array<int,array<string,mixed>>
 */
function flzags_course_card_actions(object $course, bool $all_full): array
{
    $actions = array();
    $detail_page_id = flzags_course_detail_page_id($course);
    $detail_url = flzags_course_detail_url($course);
    if ($detail_url !== '') {
        $has_detail_registration = $detail_page_id > 0 && !$all_full && !empty($course->registration_open);
        $label = $has_detail_registration ? 'Details und Anmeldung' : 'Details anzeigen';
        $actions[] = array(
            'href'     => $detail_url,
            'label'    => $label,
            'variant'  => $has_detail_registration ? 'primary' : 'secondary',
            'icon'     => 'view',
            'icon_alt' => $label,
        );
    }
    return $actions;
}

/**
 * Baut die data-Attribute der AG-Karte.
 *
 * @param array<int,string> $weekdays Wochentage der Slots.
 * @return array<string,mixed>
 */
function flzags_course_card_attrs(object $course, array $weekdays, string $search_text, int $sort_grade, int $sort_weekday, bool $all_full): array
{
    return array(
        'data-flz-ags-filter-item' => true,
        'data-weekdays'            => implode(',', array_values(array_unique($weekdays))),
        'data-only-grade-7'        => (int) $course->only_grade_7,
        'data-allowed-grades'      => $course->allowed_grades,
        'data-full'                => $all_full ? '1' : '0',
        'data-leader'              => (string) $course->leader_name,
        'data-category'            => (string) $course->category,
        'data-search'              => $search_text,
        'data-sort-default'        => (int) $course->sort_order,
        'data-sort-title'          => (string) $course->title,
        'data-sort-category'       => (string) $course->category,
        'data-sort-grade'          => $sort_grade,
        'data-sort-leader'         => (string) $course->leader_name,
        'data-sort-weekday'        => $sort_weekday,
    );
}
