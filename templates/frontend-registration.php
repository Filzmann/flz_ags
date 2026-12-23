<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$ui = flzlib_ui();
?>
<div class="flz-ags flz-ags-registration">
	<h2><?php echo esc_html($heading); ?></h2>

	<?php foreach ((array) $messages as $message) : ?>
		<?php echo wp_kses($ui->notice((string) $message, !empty($success) ? 'success' : 'error'), flzlib_ui_components_kses_allowed_html()); ?>
	<?php endforeach; ?>

	<?php echo wp_kses((string) $form_html, flzlib_ui_components_kses_allowed_html()); ?>
</div>
