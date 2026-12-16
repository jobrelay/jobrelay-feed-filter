<?php
/**
 * Plugin Name: JobRelay Feed Filter
 * Plugin URI:  https://jobrelay.io
 * Description: Skips or keeps jobs arriving from a JobRelay feed (Bullhorn, Workable, JobAdder or XML feed) based on the value of one of their fields, so one feed can serve several websites. Requires JobRelay Connector.
 * Version:     1.0.0
 * Author:      Highrise Digital
 * Author URI:  https://highrise.digital/
 * Text Domain: jobrelay-feed-filter
 * Requires PHP: 7.4
 *
 * @package JobRelay_Feed_Filter
 */

// exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'JOBRELAY_FEED_FILTER_OPTION', 'jobrelay_feed_filter_settings' );

/**
 * Gets the filter settings, with defaults.
 *
 * @return array The settings: enabled, field, mode and values.
 */
function jobrelay_feed_filter_get_settings() {

	$settings = get_option( JOBRELAY_FEED_FILTER_OPTION, [] );

	if ( ! is_array( $settings ) ) {
		$settings = [];
	}

	return apply_filters(
		'jobrelay_feed_filter_settings',
		wp_parse_args(
			$settings,
			[
				'enabled' => 0,
				'field'   => '',
				'mode'    => 'skip',
				'values'  => '',
			]
		)
	);

}

/**
 * Normalises a value so small differences don't stop a match.
 *
 * Ignores case, spaces at either end and the difference between straight and
 * curly quotes, e.g. Don't and Don’t.
 *
 * @param  mixed $value The value.
 * @return string       The normalised value.
 */
function jobrelay_feed_filter_normalise( $value ) {

	if ( is_array( $value ) || is_object( $value ) ) {
		return '';
	}

	$value = str_replace( [ "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}" ], [ "'", "'", '"', '"' ], (string) $value );

	return function_exists( 'mb_strtolower' ) ? mb_strtolower( trim( $value ) ) : strtolower( trim( $value ) );

}

/**
 * Gets the values to match, one per line in the settings.
 *
 * @param  array $settings The settings.
 * @return array           The normalised values.
 */
function jobrelay_feed_filter_get_values( $settings ) {

	$lines = preg_split( '/\r\n|\r|\n/', (string) $settings['values'] );
	$lines = array_map( 'jobrelay_feed_filter_normalise', $lines );

	return array_values( array_unique( array_filter( $lines, 'strlen' ) ) );

}

/**
 * Gets a field's value from a job, allowing dot notation for nested fields,
 * e.g. address.state.
 *
 * @param  array  $job   The job data.
 * @param  string $field The field key.
 * @return mixed         The value, or null if the job has no such field.
 */
function jobrelay_feed_filter_get_job_value( $job, $field ) {

	$value = $job;

	foreach ( explode( '.', $field ) as $key ) {

		if ( ! is_array( $value ) || ! array_key_exists( $key, $value ) ) {
			return null;
		}

		$value = $value[ $key ];

	}

	return $value;

}

/**
 * Whether a job should be kept on this site.
 *
 * @param  array $job      The job data.
 * @param  array $settings The settings.
 * @param  array $values   The normalised values to match.
 * @return bool            True to keep the job.
 */
function jobrelay_feed_filter_keep_job( $job, $settings, $values ) {

	if ( ! is_array( $job ) ) {
		return true;
	}

	$matches = in_array( jobrelay_feed_filter_normalise( jobrelay_feed_filter_get_job_value( $job, $settings['field'] ) ), $values, true );

	// in keep mode, only jobs with a listed value are kept. In skip mode, those jobs are skipped.
	$keep = 'keep' === $settings['mode'] ? $matches : ! $matches;

	return (bool) apply_filters( 'jobrelay_feed_filter_keep_job', $keep, $job, $settings );

}

/**
 * Removes the jobs that are not for this site from the incoming JobRelay data.
 *
 * Runs on the connector's jobrelay_wpcon_job_data filter, before any job is
 * saved. Jobs removed here are never saved, so the connector also removes
 * them from the site if they were added before.
 *
 * @param  array $job_data The incoming data.
 * @return array           The data with only this site's jobs.
 */
