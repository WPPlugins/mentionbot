<?php
/**
 * Plugin Name:       Mentionbot
 * Description:       See when AI assistants use your site to answer someone, and when they send you visitors. A live card of AI mentions under Tools > Mentionbot. No cookies, no visitor tracking.
 * Version:           1.0.0
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Mention Group
 * Author URI:        https://mentiongroup.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       mentionbot
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'MENTIONBOT_VERSION', '1.0.0' );
define( 'MENTIONBOT_COLLECT_URL', 'https://mention.report/api/collect' );
define( 'MENTIONBOT_REGISTER_URL', 'https://mention.report/api/mentionbot-register' );
define( 'MENTIONBOT_API', 'https://mention.report' );

/**
 * AI assistants that fetch a page because a person asked them something right now.
 * Matched against the user agent. These are mentions in the making: the page is being used in an answer.
 */
function mentionbot_assistants() {
	return array( 'ChatGPT-User', 'Claude-User', 'Perplexity-User', 'MistralAI-User' );
}

/** AI answer sites that send people here, keyed by the short name the page script reports. */
function mentionbot_referrers() {
	return array(
		'chatgpt'    => 'https://chatgpt.com/',
		'perplexity' => 'https://www.perplexity.ai/',
		'claude'     => 'https://claude.ai/',
		'copilot'    => 'https://copilot.microsoft.com/',
		'gemini'     => 'https://gemini.google.com/',
		'you'        => 'https://you.com/',
	);
}

function mentionbot_site() {
	$host = wp_parse_url( home_url(), PHP_URL_HOST );
	return preg_replace( '/^www\./', '', strtolower( (string) $host ) );
}

/** A private key, made once. It proves this install owns the site. */
function mentionbot_key() {
	$key = get_option( 'mentionbot_key' );
	if ( ! $key ) {
		$key = wp_generate_password( 48, false, false );
		update_option( 'mentionbot_key', $key, false );
	}
	return $key;
}
register_activation_hook( __FILE__, 'mentionbot_key' );

/** The current request path, without the query string. */
function mentionbot_path() {
	$uri  = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
	$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
	return '' === $path ? '/' : substr( $path, 0, 200 );
}

/** Send one mention to the service. Non-blocking, so it never slows a page. */
function mentionbot_send( $path, $ua, $ref ) {
	wp_remote_post(
		MENTIONBOT_COLLECT_URL,
		array(
			'blocking' => false,
			'timeout'  => 1,
			'headers'  => array( 'Content-Type' => 'application/json' ),
			'body'     => wp_json_encode(
				array(
					'site' => mentionbot_site(),
					'key'  => mentionbot_key(),
					'path' => $path,
					'ua'   => $ua,
					'ref'  => $ref,
				)
			),
		)
	);
}

/** Serve the ownership file at /.well-known/mentionbot.txt (and ?mentionbot_verify=1), only during a Connect check. */
function mentionbot_verify_file() {
	$path = mentionbot_path();
	$home = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
	$want = rtrim( $home, '/' ) . '/.well-known/mentionbot.txt';
	if ( $path === $want || isset( $_GET['mentionbot_verify'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( ! get_option( 'mentionbot_pending' ) ) {
			return; // Only answer during the few seconds of a Connect check, so the key never stays public.
		}
		nocache_headers();
		header( 'Content-Type: text/plain; charset=utf-8' );
		echo 'mentionbot-key: ' . esc_html( mentionbot_key() );
		exit;
	}
}
add_action( 'init', 'mentionbot_verify_file', 0 );

/** An AI assistant is reading a page to answer someone: count it. */
function mentionbot_log_assistant() {
	if ( ! get_option( 'mentionbot_connected' ) || is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
		return;
	}
	$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ) ) : '';
	if ( '' === $ua ) {
		return;
	}
	foreach ( mentionbot_assistants() as $name ) {
		if ( false !== strpos( $ua, strtolower( $name ) ) ) {
			mentionbot_send( mentionbot_path(), $name, '' );
			return;
		}
	}
}
add_action( 'init', 'mentionbot_log_assistant', 1 );

/**
 * A person arrived from an AI answer. The page script reports it here, on this site,
 * so it still counts when the page itself came from a cache.
 */
