<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per include() im Methoden-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

/**
 * Admin-Seiten-Shell (Kopf): oeffnender Wrap, Seitentitel und Hinweise.
 *
 * @var string $flzags_page_title Seitentitel (Plain Text, wird escaped).
 * @var array<int,string> $flzags_notices Vorgerenderte, per wp_kses_post gefilterte Hinweis-HTML.
 */
?>
<div class="wrap flz-ags-admin">
	<h1><?php echo esc_html($flzags_page_title); ?></h1>
	<?php foreach ($flzags_notices as $flzags_notice_html) : ?>
		<?php echo $flzags_notice_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- bereits per wp_kses_post gefiltert. ?>
	<?php endforeach; ?>
