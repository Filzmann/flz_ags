<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$ui = flzlib_ui();
$class_options = $include_classes ? flzags_class_options() : flzags_grade_options();
$leader_options = array();
$category_options = array();
foreach ((array) ($courses ?? array()) as $course) {
	$leader = trim((string) ($course->leader_name ?? ''));
	$category = trim((string) ($course->category ?? ''));
	if ($leader !== '') {
		$leader_options[$leader] = $leader;
	}
	if ($category !== '') {
		$category_options[$category] = $category;
	}
}
natcasesort($leader_options);
natcasesort($category_options);
?>
<?php if (!$include_classes) : ?>
<details class="flz-ags-filter-details">
	<summary>AG-Liste filtern und sortieren</summary>
<?php endif; ?>
<div class="flz-ags-filters">
	<?php if ($include_classes) : ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'class_name', 'label' => 'Klasse', 'required' => true, 'placeholder' => '– Bitte auswählen –', 'options' => $class_options, 'attrs' => array('data-flz-ags-class-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
	<?php else : ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'class_filter', 'label' => 'Jahrgang', 'placeholder' => 'alle anzeigen', 'options' => $class_options, 'attrs' => array('data-flz-ags-class-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
	<?php endif; ?>

	<?php if (!$include_classes) : ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'category_filter', 'label' => 'Bereich', 'placeholder' => 'alle Bereiche', 'options' => $category_options, 'attrs' => array('data-flz-ags-category-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'weekday_filter', 'label' => 'Wochentag', 'placeholder' => 'alle Tage', 'options' => flzags_weekdays(), 'attrs' => array('data-flz-ags-weekday-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'leader_filter', 'label' => 'Dozent', 'placeholder' => 'alle Dozenten', 'options' => $leader_options, 'attrs' => array('data-flz-ags-leader-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->input('search', array('name' => 'search_filter', 'label' => 'Suche', 'placeholder' => 'AG, Dozent, Bereich …', 'attrs' => array('data-flz-ags-search-input' => true))), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'sort_filter', 'label' => 'Sortierung', 'options' => array('default' => 'Vorgabe', 'title' => 'AG-Name', 'category' => 'Bereich', 'grade' => 'Klassenstufe', 'leader' => 'Dozent', 'weekday' => 'Wochentag'), 'attrs' => array('data-flz-ags-sort-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
	<?php endif; ?>
</div>
<?php if (!$include_classes) : ?>
</details>
<?php endif; ?>
