<?php
/**
 * Admin screens: Overview, the lead list and lead page, and Rates.
 *
 * @package Pitchline
 */

namespace Pitchline;

defined( 'ABSPATH' ) || exit;

final class Admin {

	public static function boot() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 9 );
		add_action( 'admin_menu', array( __CLASS__, 'menu_after_leads' ), 11 );
		add_action( 'admin_init', array( __CLASS__, 'settings' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_filter( 'manage_' . Leads::TYPE . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Leads::TYPE . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'add_meta_boxes_' . Leads::TYPE, array( __CLASS__, 'boxes' ) );
		add_action( 'save_post_' . Leads::TYPE, array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'post_row_actions', array( __CLASS__, 'row_actions' ), 10, 2 );
	}

	public static function menu() {
		add_menu_page( 'Pitchline', 'Pitchline', 'edit_posts', 'pitchline', array( __CLASS__, 'overview' ), 'dashicons-admin-home', 26 );
		add_submenu_page( 'pitchline', 'Pitchline overview', 'Overview', 'edit_posts', 'pitchline', array( __CLASS__, 'overview' ) );
	}

	/** Runs after WordPress adds the Leads screen, so the menu reads Overview, Leads, Rates. */
	public static function menu_after_leads() {
		add_submenu_page( 'pitchline', 'Rates and alerts', 'Rates and alerts', 'manage_options', 'pitchline-rates', array( __CLASS__, 'rates_page' ) );
	}

	public static function assets( $hook ) {
		$screen = get_current_screen();
		if ( false !== strpos( (string) $hook, 'pitchline' ) || ( $screen && Leads::TYPE === $screen->post_type ) ) {
			wp_enqueue_style( 'pitchline-admin', PITCHLINE_URL . 'assets/admin.css', array(), PITCHLINE_VERSION );
		}
	}

	/* ---------- Overview ---------- */

	public static function overview() {
		$leads     = Leads::all();
		$month     = gmdate( 'Y-m' );
		$this_m    = array_filter( $leads, function ( $l ) use ( $month ) { return gmdate( 'Y-m', $l['date'] ) === $month; } );
		$open      = array_filter( $leads, function ( $l ) { return in_array( $l['status'], Leads::OPEN, true ); } );
		$won       = array_filter( $leads, function ( $l ) { return 'won' === $l['status']; } );
		$mid       = function ( $l ) { return is_array( $l['estimate'] ) ? (float) $l['estimate']['mid'] : 0; };
		$pipeline  = array_sum( array_map( $mid, $open ) );
		$won_value = array_sum( array_map( $mid, $won ) );
		$avg       = $leads ? array_sum( array_map( $mid, $leads ) ) / count( $leads ) : 0;
		$closed    = count( $won ) + count( array_filter( $leads, function ( $l ) { return 'lost' === $l['status']; } ) );
		$rates     = pitchline_rates();
		$by_status = array_fill_keys( array_keys( Leads::STATUSES ), 0 );
		$by_mat    = array_fill_keys( array_keys( $rates['materials'] ), 0 );
		foreach ( $leads as $l ) {
			$by_status[ $l['status'] ]++;
			if ( isset( $l['input']['material'], $by_mat[ $l['input']['material'] ] ) ) {
				$by_mat[ $l['input']['material'] ]++;
			}
		}
		$max_mat = max( 1, max( $by_mat ) );
		?>
		<div class="wrap pl-admin">
			<h1 class="pl-title">Roof estimate leads</h1>
			<p class="pl-lede">Every request from the estimator on your site, with the roof details and the price range the visitor saw.</p>

			<div class="pl-tiles">
				<div class="pl-tile"><span>New this month</span><b><?php echo esc_html( count( $this_m ) ); ?></b></div>
				<div class="pl-tile"><span>Open pipeline</span><b><?php echo esc_html( Leads::money( $pipeline ) ); ?></b><small><?php echo esc_html( count( $open ) ); ?> leads not closed yet</small></div>
				<div class="pl-tile"><span>Won</span><b><?php echo esc_html( Leads::money( $won_value ) ); ?></b><small><?php echo esc_html( $closed ? round( 100 * count( $won ) / $closed ) . '% of closed leads' : 'Nothing closed yet' ); ?></small></div>
				<div class="pl-tile"><span>Average estimate</span><b><?php echo esc_html( Leads::money( $avg ) ); ?></b><small>Middle of the range shown</small></div>
			</div>

			<div class="pl-grid">
				<section class="pl-panel">
					<h2>Latest requests</h2>
					<?php if ( ! $leads ) : ?>
						<p>No leads yet. Add <code>[pitchline_estimator]</code> to any page.</p>
					<?php else : ?>
						<table class="widefat striped pl-table">
							<thead><tr><th>Name</th><th>Roof</th><th>Estimate</th><th>Status</th><th>Received</th></tr></thead>
							<tbody>
							<?php foreach ( array_slice( $leads, 0, 8 ) as $l ) : ?>
								<tr>
									<td><a href="<?php echo esc_url( get_edit_post_link( $l['id'] ) ); ?>"><strong><?php echo esc_html( $l['name'] ); ?></strong></a><br><span class="pl-muted"><?php echo esc_html( Leads::TIMEFRAMES[ $l['timeframe'] ] ?? '' ); ?></span></td>
									<td><?php echo esc_html( self::roof_line( $l['input'] ) ); ?></td>
									<td class="pl-num"><?php echo esc_html( Leads::range( $l['estimate'] ) ); ?></td>
									<td><?php echo self::pill( $l['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside. ?></td>
									<td><?php echo esc_html( human_time_diff( $l['date'] ) . ' ago' ); ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
						<p><a class="button" href="<?php echo esc_url( admin_url( 'edit.php?post_type=' . Leads::TYPE ) ); ?>">See all <?php echo esc_html( count( $leads ) ); ?> leads</a></p>
					<?php endif; ?>
				</section>

				<section class="pl-panel">
					<h2>Where leads are</h2>
					<ul class="pl-stages">
						<?php foreach ( Leads::STATUSES as $key => $label ) : ?>
							<li class="pl-stage-<?php echo esc_attr( $key ); ?>"><span><?php echo esc_html( $label ); ?></span><b><?php echo esc_html( $by_status[ $key ] ); ?></b></li>
						<?php endforeach; ?>
					</ul>
					<h2>Materials asked for</h2>
					<ul class="pl-bars">
						<?php foreach ( $by_mat as $key => $n ) : ?>
							<li><span><?php echo esc_html( $rates['materials'][ $key ]['label'] ); ?></span><i style="width:<?php echo esc_attr( round( 100 * $n / $max_mat ) ); ?>%"></i><b><?php echo esc_html( $n ); ?></b></li>
						<?php endforeach; ?>
					</ul>
				</section>
			</div>
		</div>
		<?php
	}

	/* ---------- Lead list ---------- */

	public static function columns( $cols ) {
		return array(
			'cb'           => $cols['cb'],
			'title'        => 'Name',
			'pl_estimate'  => 'Estimate shown',
			'pl_roof'      => 'Roof',
			'pl_status'    => 'Status',
			'pl_timeframe' => 'When',
			'date'         => 'Received',
		);
	}

	public static function column( $col, $id ) {
		$l = Leads::get( $id );
		switch ( $col ) {
			case 'pl_estimate':
				echo esc_html( Leads::range( $l['estimate'] ) );
				break;
			case 'pl_roof':
				echo esc_html( self::roof_line( $l['input'] ) );
				break;
			case 'pl_status':
				echo self::pill( $l['status'] ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped inside.
				break;
			case 'pl_timeframe':
				echo esc_html( Leads::TIMEFRAMES[ $l['timeframe'] ] ?? '' );
				break;
		}
	}

	public static function row_actions( $actions, $post ) {
		if ( Leads::TYPE === $post->post_type ) {
			unset( $actions['inline hide-if-no-js'], $actions['view'] );
		}
		return $actions;
	}

	/* ---------- Lead page ---------- */

	public static function boxes() {
		remove_meta_box( 'slugdiv', Leads::TYPE, 'normal' );
		add_meta_box( 'pl_lead', 'Request', array( __CLASS__, 'lead_box' ), Leads::TYPE, 'normal', 'high' );
		add_meta_box( 'pl_status', 'Status', array( __CLASS__, 'status_box' ), Leads::TYPE, 'side', 'high' );
	}

	public static function lead_box( $post ) {
		$l     = Leads::get( $post->ID );
		$rates = pitchline_rates();
		$in    = is_array( $l['input'] ) ? $l['input'] : array();
		$est   = is_array( $l['estimate'] ) ? $l['estimate'] : array();
		?>
		<div class="pl-lead">
			<div class="pl-lead-range">
				<span>Estimate shown</span>
				<b><?php echo esc_html( Leads::range( $est ) ); ?></b>
				<small><?php echo esc_html( isset( $est['squares'] ) ? $est['squares'] . ' squares' : '' ); ?></small>
			</div>
			<dl class="pl-dl">
				<dt>Email</dt><dd><a href="mailto:<?php echo esc_attr( $l['email'] ); ?>"><?php echo esc_html( $l['email'] ); ?></a></dd>
				<dt>Phone</dt><dd><?php echo $l['phone'] ? '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $l['phone'] ) ) . '">' . esc_html( $l['phone'] ) . '</a>' : 'Not given'; ?></dd>
				<dt>ZIP code</dt><dd><?php echo esc_html( $l['zip'] ); ?></dd>
				<dt>When</dt><dd><?php echo esc_html( Leads::TIMEFRAMES[ $l['timeframe'] ] ?? '' ); ?></dd>
				<?php if ( $in ) : ?>
					<dt>Roof</dt><dd><?php echo esc_html( self::roof_line( $in ) ); ?></dd>
					<dt>Material</dt><dd><?php echo esc_html( $rates['materials'][ $in['material'] ]['label'] ?? '' ); ?></dd>
					<dt>Old roof</dt><dd><?php echo esc_html( '0' === (string) $in['tear_off'] ? 'Nothing to remove' : $in['tear_off'] . ' layer' . ( '1' === (string) $in['tear_off'] ? '' : 's' ) . ' to remove' ); ?></dd>
				<?php endif; ?>
				<dt>Notes</dt><dd><?php echo $l['notes'] ? nl2br( esc_html( $l['notes'] ) ) : 'None'; ?></dd>
				<dt>From page</dt><dd><?php echo $l['source'] ? '<a href="' . esc_url( $l['source'] ) . '">' . esc_html( wp_parse_url( $l['source'], PHP_URL_PATH ) ?: $l['source'] ) . '</a>' : 'Unknown'; ?></dd>
			</dl>
			<?php if ( ! empty( $est['lines'] ) ) : ?>
				<table class="pl-lines">
					<?php foreach ( $est['lines'] as $line ) : ?>
						<tr><td><?php echo esc_html( $line['label'] ); ?></td><td class="pl-num"><?php echo esc_html( Leads::money( $line['amount'] ) ); ?></td></tr>
					<?php endforeach; ?>
					<tr class="pl-total"><td>Middle of range</td><td class="pl-num"><?php echo esc_html( Leads::money( $est['mid'] ) ); ?></td></tr>
				</table>
			<?php endif; ?>
		</div>
		<?php
	}

	public static function status_box( $post ) {
		$l = Leads::get( $post->ID );
		wp_nonce_field( 'pitchline_status_' . $post->ID, 'pitchline_status_nonce' );
		echo '<p><label for="pl-status-select" class="screen-reader-text">Status</label><select id="pl-status-select" name="pitchline_status" class="widefat">';
		foreach ( Leads::STATUSES as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $l['status'], $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></p><p class="pl-muted">Received ' . esc_html( human_time_diff( $l['date'] ) ) . ' ago.</p>';
	}

	public static function save( $post_id, $post ) {
		if ( ! isset( $_POST['pitchline_status_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['pitchline_status_nonce'] ) ), 'pitchline_status_' . $post_id ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}
		$status = isset( $_POST['pitchline_status'] ) ? sanitize_key( wp_unslash( $_POST['pitchline_status'] ) ) : '';
		if ( isset( Leads::STATUSES[ $status ] ) ) {
			update_post_meta( $post_id, '_pl_status', $status );
		}
	}

	/* ---------- Rates and alerts ---------- */

	public static function settings() {
		register_setting( 'pitchline', 'pitchline_rates', array( 'sanitize_callback' => array( __CLASS__, 'clean_rates' ) ) );
		register_setting( 'pitchline', 'pitchline_settings', array( 'sanitize_callback' => array( __CLASS__, 'clean_settings' ) ) );
	}

	public static function clean_rates( $raw ) {
		$rates = Pricing::rates( is_array( $raw ) ? $raw : array() );
		return array(
			'materials'     => array_map( function ( $m ) { return array( 'rate' => $m['rate'] ); }, $rates['materials'] ),
			'tear_off'      => $rates['tear_off'],
			'gutter_per_ft' => $rates['gutter_per_ft'],
			'skylight_each' => $rates['skylight_each'],
			'ridge_vent'    => $rates['ridge_vent'],
			'permit'        => $rates['permit'],
		);
	}

	public static function clean_settings( $raw ) {
		$raw   = is_array( $raw ) ? $raw : array();
		$email = sanitize_email( $raw['notify_email'] ?? '' );
		$url   = esc_url_raw( trim( (string) ( $raw['webhook_url'] ?? '' ) ), array( 'https' ) );
		if ( ! empty( $raw['webhook_url'] ) && ! $url ) {
			add_settings_error( 'pitchline_settings', 'webhook', 'The webhook address must start with https://' );
		}
		return array( 'notify_email' => is_email( $email ) ? $email : get_option( 'admin_email' ), 'webhook_url' => $url );
	}

	public static function rates_page() {
		$rates    = pitchline_rates();
		$settings = pitchline_settings();
		$num      = function ( $name, $value, $step = '0.01' ) {
			$shown = '1' === $step ? (string) round( (float) $value ) : number_format( (float) $value, 2, '.', '' );
			printf( '<input type="number" min="0" step="%s" name="%s" value="%s" class="small-text pl-input">', esc_attr( $step ), esc_attr( $name ), esc_attr( $shown ) );
		};
		?>
		<div class="wrap pl-admin">
			<h1 class="pl-title">Rates and alerts</h1>
			<p class="pl-lede">The estimator uses these numbers. Visitors see a range from 8% under to 12% over the total, rounded to $50.</p>
			<?php settings_errors( 'pitchline_settings' ); ?>
			<form method="post" action="options.php">
				<?php settings_fields( 'pitchline' ); ?>
				<div class="pl-grid">
					<section class="pl-panel">
						<h2>Materials, installed price per sq ft</h2>
						<table class="form-table pl-form">
							<?php foreach ( $rates['materials'] as $key => $m ) : ?>
								<tr><th scope="row"><?php echo esc_html( $m['label'] ); ?><br><span class="pl-muted"><?php echo esc_html( $m['life'] ); ?></span></th>
									<td>$ <?php $num( 'pitchline_rates[materials][' . $key . '][rate]', $m['rate'] ); ?></td></tr>
							<?php endforeach; ?>
						</table>
						<h2>Removing the old roof, per sq ft</h2>
						<table class="form-table pl-form">
							<tr><th scope="row">One layer</th><td>$ <?php $num( 'pitchline_rates[tear_off][1]', $rates['tear_off']['1'] ); ?></td></tr>
							<tr><th scope="row">Two layers</th><td>$ <?php $num( 'pitchline_rates[tear_off][2]', $rates['tear_off']['2'] ); ?></td></tr>
						</table>
					</section>
					<section class="pl-panel">
						<h2>Extras</h2>
						<table class="form-table pl-form">
							<tr><th scope="row">Gutters, per ft</th><td>$ <?php $num( 'pitchline_rates[gutter_per_ft]', $rates['gutter_per_ft'] ); ?></td></tr>
							<tr><th scope="row">Skylight, each</th><td>$ <?php $num( 'pitchline_rates[skylight_each]', $rates['skylight_each'], '1' ); ?></td></tr>
							<tr><th scope="row">Ridge vent</th><td>$ <?php $num( 'pitchline_rates[ridge_vent]', $rates['ridge_vent'], '1' ); ?></td></tr>
							<tr><th scope="row">Permit and disposal</th><td>$ <?php $num( 'pitchline_rates[permit]', $rates['permit'], '1' ); ?></td></tr>
						</table>
						<h2>When a lead comes in</h2>
						<table class="form-table pl-form">
							<tr><th scope="row"><label for="pl-email">Email the lead to</label></th>
								<td><input id="pl-email" type="email" class="regular-text" name="pitchline_settings[notify_email]" value="<?php echo esc_attr( $settings['notify_email'] ); ?>"></td></tr>
							<tr><th scope="row"><label for="pl-hook">Also send to a webhook</label></th>
								<td><input id="pl-hook" type="url" class="regular-text" placeholder="https://hooks.zapier.com/..." name="pitchline_settings[webhook_url]" value="<?php echo esc_attr( $settings['webhook_url'] ); ?>">
									<p class="description">Optional. For Zapier, Make, n8n or a HubSpot workflow. The lead is sent as JSON.</p></td></tr>
						</table>
					</section>
				</div>
				<?php submit_button( 'Save rates' ); ?>
			</form>
		</div>
		<?php
	}

	/* ---------- Helpers ---------- */

	public static function roof_line( $in ) {
		if ( ! is_array( $in ) || empty( $in['area'] ) ) {
			return '';
		}
		$pitch = Leads::PITCHES[ $in['pitch'] ] ?? '';
		return number_format( $in['area'] ) . ' sq ft, ' . strtolower( $pitch ) . ', ' . $in['stories'] . ( '1' === (string) $in['stories'] ? ' story' : ' stories' );
	}

	public static function pill( $status ) {
		$label = Leads::STATUSES[ $status ] ?? 'New';
		return '<span class="pl-pill pl-pill-' . esc_attr( $status ) . '">' . esc_html( $label ) . '</span>';
	}
}