function jobrelay_feed_filter_filter_jobs( $job_data ) {

	$settings = jobrelay_feed_filter_get_settings();

	// do nothing unless the filter is switched on and set up.
	if ( empty( $settings['enabled'] ) || '' === trim( $settings['field'] ) ) {
		return $job_data;
	}

	$values = jobrelay_feed_filter_get_values( $settings );

	// in skip mode with no values there is nothing to skip.
	// in keep mode with no values every job would be removed, so do nothing.
	if ( empty( $values ) ) {
		return $job_data;
	}

	// endpoints that receive many jobs send them under a jobs key.
	if ( is_array( $job_data ) && isset( $job_data['jobs'] ) && is_array( $job_data['jobs'] ) && ! empty( $job_data['jobs'] ) ) {

		/**
		 * If no job has the field at all, the field key is probably wrong or
		 * the field is not being sent. Filtering then could remove every job
		 * from the site, so the jobs are left alone.
		 */
		$has_field = false;

		foreach ( $job_data['jobs'] as $job ) {
			if ( is_array( $job ) && null !== jobrelay_feed_filter_get_job_value( $job, $settings['field'] ) ) {
				$has_field = true;
				break;
			}
		}

		if ( ! $has_field ) {
			return $job_data;
		}

		$kept = [];

		foreach ( $job_data['jobs'] as $job ) {
			if ( jobrelay_feed_filter_keep_job( $job, $settings, $values ) ) {
				$kept[] = $job;
			}
		}

		$job_data['jobs'] = $kept;

	}

	return $job_data;

}

add_filter( 'jobrelay_wpcon_job_data', 'jobrelay_feed_filter_filter_jobs', 20, 1 );

/**
 * Adds the settings page under Settings.
 */
function jobrelay_feed_filter_add_settings_page() {

	add_options_page(
		__( 'JobRelay Feed Filter', 'jobrelay-feed-filter' ),
		__( 'JobRelay Feed Filter', 'jobrelay-feed-filter' ),
		'manage_options',
		'jobrelay-feed-filter',
		'jobrelay_feed_filter_settings_page'
	);

}

add_action( 'admin_menu', 'jobrelay_feed_filter_add_settings_page' );

/**
 * Registers the setting.
 */
function jobrelay_feed_filter_register_setting() {

	register_setting(
		'jobrelay_feed_filter',
		JOBRELAY_FEED_FILTER_OPTION,
		[
			'type'              => 'array',
			'sanitize_callback' => 'jobrelay_feed_filter_sanitize_settings',
			'default'           => [],
		]
	);

}

add_action( 'admin_init', 'jobrelay_feed_filter_register_setting' );

/**
 * Sanitises the settings when saved.
 *
 * @param  mixed $input The submitted settings.
 * @return array        The clean settings.
 */
function jobrelay_feed_filter_sanitize_settings( $input ) {

	$input = is_array( $input ) ? $input : [];

	return [
		'enabled' => ! empty( $input['enabled'] ) ? 1 : 0,
		'field'   => isset( $input['field'] ) ? preg_replace( '/[^A-Za-z0-9_.\-]/', '', (string) $input['field'] ) : '',
		'mode'    => isset( $input['mode'] ) && 'keep' === $input['mode'] ? 'keep' : 'skip',
		'values'  => isset( $input['values'] ) ? sanitize_textarea_field( (string) $input['values'] ) : '',
	];

}

/**
 * Outputs the settings page.
 */
