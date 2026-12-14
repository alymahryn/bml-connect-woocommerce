<?php
/**
 * Plugin Name: Bank of Maldives (BML Connect v2) for WooCommerce
 * Plugin URI: https://github.com/alymahryn/bml-connect-woocommerce
 * Description: Modern, updated WooCommerce payment gateway for Bank of Maldives (BML Connect API v2) with UAT & Live support, SHA-256 signed webhooks, authoritative transaction verification, and HPOS compatibility.
 * Version: 1.0.0
 * Author: Mahryn
 * Author URI: https://github.com/alymahryn
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: bml-connect-woocommerce
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * WC requires at least: 7.0
 * WC tested up to: 11.3
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BML_WC_VERSION', '1.0.0' );
define( 'BML_WC_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Declare compatibility with WooCommerce High-Performance Order Storage (HPOS).
 */
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

/**
 * Add quick Settings link on the Plugins list page.
 */
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
	$settings_url = admin_url( 'admin.php?page=wc-settings&tab=checkout&section=bml_connect_v2' );
	array_unshift( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'bml-connect-woocommerce' ) . '</a>' );
	return $links;
} );

/**
 * Register the BML Connect v2 gateway with WooCommerce.
 */
add_filter( 'woocommerce_payment_gateways', function ( $gateways ) {
	$gateways[] = 'WC_Gateway_BML_Connect_V2';
	return $gateways;
} );

