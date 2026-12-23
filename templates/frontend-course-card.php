<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals -- Template: Top-Level-Variablen landen per extract() im Funktions-Scope des Aufrufs, nie im globalen Scope.

defined('ABSPATH') || exit;

$filter_attrs = is_array($filter_attrs ?? null) ? $filter_attrs : array();
?>
<div
	class="flz-ags-course-entry"
	data-flz-ags-filter-item
	data-weekdays="<?php echo esc_attr((string) ($filter_attrs['data-weekdays'] ?? '')); ?>"
	data-only-grade-7="<?php echo esc_attr((string) ($filter_attrs['data-only-grade-7'] ?? '0')); ?>"
	data-allowed-grades="<?php echo esc_attr((string) ($filter_attrs['data-allowed-grades'] ?? '')); ?>"
	data-full="<?php echo esc_attr((string) ($filter_attrs['data-full'] ?? '0')); ?>"
	data-leader="<?php echo esc_attr((string) ($filter_attrs['data-leader'] ?? '')); ?>"
	data-category="<?php echo esc_attr((string) ($filter_attrs['data-category'] ?? '')); ?>"
	data-search="<?php echo esc_attr((string) ($filter_attrs['data-search'] ?? '')); ?>"
	data-sort-default="<?php echo esc_attr((string) ($filter_attrs['data-sort-default'] ?? '0')); ?>"
	data-sort-title="<?php echo esc_attr((string) ($filter_attrs['data-sort-title'] ?? '')); ?>"
	data-sort-category="<?php echo esc_attr((string) ($filter_attrs['data-sort-category'] ?? '')); ?>"
	data-sort-grade="<?php echo esc_attr((string) ($filter_attrs['data-sort-grade'] ?? '0')); ?>"
	data-sort-leader="<?php echo esc_attr((string) ($filter_attrs['data-sort-leader'] ?? '')); ?>"
	data-sort-weekday="<?php echo esc_attr((string) ($filter_attrs['data-sort-weekday'] ?? '99')); ?>"
>
	<?php echo wp_kses(flzlib_ui()->card($card_args), flzlib_ui_components_kses_allowed_html()); ?>
	<?php if ((string) $registration_panel_html !== '') : ?>
		<?php echo wp_kses((string) $registration_panel_html, flzlib_ui_components_kses_allowed_html()); ?>
	<?php endif; ?>
</div>
