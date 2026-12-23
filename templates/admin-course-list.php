<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$ui = flzlib_ui();
$leader_options = array();
$category_options = array();
foreach ((array) $courses as $course_option) {
	$leader_option = trim((string) ($course_option->leader_name ?? ''));
	$category_option = trim((string) ($course_option->category ?? ''));
	if ($leader_option !== '') {
		$leader_options[$leader_option] = $leader_option;
	}
	if ($category_option !== '') {
		$category_options[$category_option] = $category_option;
	}
}
natcasesort($leader_options);
natcasesort($category_options);
?>
<div data-flz-ags-admin-list>
<div class="flz-ags-admin-toolbar">
	<div class="flz-ags-admin-toolbar__actions">
		<?php echo wp_kses($ui->button_new(array('href' => flzags_admin_url(array('page' => 'flz-ags', 'action' => 'new')), 'label' => 'Neue AG anlegen')), flzlib_ui_components_kses_allowed_html()) ?>
		<?php echo wp_kses($ui->button_view(array('href' => flzags_admin_url(array('page' => 'flz-ags-demo')), 'label' => 'Demo-Setup anzeigen')), flzlib_ui_components_kses_allowed_html()) ?>

		<details class="flz-ags-csv-details">
			<summary>CSV-Import und -Export</summary>
			<section class="flz-ui-panel flz-ui-csv-panel">
				<h3 class="flz-ui-panel__title">AGs und Termine als CSV</h3>
				<p class="flz-ui-panel__description">AG-Stammdaten und Termine werden getrennt heruntergeladen, damit beide Dateien übersichtlich in Excel bearbeitet werden können. Bestehende kombinierte Sicherungsdateien bleiben beim Import lesbar.</p>
				<p class="flz-ui-csv-panel__format"><strong>AG-Format:</strong> <code>Zeitraum; AG; Kurzbeschreibung; Beschreibung; Bild-URL; Detailseite; Kategorie; AG-Leitung; Jahrgänge; Nur Klasse 7; Aktiv; Sichtbar; Anmeldung offen; Sortierung; Datensatz-ID</code></p>
				<p class="flz-ui-csv-panel__format-description"><strong>Zeitraum</strong>: Schuljahr (z. B. 2026/2027). <strong>AG</strong>: Titel der Arbeitsgemeinschaft. <strong>Datensatz-ID</strong>: dauerhafte Kennung, bitte unverändert lassen. Schalterspalten verwenden 1 für Ja und 0 für Nein. Die separate Termin-Datei enthält Zeitraum, AG, Wochentag, Beginn, Ende, Raum, maximale Teilnehmende, Aktiv, Sortierung und Datensatz-ID.</p>
				<div class="flz-ui-csv-panel__actions">
					<?php
					// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Renderer escaped Formulare, Nonces und Felder vollständig.
					echo wp_kses($ui->form_start(array(
						'method' => 'get',
						'action' => esc_url(admin_url('admin-post.php')),
						'nonce'  => 'flzags_export_courses_csv',
						'hidden' => array(
							'action'      => 'flzags_export_courses_csv',
							'school_year' => $school_year,
						),
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->button_export(array('label' => 'AG-Stammdaten herunterladen', 'type' => 'submit', 'hide_label' => false)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html());

					echo wp_kses($ui->form_start(array(
						'method' => 'get', 'action' => esc_url(admin_url('admin-post.php')), 'nonce' => 'flzags_export_slots_csv',
						'hidden' => array('action' => 'flzags_export_slots_csv', 'school_year' => $school_year),
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->button_export(array('label' => 'AG-Termine herunterladen', 'type' => 'submit', 'hide_label' => false)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html());

					echo wp_kses($ui->form_start(array(
						'method'  => 'post',
						'action'  => esc_url(admin_url('admin-post.php')),
						'enctype' => 'multipart/form-data',
						'nonce'   => 'flzags_import_courses_csv',
						'hidden'  => array(
							'action'      => 'flzags_import_courses_csv',
							'school_year' => $school_year,
						),
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->input('file', array(
						'name'   => 'course-csv',
						'id'     => 'flz-ags-course-csv-import',
						'label'  => 'CSV-Datei (AG-Stammdaten, AG-Termine oder bisherige kombinierte Sicherung)',
						'accept' => '.csv',
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->field(array(
						'type'    => 'radio',
						'name' => 'school_year_mode',
						'label'   => 'Schuljahr beim Import',
						'value'   => 'preserve',
						'options' => array(
							'preserve' => 'Schuljahre aus CSV behalten',
							'replace'  => 'Alle AGs in folgendes Schuljahr importieren',
						),
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->field(array(
						'type'        => 'select',
						'name'        => 'target_school_year',
						'label'       => 'Zielschuljahr',
						'value'       => $target_school_year,
						'options'     => $school_year_options,
						'description' => 'Wird nur verwendet, wenn alle AGs in ein gemeinsames Schuljahr importiert werden sollen.',
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->button_upload(array(
						'label'   => 'AG-CSV hochladen',
						'confirm' => 'CSV jetzt prüfen?',
						'attrs'   => array('name' => 'submit_csv'),
					)), flzlib_ui_components_kses_allowed_html());
					echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html());
					if ( $course_csv_stage_ready ) {
						echo wp_kses($ui->form_start(array(
							'method' => 'post',
							'action' => esc_url(admin_url('admin-post.php')),
							'nonce' => 'flzags_import_courses_csv',
							'hidden' => array(
								'action'                     => 'flzags_import_courses_csv',
								'confirm_course_csv_import' => '1',
							),
						)), flzlib_ui_components_kses_allowed_html());
						echo wp_kses($ui->button_save(array(
							'label' => 'Geprüfte AG-CSV jetzt importieren',
							'confirm' => 'Die geprüfte AG-CSV jetzt importieren? Die Zwischenspeicherung wird danach gelöscht.',
							'hide_label' => false,
						)), flzlib_ui_components_kses_allowed_html());
						echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html());
					}
					// phpcs:enable WordPress.Security.EscapeOutput.OutputNotEscaped
					?>
				</div>
			</section>
		</details>
	</div>

	<?php echo wp_kses($ui->form_start(array('method' => 'get', 'class' => 'flz-ags-admin-filter', 'hidden' => array('page' => 'flz-ags'))), flzlib_ui_components_kses_allowed_html()) ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'school_year', 'label' => 'Schuljahr', 'value' => $school_year, 'options' => $school_year_options, 'class' => 'flz-ui-field--inline')), flzlib_ui_components_kses_allowed_html()) ?>
		<?php echo wp_kses($ui->button_filter(array('label' => 'AG-Liste filtern')), flzlib_ui_components_kses_allowed_html()) ?>
	<?php echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html()) ?>
</div>

<p class="screen-reader-text" aria-live="polite" data-flz-ags-admin-results-status></p>

<?php $csv_warnings = is_array($csv_report) ? (array) ($csv_report['warnings'] ?? array()) : array(); ?>
<?php if (!empty($csv_warnings)) : ?>
	<section class="notice notice-warning inline flz-ags-csv-report" aria-labelledby="flz-ags-csv-report-title">
		<h3 id="flz-ags-csv-report-title">Hinweise zum letzten CSV-Import</h3>
		<p>Die übrigen Datensätze wurden verarbeitet. Folgende Angaben wurden automatisch korrigiert oder einzeln ausgelassen:</p>
		<ul>
			<?php foreach ($csv_warnings as $csv_warning) : ?>
				<li><?php echo esc_html((string) $csv_warning) ?></li>
			<?php endforeach; ?>
		</ul>
	</section>
<?php endif; ?>

<table class="widefat striped">
	<thead>
		<tr>
			<th scope="col">Bild</th>
			<th scope="col" aria-sort="none">
				<button type="button" class="flz-ags-admin-sort-button" data-flz-ags-admin-sort-button="title">AG</button>
				<details class="flz-ags-admin-column-filter">
					<summary>Filtern</summary>
					<?php echo wp_kses($ui->input('search', array('name' => 'course_search', 'label' => 'AG-Suche', 'placeholder' => 'Titel, Bereich …', 'attrs' => array('data-flz-ags-admin-search' => true))), flzlib_ui_components_kses_allowed_html()) ?>
				</details>
			</th>
			<th scope="col" aria-sort="none">
				<button type="button" class="flz-ags-admin-sort-button" data-flz-ags-admin-sort-button="category">Bereich</button>
				<details class="flz-ags-admin-column-filter">
					<summary>Filtern</summary>
					<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'category_filter', 'label' => 'Bereich', 'placeholder' => 'alle Bereiche', 'options' => $category_options, 'attrs' => array('data-flz-ags-admin-category' => true))), flzlib_ui_components_kses_allowed_html()) ?>
				</details>
			</th>
			<th scope="col" aria-sort="none">
				<button type="button" class="flz-ags-admin-sort-button" data-flz-ags-admin-sort-button="grade">Klassenstufe</button>
				<details class="flz-ags-admin-column-filter">
					<summary>Filtern</summary>
					<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'grade_filter', 'label' => 'Klassenstufe', 'placeholder' => 'alle Klassenstufen', 'options' => flzags_grade_options(), 'attrs' => array('data-flz-ags-admin-grade' => true))), flzlib_ui_components_kses_allowed_html()) ?>
				</details>
			</th>
			<th scope="col" aria-sort="none">
				<button type="button" class="flz-ags-admin-sort-button" data-flz-ags-admin-sort-button="leader">Dozent</button>
				<details class="flz-ags-admin-column-filter">
					<summary>Filtern</summary>
					<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'leader_filter', 'label' => 'Dozent', 'placeholder' => 'alle Dozenten', 'options' => $leader_options, 'attrs' => array('data-flz-ags-admin-leader' => true))), flzlib_ui_components_kses_allowed_html()) ?>
				</details>
			</th>
			<th scope="col" aria-sort="none">
				<button type="button" class="flz-ags-admin-sort-button" data-flz-ags-admin-sort-button="weekday">Wochentag / Slots</button>
				<details class="flz-ags-admin-column-filter">
					<summary>Filtern</summary>
					<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'weekday_filter', 'label' => 'Wochentag', 'placeholder' => 'alle Tage', 'options' => flzags_weekdays(), 'attrs' => array('data-flz-ags-admin-weekday' => true))), flzlib_ui_components_kses_allowed_html()) ?>
				</details>
			</th>
			<th scope="col">Status</th>
			<th scope="col"><span class="screen-reader-text">Aktionen</span></th>
		</tr>
	</thead>
	<tbody data-flz-ags-admin-items>
	<?php if (empty($courses)) : ?>
		<tr><td colspan="8">Keine AGs für dieses Schuljahr angelegt.</td></tr>
	<?php endif; ?>
	<?php foreach ($courses as $course) : ?>
		<?php
		$slots = FLZAGS_Slot::find_for_course((int) $course->id, false);
		$slot_labels = array();
		foreach ($slots as $slot) {
			$slot_labels[] = flzags_weekday_label($slot->weekday) . ', ' . flzags_format_time($slot->start_time) . '–' . flzags_format_time($slot->end_time) . ($slot->room ? ', ' . $slot->room : '');
		}
		$target = $course->only_grade_7 ? 'nur Klasse 7' : flzags_allowed_grades_label((string) $course->allowed_grades);
		$weekdays = array_values(array_unique(array_map(static fn($slot): int => (int) $slot->weekday, $slots)));
		$allowed_grades = flzags_sanitize_allowed_grades((string) $course->allowed_grades);
		$grade_keys = $allowed_grades !== '' ? array_map('intval', explode(',', $allowed_grades)) : array();
		$sort_grade = !empty($course->only_grade_7) ? 7 : (!empty($grade_keys) ? min($grade_keys) : 0);
		$sort_weekday = !empty($weekdays) ? min($weekdays) : 99;
		$search_text = implode(' ', array((string) $course->title, (string) $course->category, (string) $course->leader_name, (string) $course->short_description, $target, implode(' ', $slot_labels)));
		$status = array(
			$course->is_active ? 'aktiv' : 'inaktiv',
			$course->is_visible ? 'sichtbar' : 'versteckt',
			$course->registration_open ? 'Anmeldung offen' : 'Anmeldung geschlossen',
		);
		$full_edit_button = $ui->button_view(array(
			'href'  => flzags_admin_url(array('page' => 'flz-ags', 'action' => 'edit', 'course_id' => (int) $course->id)),
			'label' => 'Vollständig bearbeiten',
		));
		$quick_edit_row = $ui->editable_row(array(
			'id'   => 'flz-ags-course-' . (int) $course->id,
			'attrs' => array(
				'data-flz-ags-admin-item' => true,
				'data-allowed-grades' => (string) $course->allowed_grades,
				'data-only-grade-7' => (int) $course->only_grade_7,
				'data-weekdays' => implode(',', $weekdays),
				'data-leader' => (string) $course->leader_name,
				'data-category' => (string) $course->category,
				'data-search' => $search_text,
				'data-sort-default' => (int) $course->sort_order,
				'data-sort-title' => (string) $course->title,
				'data-sort-category' => (string) $course->category,
				'data-sort-grade' => $sort_grade,
				'data-sort-leader' => (string) $course->leader_name,
				'data-sort-weekday' => $sort_weekday,
			),
			'form' => array(
				'method' => 'post',
				'action' => esc_url(admin_url('admin-post.php')),
				'nonce'  => 'flzags_quick_edit_course_' . (int) $course->id,
				'hidden' => array(
					'action'             => 'flzags_quick_edit_course',
					'course_id'          => (int) $course->id,
					'school_year_return' => $school_year,
				),
			),
			'cells' => array(
				array(
					'view_html' => '<img class="flz-ags-admin-thumb" src="' . esc_url(flzags_course_image_url($course->image_url ?? '')) . '" alt="">',
				),
				array(
					'view_html' => '<strong>' . esc_html((string) $course->title) . '</strong><br><small>' . esc_html((string) $course->school_year) . '</small>',
					'field' => array(
						'type'     => 'text',
						'name'     => 'title',
						'label'    => 'AG-Titel',
						'value'    => (string) $course->title,
						'required' => true,
					),
				),
				array(
					'view'  => (string) $course->category,
					'field' => array(
						'type'  => 'text',
						'name'  => 'category',
						'label' => 'Bereich',
						'value' => (string) $course->category,
					),
				),
				array(
					'view'  => $target,
					'field' => array(
						'type'        => 'text',
						'name'        => 'allowed_grades',
						'label'       => 'Erlaubte Jahrgänge',
						'value'       => (string) $course->allowed_grades,
						'placeholder' => '7,8,9',
					),
				),
				array(
					'view'  => (string) $course->leader_name,
					'field' => array(
						'type'  => 'text',
						'name'  => 'leader_name',
						'label' => 'Leitung',
						'value' => (string) $course->leader_name,
					),
				),
				array('view' => implode(' | ', $slot_labels)),
				array('view' => implode(', ', $status)),
			),
			'details' => array(
				'label'  => 'Weitere Felder der Schnellbearbeitung',
				'fields' => array(
					array(
						'type'  => 'textarea',
						'name'  => 'short_description',
						'label' => 'Kurzbeschreibung',
						'value' => (string) $course->short_description,
						'rows'  => 3,
					),
					array(
						'type'    => 'checkbox',
						'name'    => 'only_grade_7',
						'label'   => 'nur Klasse 7',
						'checked' => !empty($course->only_grade_7),
					),
					array(
						'type'    => 'checkbox',
						'name'    => 'is_active',
						'label'   => 'aktiv',
						'checked' => !empty($course->is_active),
					),
					array(
						'type'    => 'checkbox',
						'name'    => 'is_visible',
						'label'   => 'im Frontend sichtbar',
						'checked' => !empty($course->is_visible),
					),
					array(
						'type'    => 'checkbox',
						'name'    => 'registration_open',
						'label'   => 'Anmeldung geöffnet',
						'checked' => !empty($course->registration_open),
					),
					array(
						'type'  => 'number',
						'name'  => 'sort_order',
						'label' => 'Sortierung',
						'value' => (int) $course->sort_order,
					),
				),
			),
			'edit' => array('label' => 'Schnell bearbeiten'),
			'save' => array('label' => 'Schnellbearbeitung speichern'),
			'extra_actions' => $full_edit_button,
		));
		?>
		<?php echo wp_kses($quick_edit_row, flzlib_ui_components_kses_allowed_html()) ?>
	<?php endforeach; ?>
	<tr data-flz-ags-admin-no-results hidden><td colspan="8">Keine AG entspricht den gewählten Filtern.</td></tr>
	</tbody>
</table>
</div>