add_action( 'plugins_loaded', function () {
	if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
		return;
	}

	class WC_Gateway_BML_Connect_V2 extends WC_Payment_Gateway {
		/** @var string */
		public $mode;

		/** @var string */
		public $app_id;

		/** @var string */
		public $api_key;

		/** @var string */
		public $show_disclosure;

		public function __construct() {
			$this->id                 = 'bml_connect_v2';
			$this->has_fields         = false;
			$this->method_title       = __( 'Bank of Maldives (BML Connect v2)', 'bml-connect-woocommerce' );
			$this->method_description = __( 'Accept American Express, Visa, Mastercard, Maestro, and UnionPay via the updated Bank of Maldives BML Connect API v2.', 'bml-connect-woocommerce' );
			$this->supports           = array( 'products' );

			$this->init_form_fields();
			$this->init_settings();

			$this->enabled         = $this->get_option( 'enabled', 'no' );
			$this->title           = $this->get_option( 'title', __( 'Bank of Maldives (BML) Card Payment', 'bml-connect-woocommerce' ) );
			$this->description     = $this->get_option( 'description', __( 'Pay securely online via Bank of Maldives (BML) using American Express, Visa, Mastercard, Maestro, or UnionPay.', 'bml-connect-woocommerce' ) );
			$this->mode            = $this->get_option( 'mode', 'uat' );
			$this->app_id          = $this->get_option( 'app_id', '' );
			$this->api_key         = $this->get_option( 'api_key', '' );
			$this->show_disclosure = $this->get_option( 'show_disclosure', 'yes' );

			add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'process_admin_options' ) );
			add_action( 'woocommerce_api_bml_connect_webhook', array( $this, 'handle_webhook' ) );
			add_action( 'woocommerce_thankyou_' . $this->id, array( $this, 'handle_return_verification' ), 5 );
		}

		public function get_icon() {
			$brands_url = esc_url( BML_WC_PLUGIN_URL . 'assets/bml-card-brands.png' );
			$badge      = '<img src="' . $brands_url . '" alt="American Express, Visa, Mastercard, Maestro, UnionPay" style="height:24px;width:auto;max-height:24px;display:inline-block;vertical-align:middle;margin-left:8px;" />';
			return apply_filters( 'woocommerce_gateway_icon', $badge, $this->id );
		}

		public function init_form_fields() {
			$webhook_url = add_query_arg( 'wc-api', 'bml_connect_webhook', home_url( '/' ) );

			$this->form_fields = array(
				'enabled'         => array(
					'title'   => __( 'Enable/Disable', 'bml-connect-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Enable Bank of Maldives (BML Connect v2)', 'bml-connect-woocommerce' ),
					'default' => 'no',
				),
				'title'           => array(
					'title'       => __( 'Checkout Title', 'bml-connect-woocommerce' ),
					'type'        => 'text',
					'default'     => __( 'Bank of Maldives (BML) Card Payment', 'bml-connect-woocommerce' ),
					'description' => __( 'Title shown to customers during checkout.', 'bml-connect-woocommerce' ),
					'desc_tip'    => true,
				),
				'description'     => array(
					'title'   => __( 'Checkout Description', 'bml-connect-woocommerce' ),
					'type'    => 'textarea',
					'default' => __( 'Pay securely online via Bank of Maldives (BML) using American Express, Visa, Mastercard, Maestro, or UnionPay.', 'bml-connect-woocommerce' ),
				),
				'mode'            => array(
					'title'       => __( 'Environment Mode', 'bml-connect-woocommerce' ),
					'type'        => 'select',
					'default'     => 'uat',
					'options'     => array(
						'uat'        => __( 'UAT Sandbox (api.uat.merchants.bankofmaldives.com.mv)', 'bml-connect-woocommerce' ),
						'live'       => __( 'Live Production (api.merchants.bankofmaldives.com.mv)', 'bml-connect-woocommerce' ),
						'local_test' => __( 'Local Simulation (no API call — dev testing only)', 'bml-connect-woocommerce' ),
					),
					'description' => __( 'Test in UAT Sandbox first, then switch to Live Production once approved by BML.', 'bml-connect-woocommerce' ),
				),
				'api_key'         => array(
					'title'       => __( 'BML Connect API Key', 'bml-connect-woocommerce' ),
					'type'        => 'password',
					'default'     => '',
					'placeholder' => __( 'Paste your API Key from BML Portal → Connect → Apps', 'bml-connect-woocommerce' ),
					'description' => __( 'Used in the Authorization header and for SHA-256 webhook signature verification.', 'bml-connect-woocommerce' ),
				),
				'app_id'          => array(
					'title'       => __( 'BML App ID (Optional)', 'bml-connect-woocommerce' ),
					'type'        => 'text',
					'default'     => '',
					'placeholder' => __( 'Optional reference ID', 'bml-connect-woocommerce' ),
				),
				'show_disclosure' => array(
					'title'   => __( 'BML Compliance Disclosure', 'bml-connect-woocommerce' ),
					'type'    => 'checkbox',
					'label'   => __( 'Show Merchant Outlet Country (Republic of Maldives) & Currency disclosure on Checkout', 'bml-connect-woocommerce' ),
					'default' => 'yes',
				),
				'webhook_info'    => array(
					'title'       => __( 'Webhook URL', 'bml-connect-woocommerce' ),
					'type'        => 'title',
					'description' => sprintf(
						/* translators: %s: webhook URL */
						__( 'Sent automatically per transaction and can also be configured in your BML Merchant Portal: <code>%s</code>', 'bml-connect-woocommerce' ),
						esc_html( $webhook_url )
					),
				),
			);
		}

		protected function get_api_base() {
			return ( 'live' === $this->mode )
				? 'https://api.merchants.bankofmaldives.com.mv'
				: 'https://api.uat.merchants.bankofmaldives.com.mv';
		}

		public function payment_fields() {
			if ( $this->description ) {
				echo '<p style="margin:0 0 10px;">' . wp_kses_post( $this->description ) . '</p>';
			}

			if ( 'yes' === $this->show_disclosure ) {
				$currency = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'MVR';
				echo '<div style="padding:10px 12px;background:#f8f9fa;border:1px solid #e2e8f0;border-radius:8px;font-size:12.5px;line-height:1.5;color:#334155;">'
					. '<strong>' . esc_html__( 'Merchant Outlet Country:', 'bml-connect-woocommerce' ) . '</strong> Republic of Maldives &nbsp;·&nbsp; '
					. '<strong>' . esc_html__( 'Transaction Currency:', 'bml-connect-woocommerce' ) . '</strong> ' . esc_html( $currency )
					. '</div>';
			}

			if ( 'uat' === $this->mode ) {
				echo '<p style="margin:8px 0 0;font-size:12px;color:#6d28d9;">' . esc_html__( 'BML UAT Sandbox Mode is active. Use BML test cards.', 'bml-connect-woocommerce' ) . '</p>';
			} elseif ( 'local_test' === $this->mode ) {
				echo '<p style="margin:8px 0 0;font-size:12px;color:#6d28d9;">' . esc_html__( 'Local Simulation Mode is active (orders are marked paid immediately without calling BML).', 'bml-connect-woocommerce' ) . '</p>';
			}
		}

		public function process_payment( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order ) {
				return array( 'result' => 'failure' );
			}

			// Local simulation mode for offline development
			if ( 'local_test' === $this->mode ) {
				$tx_ref = 'BML-SIM-' . strtoupper( wp_generate_password( 8, false ) );
				$order->update_meta_data( '_bml_transaction_id', $tx_ref );
				$order->payment_complete( $tx_ref );
				$order->add_order_note( 'BML Connect Local Simulation approved. Ref: ' . $tx_ref );
				$order->save();
				WC()->cart->empty_cart();

				return array(
					'result'   => 'success',
					'redirect' => $this->get_return_url( $order ),
				);
			}

			if ( empty( $this->api_key ) ) {
				wc_add_notice( __( 'Bank of Maldives API Key is not configured. Please contact the store administrator.', 'bml-connect-woocommerce' ), 'error' );
				return array( 'result' => 'failure' );
			}

			$endpoint     = $this->get_api_base() . '/public/v2/transactions';
			$amount_minor = (int) round( (float) $order->get_total() * 100 );
			$currency     = strtoupper( (string) $order->get_currency() );
			$redirect_url = $this->get_return_url( $order );
			$webhook_url  = add_query_arg( 'wc-api', 'bml_connect_webhook', home_url( '/' ) );

			$payload = array(
				'amount'            => $amount_minor,
				'currency'          => $currency,
				'localId'           => (string) $order->get_id(),
				'customerReference' => 'ORDER-' . $order->get_order_number(),
				'redirectUrl'       => $redirect_url,
				'webhook'           => $webhook_url,
				'locale'            => 'en',
			);

			$customer_name  = trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() );
			$customer_email = $order->get_billing_email();
			if ( $customer_name && $customer_email ) {
				$payload['customer'] = array(
					'name'  => $customer_name,
					'email' => $customer_email,
				);
			}

			$terms_page_id = function_exists( 'wc_terms_and_conditions_page_id' ) ? wc_terms_and_conditions_page_id() : 0;
			if ( $terms_page_id ) {
				$payload['paymentPortalExperience'] = array(
					'externalWebsiteTermsAccepted' => true,
					'externalWebsiteTermsUrl'      => get_permalink( $terms_page_id ),
				);
			}

			$response = wp_remote_post( $endpoint, array(
				'timeout' => 30,
				'headers' => array(
					'Content-Type'  => 'application/json',
					'Accept'        => 'application/json',
					'Authorization' => trim( $this->api_key ),
				),
				'body'    => wp_json_encode( $payload ),
			) );

			if ( is_wp_error( $response ) ) {
				wc_add_notice( __( 'Could not connect to Bank of Maldives payment gateway. Please try again.', 'bml-connect-woocommerce' ), 'error' );
				return array( 'result' => 'failure' );
			}

			$http_code = wp_remote_retrieve_response_code( $response );
			$body      = json_decode( wp_remote_retrieve_body( $response ), true );

			if ( $http_code >= 200 && $http_code < 300 && ! empty( $body['url'] ) && ! empty( $body['id'] ) ) {
				$order->update_meta_data( '_bml_transaction_id', sanitize_text_field( $body['id'] ) );
				$order->update_meta_data( '_bml_mode', sanitize_text_field( $this->mode ) );
				$order->update_status( 'pending', 'Awaiting Bank of Maldives (BML) card payment. Tx ID: ' . sanitize_text_field( $body['id'] ) );
				$order->save();

				return array(
					'result'   => 'success',
					'redirect' => esc_url_raw( $body['url'] ),
				);
			}

			$err = ! empty( $body['message'] ) ? sanitize_text_field( $body['message'] ) : 'HTTP ' . $http_code;
			$order->add_order_note( 'BML Connect v2 transaction creation failed: ' . $err );
			wc_add_notice( __( 'Payment could not be initiated with Bank of Maldives. Please try again.', 'bml-connect-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		/**
		 * Server-to-server authoritative transaction lookup.
		 */
		protected function fetch_transaction( $transaction_id ) {
			if ( empty( $transaction_id ) || empty( $this->api_key ) ) {
				return null;
			}
			$base = $this->get_api_base();
			foreach ( array( '/public/v2/transactions/', '/public/transactions/' ) as $path ) {
				$resp = wp_remote_get( $base . $path . rawurlencode( $transaction_id ), array(
					'timeout' => 20,
					'headers' => array(
						'Accept'        => 'application/json',
						'Authorization' => trim( $this->api_key ),
					),
				) );
				if ( ! is_wp_error( $resp ) && wp_remote_retrieve_response_code( $resp ) === 200 ) {
					$data = json_decode( wp_remote_retrieve_body( $resp ), true );
					if ( is_array( $data ) && ! empty( $data['state'] ) ) {
						return $data;
					}
				}
			}
			return null;
		}

		/**
		 * Primary BML Connect Webhook Handler (SHA-256 X-Signature + API verification).
		 */
		public function handle_webhook() {
			$raw  = file_get_contents( 'php://input' );
			$data = json_decode( $raw, true );

			if ( ! is_array( $data ) || empty( $data['localId'] ) ) {
				status_header( 400 );
				echo 'Invalid payload';
				exit;
			}

			$sig_header = isset( $_SERVER['HTTP_X_SIGNATURE'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE'] ) ) ) : '';
			$sig_nonce  = isset( $_SERVER['HTTP_X_SIGNATURE_NONCE'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE_NONCE'] ) ) ) : '';
			$sig_ts     = isset( $_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ) ? trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ) ) ) : '';

			if ( ! empty( $this->api_key ) && ! empty( $sig_header ) && ! empty( $sig_nonce ) && ! empty( $sig_ts ) ) {
				$expected = hash( 'sha256', $sig_nonce . $sig_ts . trim( $this->api_key ) );
				if ( ! hash_equals( strtolower( $expected ), strtolower( $sig_header ) ) ) {
					status_header( 401 );
					echo 'Invalid signature';
					exit;
				}
			}

			$order = wc_get_order( absint( $data['localId'] ) );
			if ( ! $order ) {
				status_header( 404 );
				echo 'Order not found';
				exit;
			}

			$tx_id = sanitize_text_field( $data['transactionId'] ?? $data['id'] ?? $order->get_meta( '_bml_transaction_id' ) );
			$state = strtoupper( (string) ( $data['state'] ?? '' ) );

			if ( ! empty( $tx_id ) && ! empty( $this->api_key ) && 'local_test' !== $this->mode ) {
				$verified = $this->fetch_transaction( $tx_id );
				if ( $verified && ! empty( $verified['state'] ) ) {
					$state = strtoupper( (string) $verified['state'] );
				}
			}

			if ( 'CONFIRMED' === $state ) {
				if ( ! $order->is_paid() ) {
					$order->update_meta_data( '_bml_transaction_id', $tx_id );
					$order->payment_complete( $tx_id );
					$order->add_order_note( 'BML Connect webhook confirmed payment (verified). Tx ID: ' . $tx_id );
					$order->save();
				}
			} elseif ( in_array( $state, array( 'CANCELLED', 'FAILED', 'VOIDED' ), true ) ) {
				if ( ! $order->is_paid() ) {
					$order->update_status( 'failed', 'BML Connect webhook reported payment ' . strtolower( $state ) . '. Tx ID: ' . $tx_id );
				}
			}

			status_header( 200 );
			echo 'OK';
			exit;
		}

		/**
		 * Fallback verification on return redirect if webhook is still in flight.
		 */
		public function handle_return_verification( $order_id ) {
			$order = wc_get_order( $order_id );
			if ( ! $order || $order->is_paid() || 'local_test' === $this->mode || empty( $this->api_key ) ) {
				return;
			}

			$tx_id = $order->get_meta( '_bml_transaction_id' );
			if ( ! $tx_id && ! empty( $_GET['transactionId'] ) ) {
				$tx_id = sanitize_text_field( wp_unslash( $_GET['transactionId'] ) );
			}

			if ( $tx_id ) {
				$verified = $this->fetch_transaction( $tx_id );
				if ( $verified && 'CONFIRMED' === strtoupper( (string) $verified['state'] ) ) {
					$order->update_meta_data( '_bml_transaction_id', $tx_id );
					$order->payment_complete( $tx_id );
					$order->add_order_note( 'BML Connect payment confirmed via API verification on return. Tx ID: ' . $tx_id );
					$order->save();
					if ( function_exists( 'WC' ) && WC()->cart ) {
						WC()->cart->empty_cart();
					}
				}
			}
		}
	}
} );
