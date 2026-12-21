<?php
/**
 * API keys for the embedding providers: where to find them, and how the
 * plugin stores one when it has to.
 *
 * A key is looked for in this order, and the first one found is used:
 *  1. Environment variable ACCESSIBLE_TO_AGENTS_EMBEDDING_API_KEY.
 *  2. Constant ACCESSIBLE_TO_AGENTS_EMBEDDING_API_KEY in wp-config.php.
 *  3. WordPress's Settings → Connectors (WordPress 7.0+): the connector's own
 *     environment variable or constant, then the key saved on that screen.
 *     For the AI providers WordPress itself registers (OpenAI, Google), the
 *     saved key is asked of WordPress's AI Client, never read from its option;
 *     only the connectors this plugin registers (Mistral, Voyage, Jina,
 *     Cloudflare) are read from their own options.
 *  4. The key typed into this plugin's settings, stored ENCRYPTED.
 *
 * Encryption (4): libsodium secretbox (authenticated encryption, random nonce),
 * with a key derived from ACCESSIBLE_TO_AGENTS_ENCRYPTION_KEY if defined, otherwise
 * from the LOGGED_IN_KEY / LOGGED_IN_SALT security keys in wp-config.php. That
 * keeps the API key safe in database backups, exports and staging copies; it
 * can't protect against someone who can read wp-config.php as well. If the
 * security keys change, the stored key can no longer be read and the admin is
 * asked to enter it again.
 *
 * Keys are stored per provider (switching providers keeps each one) in their
 * own option, which is never autoloaded and never part of the settings array.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Search;

defined( 'ABSPATH' ) || exit;

final class Credentials {

	/** Option holding the encrypted keys: provider ID => ciphertext. */
	public const OPTION = 'accessible_to_agents_secrets';

	/** Constant and environment variable that override everything. */
	public const OVERRIDE_NAME = 'ACCESSIBLE_TO_AGENTS_EMBEDDING_API_KEY';

	/** Constant for a dedicated encryption key (otherwise the wp-config.php security keys are used). */
	public const ENCRYPTION_KEY_NAME = 'ACCESSIBLE_TO_AGENTS_ENCRYPTION_KEY';

	/** Marks the storage format, so it can change later without guessing. */
	private const FORMAT = 'ata1:';

	/** The placeholder wp-config-sample.php ships with. */
	private const SAMPLE_PHRASE = 'put your unique phrase here';

	/** Connector type for the connectors this plugin registers. */
	private const CONNECTOR_TYPE = 'embeddings';

	public function register(): void {
		add_action( 'wp_connectors_init', array( self::class, 'register_connectors' ) );
	}

	// ------------------------------------------------------------------
	// Finding a key.
	// ------------------------------------------------------------------

	/** The API key for a provider, or "" when there is none. */
	public static function api_key( string $provider_id ): string {
		return self::find( $provider_id )['key'];
	}

	/**
	 * Where a provider's key comes from, for the settings page.
	 *
	 * @return array{source:string,detail:string,masked:string} source is one of
	 *         env, constant, connector, stored, unreadable, none.
	 */
	public static function status( string $provider_id ): array {
		$found = self::find( $provider_id );
		unset( $found['key'] );
		return $found;
	}

	/** @return array{key:string,source:string,detail:string,masked:string} */
	private static function find( string $provider_id ): array {
		// 1–2: the plugin's own override.
		$value = self::env_or_constant( self::OVERRIDE_NAME, self::OVERRIDE_NAME );
		if ( '' !== $value['key'] ) {
			return self::found( $value['key'], $value['source'], self::OVERRIDE_NAME );
		}

		// 3: WordPress Connectors.
		$connector = self::connector( $provider_id );
		if ( $connector ) {
			$auth  = $connector['authentication'];
			$value = self::env_or_constant( $auth['env_var_name'] ?? '', $auth['constant_name'] ?? '' );
			if ( '' === $value['key'] ) {
				$value = array(
					'key'    => self::saved_connector_key( $provider_id, $connector ),
					'source' => 'database',
				);
			}
			if ( '' !== $value['key'] ) {
				return self::found( $value['key'], 'connector', (string) $connector['name'] );
			}
		}

		// 4: our encrypted copy.
		$stored = (array) get_option( self::OPTION, array() );
		if ( ! empty( $stored[ $provider_id ] ) ) {
			$key = self::decrypt( (string) $stored[ $provider_id ] );
			return null === $key ? self::found( '', 'unreadable', '' ) : self::found( $key, 'stored', '' );
		}

		return self::found( '', 'none', '' );
	}

	private static function found( string $key, string $source, string $detail ): array {
		return array(
			'key'    => $key,
			'source' => $source,
			'detail' => $detail,
			'masked' => '' === $key ? '' : str_repeat( '•', 8 ) . substr( $key, -4 ),
		);
	}

	/** A value from an environment variable, else a constant. */
	private static function env_or_constant( string $env_name, string $constant_name ): array {
		if ( '' !== $env_name ) {
			$env = getenv( $env_name );
			if ( is_string( $env ) && '' !== $env ) {
				return array(
					'key'    => $env,
					'source' => 'env',
				);
			}
		}
		if ( '' !== $constant_name && defined( $constant_name ) && is_string( constant( $constant_name ) ) && '' !== constant( $constant_name ) ) {
			return array(
				'key'    => (string) constant( $constant_name ),
				'source' => 'constant',
			);
		}
		return array(
			'key'    => '',
			'source' => '',
		);
	}

	/**
	 * The key saved on Settings → Connectors for a provider, or "".
	 *
	 * @param string $provider_id Provider.
	 * @param array  $connector   From connector().
	 */
	private static function saved_connector_key( string $provider_id, array $connector ): string {
		// A connector this plugin registered keeps its key in an option of its own.
		if ( self::CONNECTOR_TYPE === ( $connector['type'] ?? '' ) ) {
			$setting = (string) ( $connector['authentication']['setting_name'] ?? '' );
			return str_starts_with( $setting, 'connectors_' . self::CONNECTOR_TYPE . '_' ) ? (string) get_option( $setting, '' ) : '';
		}

		// WordPress's own AI providers: WordPress hands their keys to its AI
		// Client, so ask the AI Client rather than reading WordPress's option.
		$registry = self::ai_client_registry( $provider_id );
		if ( null === $registry ) {
			return '';
		}
		try {
			$auth = $registry->getProviderRequestAuthentication( Embeddings::providers()[ $provider_id ]['connector']['id'] );
		} catch ( \Throwable $e ) {
			return '';
		}
		return $auth instanceof \WordPress\AiClient\Providers\Http\DTO\ApiKeyRequestAuthentication ? $auth->getApiKey() : '';
	}

	/**
	 * WordPress's AI Client registry, when it knows this provider (it does once
	 * the provider's plugin is installed), else null.
	 *
	 * @param string $provider_id Provider.
	 * @return \WordPress\AiClient\Providers\ProviderRegistry|null
	 */
	private static function ai_client_registry( string $provider_id ) {
		$id = Embeddings::providers()[ $provider_id ]['connector']['id'] ?? '';
		if ( '' === $id || ! class_exists( \WordPress\AiClient\AiClient::class ) ) {
			return null;
		}
		try {
			$registry = \WordPress\AiClient\AiClient::defaultRegistry();
			return $registry->hasProvider( $id ) ? $registry : null;
		} catch ( \Throwable $e ) {
			return null;
		}
	}

	/**
	 * Would a key saved on Settings → Connectors be used for this provider?
	 * Always for the connectors this plugin adds; for WordPress's own AI
	 * providers, once the provider's plugin is installed.
	 *
	 * @param string $provider_id Provider.
	 */
	public static function uses_connector_key( string $provider_id ): bool {
		$connector = self::connector( $provider_id );
		if ( ! $connector ) {
			return false;
		}
		return self::CONNECTOR_TYPE === ( $connector['type'] ?? '' ) || null !== self::ai_client_registry( $provider_id );
	}

	/** The WordPress connector for a provider, or null (WordPress before 7.0, or no connector). */
	public static function connector( string $provider_id ): ?array {
		$id = Embeddings::providers()[ $provider_id ]['connector']['id'] ?? '';
		// Both functions arrived in WordPress 7.0: check each one by name.
		if ( '' === $id || ! function_exists( 'wp_is_connector_registered' ) || ! function_exists( 'wp_get_connector' ) ) {
			return null;
		}
		if ( ! wp_is_connector_registered( $id ) ) {
			return null;
		}
		$connector = wp_get_connector( $id );
		return is_array( $connector ) && 'api_key' === ( $connector['authentication']['method'] ?? '' ) ? $connector : null;
	}

	/**
	 * Add Settings → Connectors entries for providers WordPress doesn't know
	 * (Mistral, Voyage, Jina, Cloudflare). Skipped for any already registered,
	 * e.g. by a provider plugin, so the admin never sees two.
	 *
	 * @param \WP_Connector_Registry $registry Registry.
	 */
	public static function register_connectors( $registry ): void {
		foreach ( Embeddings::providers() as $provider ) {
			$connector = $provider['connector'] ?? null;
			if ( empty( $connector['name'] ) || $registry->is_registered( $connector['id'] ) ) {
				continue;
			}
			$authentication = array(
				'method'        => 'api_key',
				'setting_name'  => 'connectors_' . self::CONNECTOR_TYPE . '_' . str_replace( '-', '_', $connector['id'] ) . '_api_key',
				'constant_name' => $connector['env'],
				'env_var_name'  => $connector['env'],
			);
			if ( ! empty( $connector['credentials_url'] ) ) {
				$authentication['credentials_url'] = $connector['credentials_url'];
			}
			$registry->register(
				$connector['id'],
				array(
					'name'           => $connector['name'],
					'description'    => __( 'Embeddings for semantic search (Accessible to Agents).', 'dtd-accessible-to-agents' ),
					'type'           => self::CONNECTOR_TYPE,
					'plugin'         => array( 'file' => plugin_basename( ACCESSIBLE_TO_AGENTS_FILE ) ),
					'authentication' => $authentication,
				)
			);
		}
	}

	// ------------------------------------------------------------------
	// Storing a key (encrypted).
	// ------------------------------------------------------------------

	/**
	 * Handle the API key box from the settings form: a new key replaces the
	 * stored one, "remove" deletes it, an empty box leaves it alone.
	 *
	 * @param string $provider_id Provider the key is for.
	 * @param mixed  $submitted   [ 'value' => string, 'remove' => '1' ].
	 */
	public static function save_from_form( string $provider_id, $submitted ): void {
		$submitted = (array) $submitted;
		if ( ! empty( $submitted['remove'] ) ) {
			self::delete( $provider_id );
			return;
		}
		$key = trim( sanitize_text_field( (string) ( $submitted['value'] ?? '' ) ) );
		if ( '' !== $key ) {
			self::save( $provider_id, $key );
		}
	}

	public static function save( string $provider_id, string $key ): void {
		$stored                 = (array) get_option( self::OPTION, array() );
		$stored[ $provider_id ] = self::encrypt( $key );
		update_option( self::OPTION, $stored, false );
	}

	public static function delete( string $provider_id ): void {
		$stored = (array) get_option( self::OPTION, array() );
		unset( $stored[ $provider_id ] );
		update_option( self::OPTION, $stored, false );
	}

	/**
	 * Can stored keys be protected? Only when the encryption key comes from
	 * wp-config.php: without security keys there, WordPress keeps generated
	 * ones in the database, next to what they'd be protecting.
	 */
	public static function can_protect(): bool {
		if ( defined( self::ENCRYPTION_KEY_NAME ) && strlen( (string) constant( self::ENCRYPTION_KEY_NAME ) ) >= 32 ) {
			return true;
		}
		return defined( 'LOGGED_IN_KEY' ) && defined( 'LOGGED_IN_SALT' )
			&& strlen( LOGGED_IN_KEY . LOGGED_IN_SALT ) >= 32
			&& ! str_contains( LOGGED_IN_KEY . LOGGED_IN_SALT, self::SAMPLE_PHRASE );
	}

	/** Encrypt a value for storage. */
	public static function encrypt( string $plain ): string {
		$nonce = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
		return self::FORMAT . base64_encode( $nonce . sodium_crypto_secretbox( $plain, $nonce, self::encryption_key() ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Storing binary ciphertext.
	}

	/** Decrypt a stored value. Null when it can't be read (security keys changed, or tampered with). */
	public static function decrypt( string $stored ): ?string {
		if ( ! str_starts_with( $stored, self::FORMAT ) ) {
			return null;
		}
		$raw = base64_decode( substr( $stored, strlen( self::FORMAT ) ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Reading binary ciphertext.
		if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) {
			return null;
		}
		$plain = sodium_crypto_secretbox_open(
			substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ),
			self::encryption_key()
		);
		return false === $plain ? null : $plain;
	}

	/** 32-byte key, derived from ACCESSIBLE_TO_AGENTS_ENCRYPTION_KEY or the logged-in security key and salt. */
	private static function encryption_key(): string {
		$material = defined( self::ENCRYPTION_KEY_NAME ) ? (string) constant( self::ENCRYPTION_KEY_NAME ) : wp_salt( 'logged_in' );
		return sodium_crypto_generichash( 'accessible-to-agents-secrets|' . $material, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES );
	}
}