function jobrelay_feed_filter_settings_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$settings = jobrelay_feed_filter_get_settings();
	$name     = JOBRELAY_FEED_FILTER_OPTION;

	?>
	<div class="wrap">

		<h1><?php esc_html_e( 'JobRelay Feed Filter', 'jobrelay-feed-filter' ); ?></h1>

		<p><?php esc_html_e( 'Use this when one job feed serves several websites. It works with feeds that send many jobs at once: Bullhorn, Workable, JobAdder and XML feeds. It does not filter single job postings, e.g. from Broadbean. Jobs are checked as they arrive from JobRelay, before they are saved. Jobs that are filtered out are never added, and if they were added before, they are removed at the next sync.', 'jobrelay-feed-filter' ); ?></p>

		<?php if ( ! defined( 'JOBRELAY_WP_CONNECTOR_PLUGIN_VERSION' ) ) : ?>
			<div class="notice notice-warning inline"><p><?php esc_html_e( 'JobRelay Connector is not active, so this filter has no effect.', 'jobrelay-feed-filter' ); ?></p></div>
		<?php endif; ?>

		<form method="post" action="options.php">

			<?php settings_fields( 'jobrelay_feed_filter' ); ?>

			<table class="form-table" role="presentation">

				<tr>
					<th scope="row"><?php esc_html_e( 'Filter jobs', 'jobrelay-feed-filter' ); ?></th>
					<td>
						<label>
							<input type="checkbox" name="<?php echo esc_attr( $name ); ?>[enabled]" value="1" <?php checked( 1, (int) $settings['enabled'] ); ?> />
							<?php esc_html_e( 'Filter incoming jobs using the settings below', 'jobrelay-feed-filter' ); ?>
						</label>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="jobrelay-feed-filter-field"><?php esc_html_e( 'Field key', 'jobrelay-feed-filter' ); ?></label></th>
					<td>
						<input type="text" class="regular-text code" id="jobrelay-feed-filter-field" name="<?php echo esc_attr( $name ); ?>[field]" value="<?php echo esc_attr( $settings['field'] ); ?>" placeholder="customText10" />
						<p class="description"><?php esc_html_e( 'The key of the field in the job data JobRelay sends, e.g. customText10 for a Bullhorn custom field. Use a dot for nested fields, e.g. address.state. For Bullhorn, make sure the field is included in the integration\'s fields on JobRelay.', 'jobrelay-feed-filter' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><?php esc_html_e( 'Mode', 'jobrelay-feed-filter' ); ?></th>
					<td>
						<fieldset>
							<label>
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="skip" <?php checked( 'skip', $settings['mode'] ); ?> />
								<?php esc_html_e( 'Skip jobs whose value is in the list', 'jobrelay-feed-filter' ); ?>
							</label><br />
							<label>
								<input type="radio" name="<?php echo esc_attr( $name ); ?>[mode]" value="keep" <?php checked( 'keep', $settings['mode'] ); ?> />
								<?php esc_html_e( 'Only keep jobs whose value is in the list', 'jobrelay-feed-filter' ); ?>
							</label>
						</fieldset>
						<p class="description"><?php esc_html_e( 'Only keep is safer when a new value may be added later, as jobs with an unknown value are left off this site. Jobs without the field are treated as having an empty value. If no job arriving has the field at all, nothing is filtered, so a wrong field key cannot remove every job.', 'jobrelay-feed-filter' ); ?></p>
					</td>
				</tr>

				<tr>
					<th scope="row"><label for="jobrelay-feed-filter-values"><?php esc_html_e( 'Values', 'jobrelay-feed-filter' ); ?></label></th>
					<td>
						<textarea class="large-text code" rows="6" id="jobrelay-feed-filter-values" name="<?php echo esc_attr( $name ); ?>[values]"><?php echo esc_textarea( $settings['values'] ); ?></textarea>
						<p class="description"><?php esc_html_e( 'One value per line. Matching ignores case, spaces at either end, and straight or curly quotes. If the list is empty, no jobs are filtered.', 'jobrelay-feed-filter' ); ?></p>
					</td>
				</tr>

			</table>

			<?php submit_button(); ?>

		</form>

	</div>
	<?php

}

/**
 * Adds a Settings link on the plugins screen.
 *
 * @param  array $links The plugin action links.
 * @return array        The links.
 */
function jobrelay_feed_filter_action_links( $links ) {

	array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=jobrelay-feed-filter' ) ) . '">' . esc_html__( 'Settings', 'jobrelay-feed-filter' ) . '</a>' );

	return $links;

}

add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'jobrelay_feed_filter_action_links' );
