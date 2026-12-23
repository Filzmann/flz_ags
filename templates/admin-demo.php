<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$ui = flzlib_ui();
?>
<p>Legt klar synthetische Demo-Datensätze für das gewählte Schuljahr an. Aus den vorhandenen AG-Unterseiten werden nur Seitenbezug, Jahrgänge und Terminstruktur verwendet; Namen, Bilder und redaktionelle Freitexte werden nicht übernommen.</p>

<?php echo wp_kses($ui->form_start(array('method' => 'get', 'class' => 'flz-ags-admin-filter', 'hidden' => array('page' => 'flz-ags-demo'))), flzlib_ui_components_kses_allowed_html()); ?>
	<?php echo wp_kses($ui->input('text', array('name' => 'school_year', 'label' => 'Schuljahr', 'value' => $school_year)), flzlib_ui_components_kses_allowed_html()); ?>
	<?php echo wp_kses($ui->button_view(array('label' => 'Demo-Setup anzeigen', 'type' => 'submit')), flzlib_ui_components_kses_allowed_html()); ?>
<?php echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html()); ?>

<?php if (empty($demo)) : ?>
	<?php echo wp_kses_post(flzags_notice('Es wurden keine veröffentlichten AG-Unterseiten unter der eingestellten AG-Hauptseite gefunden.', 'error')); ?>
	<?php return; ?>
<?php endif; ?>

<?php echo wp_kses($ui->form_start(array('method' => 'post', 'action' => admin_url('admin-post.php'), 'nonce' => 'flzags_install_demo', 'hidden' => array('action' => 'flzags_install_demo', 'school_year' => $school_year))), flzlib_ui_components_kses_allowed_html()); ?>
	<p><?php echo wp_kses($ui->button_new(array('label' => 'Synthetische Demo-AGs für ' . $school_year . ' anlegen', 'type' => 'submit')), flzlib_ui_components_kses_allowed_html()); ?></p>
<?php echo wp_kses($ui->form_end(), flzlib_ui_components_kses_allowed_html()); ?>

<h2>Enthaltene Demo-AGs</h2>
<div class="flz-ags-grid flz-ags-demo-grid">
	<?php foreach ($demo as $course) : ?>
		<?php
		$demo_card_args = array(
			'class'     => 'flz-ags-card',
			'image_url' => $course['image_url'],
			'image_alt' => $course['title'],
			'title'     => $course['title'],
			'text'      => $course['short_description'],
			'meta'      => array(
				'Detailseite' => flzags_page_label((int) $course['detail_page_id']),
				'Jahrgänge'   => flzags_allowed_grades_label((string) $course['allowed_grades']),
				'Termine'     => count($course['slots']),
			),
		);
		?>
		<?php echo wp_kses($ui->card($demo_card_args), flzlib_ui_components_kses_allowed_html()); ?>
	<?php endforeach; ?>
</div>
