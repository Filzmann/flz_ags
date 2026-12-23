<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$ui = flzlib_ui();
$registration_form_notice = flzags_registration_form_notice();
?>
<?php echo wp_kses($ui->form_start(array('method' => 'post', 'class' => 'flz-ags-registration-form', 'nonce' => 'flzags_frontend_registration', 'nonce_name' => 'flzags_nonce', 'hidden' => array('flzags_registration_submit' => '1', 'flzags_course_id' => (int) $course->id), 'attrs' => array('data-flz-ags-registration-form' => true))), flzlib_ui_components_kses_allowed_html()); ?>
	<div class="flz-ags-registration-notice"><?php echo wp_kses_post( wpautop( $registration_form_notice ) ); ?></div>
	<div class="flz-ags-form-grid">
		<?php echo wp_kses($ui->field(array('type' => 'select', 'name' => 'class_name', 'label' => 'Klasse', 'value' => $posted['class_name'], 'required' => true, 'placeholder' => '– Bitte auswählen –', 'options' => flzags_class_options(), 'attrs' => array('data-flz-ags-class-select' => true))), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->input('text', array('name' => 'student_first_name', 'label' => 'Vorname Schüler*in', 'value' => $posted['student_first_name'], 'required' => true)), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->input('text', array('name' => 'student_last_name', 'label' => 'Nachname Schüler*in', 'value' => $posted['student_last_name'], 'required' => true)), flzlib_ui_components_kses_allowed_html()); ?>
		<?php echo wp_kses($ui->input('email', array('name' => 'student_email', 'label' => 'E-Mail Schüler*in', 'value' => $posted['student_email'], 'required' => true, 'autocomplete' => 'email')), flzlib_ui_components_kses_allowed_html()); ?>
	</div>

	<fieldset class="flz-ags-slot-fieldset">
		<legend>AG-Slot auswählen</legend>
		<?php if (empty($slot_choices)) : ?>
			<p>Für diese AG sind derzeit keine Anmeldungen möglich.</p>
		<?php else : ?>
			<?php foreach ($slot_choices as $slot_choice_args) : ?>
				<?php echo wp_kses($ui->choice_card($slot_choice_args), flzlib_ui_components_kses_allowed_html()); ?>
			<?php endforeach; ?>
		<?php endif; ?>
	</fieldset>

	<?php echo wp_kses($ui->field(array('type' => 'checkbox', 'name' => 'consent_privacy', 'label' => 'Ich habe die Datenschutzhinweise zur AG-Anmeldung zur Kenntnis genommen und stimme der Verarbeitung der Angaben für die AG-Anmeldung zu.', 'required' => true, 'class' => 'flz-ags-consent')), flzlib_ui_components_kses_allowed_html()); ?>
	<p><?php echo wp_kses($ui->button(array('label' => 'AG verbindlich anmelden', 'variant' => 'primary', 'type' => 'submit', 'icon' => 'check', 'icon_alt' => 'AG verbindlich anmelden')), flzlib_ui_components_kses_allowed_html()); ?></p>
<?php echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html()); ?>