function mentionbot_rest_routes() {
	register_rest_route(
		'mentionbot/v1',
		'/visit',
		array(
			'methods'             => 'POST',
			'callback'            => 'mentionbot_rest_visit',
			'permission_callback' => '__return_true', // Anonymous visitors report the AI site that sent them. Input is checked against a fixed list and rate limited.
			'args'                => array(
				'from' => array(
					'type'     => 'string',
					'required' => true,
					'enum'     => array_keys( mentionbot_referrers() ),
				),
				'path' => array(
					'type'              => 'string',
					'required'          => true,
					'sanitize_callback' => 'sanitize_text_field',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'mentionbot_rest_routes' );

function mentionbot_rest_visit( WP_REST_Request $request ) {
	if ( ! get_option( 'mentionbot_connected' ) ) {
		return new WP_REST_Response( null, 204 );
	}
	// At most 60 reports a minute, so a flood of fake reports can't run up the count.
	$window = 'mentionbot_rate_' . gmdate( 'YmdHi' );
	$count  = (int) get_transient( $window );
	if ( $count >= 60 ) {
		return new WP_REST_Response( null, 204 );
	}
	set_transient( $window, $count + 1, 120 );

	$refs = mentionbot_referrers();
	$from = (string) $request->get_param( 'from' );
	$path = (string) wp_parse_url( (string) $request->get_param( 'path' ), PHP_URL_PATH );
	if ( ! isset( $refs[ $from ] ) || '' === $path || '/' !== $path[0] ) {
		return new WP_REST_Response( null, 204 );
	}
	mentionbot_send( substr( $path, 0, 200 ), 'Mozilla/5.0', $refs[ $from ] );
	return new WP_REST_Response( null, 204 );
}

/** The page script: does nothing unless the visitor came from an AI answer. No cookies, nothing stored. */
function mentionbot_page_script() {
	if ( ! get_option( 'mentionbot_connected' ) ) {
		return;
	}
	wp_register_script( 'mentionbot', false, array(), MENTIONBOT_VERSION, array( 'in_footer' => true ) );
	wp_enqueue_script( 'mentionbot' );
	$endpoint = esc_url_raw( rest_url( 'mentionbot/v1/visit' ) );
	$js       = '(function(){var m={"chatgpt.com":"chatgpt","chat.openai.com":"chatgpt","perplexity.ai":"perplexity","claude.ai":"claude","copilot.microsoft.com":"copilot","gemini.google.com":"gemini","you.com":"you"};'
		. 'var h="";try{h=new URL(document.referrer).hostname.replace(/^www\./,"");}catch(e){}'
		. 'var f=m[h];if(!f){var u=/[?&]utm_source=(chatgpt|perplexity|claude|copilot|gemini)/i.exec(location.search);if(u){f=u[1].toLowerCase();}}'
		. 'if(!f||!window.fetch){return;}'
		. 'fetch(' . wp_json_encode( $endpoint ) . ',{method:"POST",headers:{"Content-Type":"application/json"},body:JSON.stringify({from:f,path:location.pathname}),keepalive:true,credentials:"omit"}).catch(function(){});})();';
	wp_add_inline_script( 'mentionbot', $js );
}
add_action( 'wp_enqueue_scripts', 'mentionbot_page_script' );

/* ---------- Admin: Tools > Mentionbot ---------- */

function mentionbot_menu() {
	add_management_page( 'Mentionbot', 'Mentionbot', 'manage_options', 'mentionbot', 'mentionbot_page' );
}
add_action( 'admin_menu', 'mentionbot_menu' );

function mentionbot_plugin_link( $links ) {
	array_unshift( $links, '<a href="' . esc_url( admin_url( 'tools.php?page=mentionbot' ) ) . '">' . esc_html__( 'Connect', 'mentionbot' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'mentionbot_plugin_link' );

function mentionbot_handle_post() {
	if ( ! isset( $_POST['mentionbot_action'] ) || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	check_admin_referer( 'mentionbot' );
	$action = sanitize_key( wp_unslash( $_POST['mentionbot_action'] ) );

	if ( 'connect' === $action ) {
		$email = isset( $_POST['mentionbot_email'] ) ? sanitize_email( wp_unslash( $_POST['mentionbot_email'] ) ) : '';
		update_option( 'mentionbot_pending', 1, false );
		$res = wp_remote_post(
			MENTIONBOT_REGISTER_URL,
			array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json' ),
				'body'    => wp_json_encode(
					array(
						'site'     => mentionbot_site(),
						'home'     => home_url( '/' ),
						'key'      => mentionbot_key(),
						'email'    => $email,
						'platform' => 'wordpress',
					)
				),
			)
		);
		delete_option( 'mentionbot_pending' );
		$body = is_wp_error( $res ) ? null : json_decode( wp_remote_retrieve_body( $res ), true );
		if ( is_array( $body ) && ! empty( $body['ok'] ) ) {
			update_option( 'mentionbot_connected', 1, false );
			set_transient( 'mentionbot_notice', array( 'success', __( 'Connected. AI mentions now count toward your card.', 'mentionbot' ) ), 60 );
		} else {
			$msg = is_wp_error( $res ) ? $res->get_error_message() : ( isset( $body['error'] ) ? (string) $body['error'] : __( 'Could not connect.', 'mentionbot' ) );
			set_transient( 'mentionbot_notice', array( 'error', $msg ), 60 );
		}
	} elseif ( 'disconnect' === $action ) {
		delete_option( 'mentionbot_connected' );
		delete_option( 'mentionbot_key' ); // A fresh key is made on the next Connect.
		set_transient( 'mentionbot_notice', array( 'success', __( 'Disconnected. Nothing more is sent.', 'mentionbot' ) ), 60 );
	}
	wp_safe_redirect( admin_url( 'tools.php?page=mentionbot' ) );
	exit;
}
add_action( 'admin_init', 'mentionbot_handle_post' );

function mentionbot_admin_assets( $hook ) {
	if ( 'tools_page_mentionbot' === $hook && get_option( 'mentionbot_connected' ) ) {
		wp_enqueue_script( 'mentionbot-card', plugins_url( 'assets/card.js', __FILE__ ), array(), MENTIONBOT_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script(
			'mentionbot-card',
			'window.mentionbotCard = ' . wp_json_encode(
				array(
					'site' => mentionbot_site(),
					'api'  => MENTIONBOT_API,
				)
			) . ';',
			'before'
		);
	}
}
add_action( 'admin_enqueue_scripts', 'mentionbot_admin_assets' );

function mentionbot_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$connected = (bool) get_option( 'mentionbot_connected' );
	$notice    = get_transient( 'mentionbot_notice' );
	delete_transient( 'mentionbot_notice' );
	$site = mentionbot_site();
	?>
	<div class="wrap">
		<h1><span aria-hidden="true" style="color:#11663F;font-weight:700">@</span> Mentionbot</h1>
		<?php if ( $notice ) : ?>
			<div class="notice notice-<?php echo esc_attr( $notice[0] ); ?> is-dismissible"><p><?php echo esc_html( $notice[1] ); ?></p></div>
		<?php endif; ?>
		<p style="max-width:640px"><?php esc_html_e( 'Mentionbot counts the moments AI uses your site: when an assistant like ChatGPT, Claude or Perplexity reads a page to answer someone, and when a person clicks through to you from an AI answer. It records nothing about who your visitors are and sets no cookies.', 'mentionbot' ); ?></p>

		<?php if ( ! $connected ) : ?>
			<h2>
			<?php
			/* translators: %s: the site's domain. */
			echo esc_html( sprintf( __( 'Connect %s', 'mentionbot' ), $site ) );
			?>
			</h2>
			<form method="post">
				<?php wp_nonce_field( 'mentionbot' ); ?>
				<input type="hidden" name="mentionbot_action" value="connect">
				<p><label for="mentionbot_email"><?php esc_html_e( 'Email (optional, for updates about Mentionbot)', 'mentionbot' ); ?></label><br>
				<input type="email" class="regular-text" id="mentionbot_email" name="mentionbot_email" value=""></p>
				<p class="description" style="max-width:640px"><?php esc_html_e( 'Connecting sends your domain to mention.report and confirms you own it by checking a small file this plugin serves at /.well-known/mentionbot.txt for a few seconds. After that, each AI mention sends only the page path, the AI assistant or AI site involved, and the time.', 'mentionbot' ); ?></p>
				<?php submit_button( __( 'Connect', 'mentionbot' ) ); ?>
			</form>
		<?php else : ?>
			<h2>
			<?php
			/* translators: %s: the site's domain. */
			echo esc_html( sprintf( __( 'AI mentions of %s', 'mentionbot' ), $site ) );
			?>
			</h2>
			<div id="mentionbot-card"></div>
			<form method="post" style="margin-top:20px">
				<?php wp_nonce_field( 'mentionbot' ); ?>
				<input type="hidden" name="mentionbot_action" value="disconnect">
				<?php submit_button( __( 'Disconnect', 'mentionbot' ), 'secondary' ); ?>
			</form>
		<?php endif; ?>
		<p class="description" style="max-width:640px;margin-top:24px"><?php esc_html_e( 'Counts are based on what AI tools say they are and where visitors say they came from, so they can be incomplete or wrong. Mention Group is not responsible for decisions made using this data.', 'mentionbot' ); ?></p>
	</div>
	<?php
}
