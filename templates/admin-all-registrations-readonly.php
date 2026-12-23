<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;
?>
<p class="description">Sie sehen alle AG-Anmeldungen des gewählten Zeitraums. Änderungen, Exporte und Importe sind nicht möglich.</p>
<?php
$ui = flzlib_ui();
echo wp_kses($ui->form_start(array('method' => 'get', 'class' => 'flz-ags-admin-filter', 'hidden' => array('page' => 'flz-ags-registrations'))), flzlib_ui_components_kses_allowed_html());
echo wp_kses($ui->input('text', array('name' => 'school_year', 'label' => 'Zeitraum', 'value' => $school_year)), flzlib_ui_components_kses_allowed_html());
echo wp_kses($ui->button_filter(array('label' => 'Anmeldungen anzeigen')), flzlib_ui_components_kses_allowed_html());
echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html());
?>
<?php
$empty_message = 'Keine Anmeldungen gefunden.';
require __DIR__ . '/admin-readonly-registration-table.php';
