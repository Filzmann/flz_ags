<?php
/**
 * Read-only REST-Schnittstelle (öffentliche AG-/Slot-Übersicht, keine Anmeldedaten).
 */

defined('ABSPATH') || exit;

function flz_ags_register_rest_routes(): void
{
    register_rest_route('flz/v1', '/ags/courses', array(
        'methods'             => 'GET',
        'permission_callback' => '__return_true',
        'callback'            => 'flz_ags_rest_courses',
        'args'                => array(
            'school_year' => array(
                'required'            => false,
                'type'                => 'string',
                'sanitize_callback'   => 'sanitize_text_field',
                'validate_callback'   => static function ($value): bool {
                    return (bool) preg_match('/^\d{4}\/\d{4}(-\d)?$/', (string) $value);
                },
            ),
        ),
    ));
}
add_action('rest_api_init', 'flz_ags_register_rest_routes');

function flz_ags_rest_courses(WP_REST_Request $request): WP_REST_Response
{
    $school_year = $request->get_param('school_year');
    if (empty($school_year)) {
        $school_year = (string) get_option('flz_ags_current_school_year', '');
    }
    $courses = FLZ_AGS_Course::find_for_school_year($school_year, true);
    $out = array();
    foreach ($courses as $course) {
        $slots = FLZ_AGS_Slot::get_all_by(array('course_id' => $course->id, 'is_active' => 1), 'sort_order', 'ASC');
        $slot_data = array();
        foreach ($slots as $slot) {
            $slot_data[] = array(
                'id'               => (int) $slot->id,
                'weekday'          => (int) $slot->weekday,
                'start_time'       => $slot->start_time,
                'end_time'         => $slot->end_time,
                'room'             => $slot->room,
                'max_participants' => (int) $slot->max_participants,
                'reserved'         => FLZ_AGS_Registration::count_by(array('slot_id' => $slot->id, 'status' => 'active')),
            );
        }
        $out[] = array(
            'id'                => (int) $course->id,
            'title'             => $course->title,
            'slug'              => $course->slug,
            'school_year'       => $course->school_year,
            'category'          => $course->category,
            'short_description' => $course->short_description,
            'image_url'         => $course->image_url,
            'allowed_grades'    => $course->allowed_grades,
            'registration_open' => (int) $course->registration_open,
            'slots'             => $slot_data,
        );
    }
    return rest_ensure_response($out);
}
