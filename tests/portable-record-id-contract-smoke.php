<?php
define('ABSPATH', __DIR__ . '/');
require_once dirname(__DIR__) . '/includes/class-flzags-course-csv.php';
require_once dirname(__DIR__) . '/includes/class-flzags-registration-csv.php';
foreach (array(FLZAGS_Course_CSV::course_header(), FLZAGS_Course_CSV::slot_header(), FLZAGS_Registration_CSV::header()) as $header) {
	if (!in_array('Datensatz-ID', $header, true)) {
		throw new RuntimeException('Der CSV-Export besitzt keine portable Datensatz-ID.');
	}
}
echo "OK: AG CSV record IDs\n";
