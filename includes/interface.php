<?php
namespace Alok\BacklinkVerifier;

add_action('admin_init', static function () {
	register_setting('alok_bpv', OPTION, array(
		'type' => 'boolean',
		'default' => false,
		'sanitize_callback' => static fn($value) => (bool) $value,
	));
});

add_action('admin_menu', static function () {
	add_options_page('Backlink Placement Verifier', 'Backlink Placement Verifier', 'manage_options', 'alok-backlink-verifier', static function () {
		?>
		<div class="wrap">
			<h1>Backlink Placement Verifier</h1>
			<p>Administrators can preview the verifier before opening it to visitors.</p>
			<form method="post" action="options.php">
				<?php settings_fields('alok_bpv'); ?>
				<input type="hidden" name="<?php echo esc_attr(OPTION); ?>" value="0">
				<label><input type="checkbox" name="<?php echo esc_attr(OPTION); ?>" value="1" <?php checked(get_option(OPTION, false)); ?>> Allow visitors to verify placements</label>
				<?php submit_button(); ?>
			</form>
		</div>
		<?php
	});
});

add_shortcode(SHORTCODE, static function () {
	if (!can_verify()) {
		return '<p>The Backlink Placement Verifier is currently unavailable.</p>';
	}
	$nonce = get_option(OPTION, false) ? '' : wp_create_nonce('wp_rest');
	wp_enqueue_style('alok-backlink-verifier', plugins_url('assets/verifier.css', PLUGIN_FILE), array(), VERSION);
	wp_enqueue_script('alok-backlink-verifier', plugins_url('assets/verifier.js', PLUGIN_FILE), array(), VERSION, true);
	ob_start();
	?>
	<section class="alok-bpv" data-bpv data-endpoint="<?php echo esc_url(rest_url(ROUTE . '/check')); ?>" data-nonce="<?php echo esc_attr($nonce); ?>">
		<p>Check whether a published article links to your page, which words it links, and how the publisher marked the link.</p>
		<form class="bpv-form">
			<label>Published article URL<input name="article" type="url" maxlength="2048" placeholder="https://publisher.example/article/" required></label>
			<label>Expected destination URL<input name="destination" type="url" maxlength="2048" placeholder="https://example.com/your-page/" required></label>
			<label>Expected anchor text <span class="bpv-optional">(optional)</span><input name="anchor" type="text" maxlength="160" placeholder="e.g. SEO course"></label>
			<button type="submit">Verify placement</button>
		</form>
		<p data-feedback class="bpv-feedback" role="status" aria-live="polite"></p>
		<section data-report hidden aria-label="Placement results"></section>
	</section>
	<?php
	return ob_get_clean();
});
