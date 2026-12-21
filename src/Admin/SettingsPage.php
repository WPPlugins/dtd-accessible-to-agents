<?php
/**
 * Accessible to Agents → Settings: one page, five tabs, plus preset buttons.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Admin;

use AccessibleToAgents\Policy\Bots;
use AccessibleToAgents\Settings\Presets;
use AccessibleToAgents\Settings\Schema;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class SettingsPage {

	public const SLUG = 'accessible-to-agents';

	/** Hook suffix of the settings page, set when the menu is added. */
	private string $hook = '';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		// WordPress refuses the old Settings URL before admin_init runs, but fires this first.
		add_action( 'admin_page_access_denied', array( self::class, 'redirect_old_url' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_post_accessible_to_agents_apply_preset', array( $this, 'handle_preset' ) );
		add_action( 'admin_notices', array( $this, 'first_run_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( ACCESSIBLE_TO_AGENTS_FILE ), array( $this, 'action_links' ) );
		add_filter( 'plugin_row_meta', array( $this, 'donate_row_link' ), 10, 2 );
	}

	/** "Settings" under the plugin's own menu (the menu itself is added by Insights\Dashboard). */
	public function add_menu(): void {
		$this->hook = (string) add_submenu_page(
			\AccessibleToAgents\Insights\Dashboard::SLUG,
			__( 'Accessible to Agents', 'dtd-accessible-to-agents' ),
			__( 'Settings', 'dtd-accessible-to-agents' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render' )
		);
	}

	public static function url( string $tab = 'content' ): string {
		return admin_url( 'admin.php?page=' . self::SLUG . '&tab=' . $tab );
	}

	/** Settings used to live under Settings: send old links and bookmarks to the new place. */
	public static function redirect_old_url(): void {
		global $pagenow;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Redirect only.
		if ( 'options-general.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) {
			$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'content';
			wp_safe_redirect( self::url( $tab ) );
			exit;
		}
		// phpcs:enable
	}

	/**
	 * "Donate" in the plugin's row on the Plugins screen (next to "View details").
	 *
	 * @param string[] $links Row links.
	 * @param string   $file  Plugin file the row is for.
	 */
	public function donate_row_link( array $links, string $file ): array {
		if ( plugin_basename( ACCESSIBLE_TO_AGENTS_FILE ) === $file && '' !== ACCESSIBLE_TO_AGENTS_DONATE_URL ) {
			$links[] = sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( ACCESSIBLE_TO_AGENTS_DONATE_URL ), esc_html__( 'Donate', 'dtd-accessible-to-agents' ) );
		}
		return $links;
	}

	public function action_links( array $links ): array {
		array_unshift( $links, '<a href="' . esc_url( self::url() ) . '">' . esc_html__( 'Settings', 'dtd-accessible-to-agents' ) . '</a>' );
		return $links;
	}

	public function enqueue( string $hook ): void {
		if ( $this->hook !== $hook ) {
			return;
		}
		wp_enqueue_style( 'accessible-to-agents-admin', ACCESSIBLE_TO_AGENTS_URL . 'assets/admin.css', array(), ACCESSIBLE_TO_AGENTS_VERSION );
		wp_enqueue_script( 'accessible-to-agents-admin', ACCESSIBLE_TO_AGENTS_URL . 'assets/admin.js', array(), ACCESSIBLE_TO_AGENTS_VERSION, true );
	}

	/** Shown once after activation, pointing at the presets. */
	public function first_run_notice(): void {
		if ( ! current_user_can( 'manage_options' ) || ! get_transient( 'accessible_to_agents_activated' ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( $screen && $this->hook === $screen->id ) {
			delete_transient( 'accessible_to_agents_activated' );
			return;
		}
		printf(
			'<div class="notice notice-info is-dismissible"><p>%s <a href="%s">%s</a></p></div>',
			esc_html__( 'Accessible to Agents is running with the Recommended preset.', 'dtd-accessible-to-agents' ),
			esc_url( self::url() ),
			esc_html__( 'Review settings or choose another preset', 'dtd-accessible-to-agents' )
		);
	}

	/** Handle the preset buttons. */
	public function handle_preset(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'dtd-accessible-to-agents' ), 403 );
		}
		check_admin_referer( 'accessible_to_agents_apply_preset' );

		$preset = isset( $_POST['preset'] ) ? sanitize_key( wp_unslash( $_POST['preset'] ) ) : '';
		if ( array_key_exists( $preset, Presets::labels() ) ) {
			Settings::update( Presets::apply( $preset, Settings::all() ) );
		}

		wp_safe_redirect( add_query_arg( 'preset-applied', $preset, self::url( $this->current_tab() ) ) );
		exit;
	}

	private function current_tab(): string {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$tab = isset( $_REQUEST['tab'] ) ? sanitize_key( wp_unslash( $_REQUEST['tab'] ) ) : 'content';
		return array_key_exists( $tab, Schema::tabs() ) ? $tab : 'content';
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$tab      = $this->current_tab();
		$settings = Settings::all();
		?>
		<div class="wrap accessible-to-agents-settings">
			<h1><?php esc_html_e( 'Accessible to Agents', 'dtd-accessible-to-agents' ); ?></h1>

			<?php
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display-only flag after redirect.
			if ( ! empty( $_GET['preset-applied'] ) ) :
				?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Preset applied.', 'dtd-accessible-to-agents' ); ?></p></div>
			<?php endif; ?>

			<?php $this->render_presets( $settings['preset'] ); ?>

			<nav class="nav-tab-wrapper">
				<?php foreach ( Schema::tabs() as $key => $label ) : ?>
					<a href="<?php echo esc_url( self::url( $key ) ); ?>" class="nav-tab <?php echo $key === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html( $label ); ?></a>
				<?php endforeach; ?>
			</nav>

			<?php
			/**
			 * Fires above a settings tab's form, e.g. to add links or status info.
			 *
			 * @param string $tab Current tab.
			 */
			do_action( 'accessible_to_agents_settings_tab_before', $tab );
			?>

			<form method="post" action="options.php">
				<?php settings_fields( 'accessible_to_agents' ); ?>
				<?php // Tells Settings::sanitize() which tab's fields were submitted. ?>
				<input type="hidden" name="<?php echo esc_attr( Settings::OPTION ); ?>[_tab]" value="<?php echo esc_attr( $tab ); ?>">

				<table class="form-table" role="presentation">
					<?php
					foreach ( Schema::fields() as $key => $field ) {
						if ( $field['tab'] === $tab ) {
							$this->render_row( $key, $field, $settings );
						}
					}
					?>
				</table>

				<?php submit_button(); ?>
			</form>

			<?php if ( '' !== ACCESSIBLE_TO_AGENTS_DONATE_URL ) : ?>
				<p class="description">
					<?php
					printf(
						/* translators: %s: link to the donation page */
						esc_html__( 'Accessible to Agents is free, and every feature stays free. If it helps you, you can %s.', 'dtd-accessible-to-agents' ),
						'<a href="' . esc_url( ACCESSIBLE_TO_AGENTS_DONATE_URL ) . '" target="_blank" rel="noopener">' . esc_html__( 'support its development on Ko-fi', 'dtd-accessible-to-agents' ) . '</a>'
					);
					?>
				</p>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_presets( string $current ): void {
		?>
		<div class="accessible-to-agents-presets">
			<h2><?php esc_html_e( 'Preset', 'dtd-accessible-to-agents' ); ?></h2>
			<p>
				<?php
				if ( 'custom' === $current ) {
					esc_html_e( 'You are using custom settings.', 'dtd-accessible-to-agents' );
				} else {
					/* translators: %s: preset name */
					printf( esc_html__( 'Current preset: %s', 'dtd-accessible-to-agents' ), '<strong>' . esc_html( Presets::labels()[ $current ] ?? $current ) . '</strong>' );
				}
				?>
			</p>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="accessible-to-agents-preset-buttons">
				<input type="hidden" name="action" value="accessible_to_agents_apply_preset">
				<input type="hidden" name="tab" value="<?php echo esc_attr( $this->current_tab() ); ?>">
				<?php wp_nonce_field( 'accessible_to_agents_apply_preset' ); ?>
				<?php foreach ( Presets::labels() as $name => $label ) : ?>
					<button type="submit" name="preset" value="<?php echo esc_attr( $name ); ?>" class="button <?php echo $name === $current ? 'button-primary' : ''; ?>" title="<?php echo esc_attr( Presets::descriptions()[ $name ] ); ?>">
						<?php echo esc_html( $label ); ?>
					</button>
				<?php endforeach; ?>
			</form>
			<p class="description"><?php esc_html_e( 'Presets only switch features on or off. Your post types, pages and business details are kept.', 'dtd-accessible-to-agents' ); ?></p>
		</div>
		<?php
	}

	/**
	 * One table row for a field.
	 *
	 * @param string $key      Setting key.
	 * @param array  $field    Field definition.
	 * @param array  $settings Current settings.
	 */
	private function render_row( string $key, array $field, array $settings ): void {
		$name  = Settings::OPTION . '[' . $key . ']';
		$value = $settings[ $key ] ?? ''; // Some fields (the API key) aren't stored in the settings.
		$id    = 'accessible-to-agents-' . $key;
		// Rows that only apply to some choices (e.g. provider fields) are shown and hidden by admin.js.
		$show_if = empty( $field['show_if'] ) ? '' : ' data-show-if="' . esc_attr( (string) wp_json_encode( $field['show_if'] ) ) . '"';
		?>
		<tr<?php echo $show_if; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped above. ?>>
			<th scope="row"><label for="<?php echo esc_attr( $id ); ?>"><?php echo esc_html( $field['label'] ); ?></label></th>
			<td>
				<?php
				switch ( $field['type'] ) {
					case 'toggle':
						$this->field_toggle( $id, $name, (bool) $value, $field );
						break;
					case 'post_types':
						$this->field_post_types( $name, (array) $value );
						break;
					case 'posts':
						$this->field_posts( $id, $name, (array) $value, (array) $settings['post_types'] );
						break;
					case 'terms':
						$this->field_terms( $name, (array) $value );
						break;
					case 'select':
						$this->field_select( $id, $name, (string) $value, $field['options'] );
						break;
					case 'bot_rules':
						$this->field_bot_rules( $name, $settings );
						break;
					case 'signals':
						$this->field_signals( $name, (array) $value );
						break;
					case 'textarea':
						printf( '<textarea id="%s" name="%s" rows="4" class="large-text">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( $value ) );
						break;
					case 'text':
					case 'url':
						printf( '<input type="%s" id="%s" name="%s" value="%s" class="regular-text">', 'url' === $field['type'] ? 'url' : 'text', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
						break;
					case 'secret':
						$this->field_secret( $id, $name, (string) $settings['embedding_provider'] );
						break;
					case 'selector':
						printf( '<input type="text" id="%s" name="%s" value="%s" class="regular-text code">', esc_attr( $id ), esc_attr( $name ), esc_attr( $value ) );
						break;
					case 'number':
						printf( '<input type="number" id="%s" name="%s" value="%d" min="%d" max="%d" class="small-text">', esc_attr( $id ), esc_attr( $name ), (int) $value, (int) $field['min'], (int) $field['max'] );
						break;
					case 'business':
						$this->field_business( $name, (array) $value );
						break;
				}

				if ( ! empty( $field['description'] ) && 'toggle' !== $field['type'] ) {
					echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
				}
				?>
			</td>
		</tr>
		<?php
	}

	/**
	 * The API key box. Never shows a saved key, only where the key comes from
	 * and its last four characters (see Search\Credentials for the lookup order).
	 */
	private function field_secret( string $id, string $name, string $provider ): void {
		$status     = \AccessibleToAgents\Search\Credentials::status( $provider );
		$connectors = admin_url( 'options-connectors.php' );

		switch ( $status['source'] ) {
			case 'env':
			case 'constant':
				/* translators: 1: masked key, 2: constant / variable name */
				printf( '<p>' . esc_html__( 'Using %1$s from %2$s (set outside the database).', 'dtd-accessible-to-agents' ) . '</p>', '<code>' . esc_html( $status['masked'] ) . '</code>', '<code>' . esc_html( $status['detail'] ) . '</code>' );
				return;
			case 'connector':
				/* translators: 1: masked key, 2: connector name */
				printf( '<p>' . esc_html__( 'Using %1$s from the %2$s connector.', 'dtd-accessible-to-agents' ) . ' <a href="%3$s">%4$s</a></p>', '<code>' . esc_html( $status['masked'] ) . '</code>', esc_html( $status['detail'] ), esc_url( $connectors ), esc_html__( 'Manage in Settings → Connectors', 'dtd-accessible-to-agents' ) );
				return;
		}

		printf(
			'<input type="password" id="%s" name="%s[value]" value="" class="regular-text" autocomplete="new-password" placeholder="%s">',
			esc_attr( $id ),
			esc_attr( $name ),
			esc_attr( 'stored' === $status['source'] ? __( 'Saved (enter a new key to replace it)', 'dtd-accessible-to-agents' ) : '' )
		);
		if ( 'stored' === $status['source'] ) {
			printf( ' <code>%s</code> <label><input type="checkbox" name="%s[remove]" value="1"> %s</label>', esc_html( $status['masked'] ), esc_attr( $name ), esc_html__( 'Remove saved key', 'dtd-accessible-to-agents' ) );
		}
		if ( 'unreadable' === $status['source'] ) {
			echo '<p class="notice notice-warning inline">' . esc_html__( 'The saved key can no longer be decrypted, usually because the security keys in wp-config.php changed. Please enter it again.', 'dtd-accessible-to-agents' ) . '</p>';
		}
		if ( ! \AccessibleToAgents\Search\Credentials::can_protect() ) {
			echo '<p class="notice notice-warning inline">' . esc_html__( 'Your wp-config.php has no security keys, so a key saved here can\'t be protected from database leaks. Add security keys to wp-config.php, or set the key as described below.', 'dtd-accessible-to-agents' ) . '</p>';
		}

		echo '<p class="description">' . esc_html__( 'Saved encrypted (only readable with your wp-config.php security keys) and never shown again. Shown for the provider you last saved: save after switching provider.', 'dtd-accessible-to-agents' ) . '</p>';
		echo '<p class="description">';
		if ( \AccessibleToAgents\Search\Credentials::uses_connector_key( $provider ) ) {
			/* translators: %s: link to Settings → Connectors */
			printf( esc_html__( 'Or add it once in %s to share it with other plugins.', 'dtd-accessible-to-agents' ) . ' ', '<a href="' . esc_url( $connectors ) . '">' . esc_html__( 'Settings → Connectors', 'dtd-accessible-to-agents' ) . '</a>' );
		}
		/* translators: %s: constant name */
		printf( esc_html__( 'Or keep it out of the database entirely: define %s in wp-config.php or as an environment variable.', 'dtd-accessible-to-agents' ), '<code>' . esc_html( \AccessibleToAgents\Search\Credentials::OVERRIDE_NAME ) . '</code>' );
		echo '</p>';
	}

	private function field_toggle( string $id, string $name, bool $checked, array $field ): void {
		$warning = $field['warning_off'] ?? '';
		printf(
			'<label><input type="checkbox" id="%s" name="%s" value="1" %s %s> %s</label>',
			esc_attr( $id ),
			esc_attr( $name ),
			checked( $checked, true, false ),
			$warning ? 'data-warning-off="' . esc_attr( $id ) . '-warning"' : '',
			esc_html( $field['description'] ?? '' )
		);
		if ( $warning ) {
			printf(
				'<div id="%s-warning" class="notice notice-warning inline accessible-to-agents-warning" %s><p>%s</p></div>',
				esc_attr( $id ),
				$checked ? 'hidden' : '',
				esc_html( $warning )
			);
		}
	}

	private function field_post_types( string $name, array $selected ): void {
		foreach ( Schema::available_post_types() as $type ) {
			printf(
				'<label class="accessible-to-agents-check"><input type="checkbox" name="%s[]" value="%s" %s> %s <code>%s</code></label>',
				esc_attr( $name ),
				esc_attr( $type->name ),
				checked( in_array( $type->name, $selected, true ), true, false ),
				esc_html( $type->labels->name ),
				esc_html( $type->name )
			);
		}
	}

	private function field_posts( string $id, string $name, array $selected, array $post_types ): void {
		$posts = get_posts(
			array(
				'post_type'      => $post_types ? $post_types : array( 'page' ),
				'post_status'    => 'publish',
				'posts_per_page' => 300,
				'orderby'        => array(
					'post_type' => 'ASC',
					'title'     => 'ASC',
				),
			)
		);
		printf( '<select id="%s" name="%s[]" multiple size="8" class="accessible-to-agents-multiselect">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $posts as $post ) {
			printf(
				'<option value="%d" %s>%s (%s)</option>',
				(int) $post->ID,
				selected( in_array( $post->ID, $selected, true ), true, false ),
				esc_html( get_the_title( $post ) ? get_the_title( $post ) : __( '(no title)', 'dtd-accessible-to-agents' ) ),
				esc_html( $post->post_type )
			);
		}
		echo '</select>';
	}

	private function field_terms( string $name, array $selected ): void {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
			)
		);
		if ( is_wp_error( $terms ) || ! $terms ) {
			echo '<p>' . esc_html__( 'No categories found.', 'dtd-accessible-to-agents' ) . '</p>';
			return;
		}
		foreach ( $terms as $term ) {
			printf(
				'<label class="accessible-to-agents-check"><input type="checkbox" name="%s[]" value="%d" %s> %s</label>',
				esc_attr( $name ),
				(int) $term->term_id,
				checked( in_array( $term->term_id, $selected, true ), true, false ),
				esc_html( $term->name )
			);
		}
	}

	private function field_select( string $id, string $name, string $value, array $options ): void {
		printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
		foreach ( $options as $option => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $option ), selected( $value, $option, false ), esc_html( $label ) );
		}
		echo '</select>';
	}

	/** Per-bot allow / block table, grouped by category. */
	private function field_bot_rules( string $name, array $settings ): void {
		$is_custom = 'custom' === $settings['crawler_preset'];
		echo '<p class="description">' . esc_html__( 'Changing a bot switches the policy to Custom.', 'dtd-accessible-to-agents' ) . '</p>';
		echo '<table class="widefat striped accessible-to-agents-bots"><thead><tr>';
		echo '<th>' . esc_html__( 'Bot', 'dtd-accessible-to-agents' ) . '</th><th>' . esc_html__( 'Operator', 'dtd-accessible-to-agents' ) . '</th><th>' . esc_html__( 'Rule', 'dtd-accessible-to-agents' ) . '</th>';
		echo '</tr></thead>';

		foreach ( Bots::categories() as $category => $label ) {
			echo '<tbody><tr class="accessible-to-agents-bot-group"><th colspan="3">' . esc_html( $label ) . '</th></tr>';
			foreach ( Bots::all() as $bot_id => $bot ) {
				if ( $bot['category'] !== $category ) {
					continue;
				}
				$rule = Bots::rule( $bot_id, $settings );
				printf(
					'<tr><td><code>%s</code></td><td>%s</td><td><select name="%s[%s]" data-bot-rule %s><option value="allow" %s>%s</option><option value="block" %s>%s</option></select></td></tr>',
					esc_html( $bot['token'] ),
					esc_html( $bot['operator'] ),
					esc_attr( $name ),
					esc_attr( $bot_id ),
					$is_custom ? '' : 'data-locked',
					selected( $rule, 'allow', false ),
					esc_html__( 'Allow', 'dtd-accessible-to-agents' ),
					selected( $rule, 'block', false ),
					esc_html__( 'Block', 'dtd-accessible-to-agents' )
				);
			}
			echo '</tbody>';
		}
		echo '</table>';
	}

	private function field_signals( string $name, array $value ): void {
		$labels = array(
			'search'   => __( 'search – show in search results', 'dtd-accessible-to-agents' ),
			'ai_input' => __( 'ai-input – use to answer questions (RAG, grounding)', 'dtd-accessible-to-agents' ),
			'ai_train' => __( 'ai-train – use to train AI models', 'dtd-accessible-to-agents' ),
		);
		foreach ( $labels as $key => $label ) {
			printf(
				'<label class="accessible-to-agents-check"><input type="checkbox" name="%s[%s]" value="1" %s> %s</label>',
				esc_attr( $name ),
				esc_attr( $key ),
				checked( ! empty( $value[ $key ] ), true, false ),
				esc_html( $label )
			);
		}
	}

	private function field_business( string $name, array $value ): void {
		$text_fields = array(
			'name'  => __( 'Name', 'dtd-accessible-to-agents' ),
			'phone' => __( 'Phone', 'dtd-accessible-to-agents' ),
			'email' => __( 'Email', 'dtd-accessible-to-agents' ),
		);
		$textareas   = array(
			'description'   => __( 'Description', 'dtd-accessible-to-agents' ),
			'address'       => __( 'Address', 'dtd-accessible-to-agents' ),
			'opening_hours' => __( 'Opening hours (one per line, e.g. "Mo-Fr 09:00-17:00")', 'dtd-accessible-to-agents' ),
			'same_as'       => __( 'Profiles / social links (one URL per line)', 'dtd-accessible-to-agents' ),
		);

		echo '<div class="accessible-to-agents-business">';

		echo '<p><label>' . esc_html__( 'Type', 'dtd-accessible-to-agents' ) . '<br>';
		printf( '<select name="%s[type]">', esc_attr( $name ) );
		foreach ( Schema::business_types() as $type => $label ) {
			printf( '<option value="%s" %s>%s</option>', esc_attr( $type ), selected( $value['type'] ?? '', $type, false ), esc_html( $label ) );
		}
		echo '</select></label></p>';

		foreach ( $text_fields as $key => $label ) {
			printf(
				'<p><label>%s<br><input type="text" name="%s[%s]" value="%s" class="regular-text"></label></p>',
				esc_html( $label ),
				esc_attr( $name ),
				esc_attr( $key ),
				esc_attr( $value[ $key ] ?? '' )
			);
		}
		foreach ( $textareas as $key => $label ) {
			printf(
				'<p><label>%s<br><textarea name="%s[%s]" rows="3" class="large-text">%s</textarea></label></p>',
				esc_html( $label ),
				esc_attr( $name ),
				esc_attr( $key ),
				esc_textarea( $value[ $key ] ?? '' )
			);
		}
		echo '</div>';
	}
}
