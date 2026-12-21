<?php
/**
 * Accessible to Agents → Insights page, plus a small widget on the main dashboard.
 *
 * Charts are drawn by Charts (HTML/CSS, no library). Each has a
 * "Show as table" twin and keyboard-reachable tooltips (assets/insights.js).
 *
 * Tabs: Overview (this plugin's reports), then one per add-on. An add-on adds
 * its tab with the accessible_to_agents_insights_tabs filter; until it is
 * active, its tab describes it instead (see Addons).
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

use AccessibleToAgents\Admin\SettingsPage;
use AccessibleToAgents\Policy\Bots;
use AccessibleToAgents\Settings\Settings;

defined( 'ABSPATH' ) || exit;

final class Dashboard {

	public const SLUG = 'accessible-to-agents-insights';

	/** Allowed report ranges in days. */
	private const RANGES = array( 7, 30, 90 );

	/** Hook suffix of the Insights page, set when the menu is added. */
	private string $hook = '';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_page' ), 9 ); // Before SettingsPage adds its submenu.
		add_action( 'admin_init', array( self::class, 'redirect_old_url' ) );
		add_action( 'wp_dashboard_setup', array( $this, 'add_widget' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'accessible_to_agents_settings_tab_before', array( $this, 'settings_link' ) );
	}

	/**
	 * Address of the page.
	 *
	 * @param int    $days Report period.
	 * @param string $tab  Tab ("overview" or an add-on's).
	 */
	public static function url( int $days = 30, string $tab = 'overview' ): string {
		$args = array(
			'page'  => self::SLUG,
			'range' => $days,
		);
		if ( 'overview' !== $tab ) {
			$args['tab'] = $tab;
		}
		return add_query_arg( $args, admin_url( 'admin.php' ) );
	}

	/**
	 * The page's tabs: [ id => [ label, render (callable taking $days) or offer (true) ] ].
	 * Known add-ons come first, in their own order, whether active or not.
	 */
	private static function tabs(): array {
		/**
		 * Add-on tabs on the Insights page.
		 *
		 *     add_filter( 'accessible_to_agents_insights_tabs', function ( $tabs ) {
		 *         $tabs['bookings'] = array(
		 *             'label'  => 'Bookings',
		 *             'render' => function ( $days ) { echo Charts::panels( ... ); },
		 *         );
		 *         return $tabs;
		 *     } );
		 *
		 * @param array $tabs Tabs: id => [ label, render ].
		 */
		$added = (array) apply_filters( 'accessible_to_agents_insights_tabs', array() );
		$added = array_filter(
			$added,
			static fn( $tab, $id ) => 'overview' !== $id && isset( $tab['label'], $tab['render'] ) && is_callable( $tab['render'] ),
			ARRAY_FILTER_USE_BOTH
		);

		$tabs = array( 'overview' => array( 'label' => __( 'Overview', 'dtd-accessible-to-agents' ) ) );
		foreach ( Addons::all() as $id => $addon ) {
			if ( isset( $added[ $id ] ) ) {
				$tabs[ $id ] = $added[ $id ];
				unset( $added[ $id ] );
			} elseif ( ! empty( $addon['relevant'] ) ) {
				$tabs[ $id ] = array(
					'label' => $addon['tab'],
					'offer' => true,
				);
			}
		}
		return $tabs + $added;
	}

	/**
	 * The plugin's own top-level menu: "Accessible to Agents", with Insights
	 * (this page, the landing page) and Settings (added by SettingsPage).
	 */
	public function add_page(): void {
		/**
		 * The name of the plugin's menu in wp-admin, e.g. for agencies that
		 * rename it on client sites.
		 *
		 * @param string $title Menu name.
		 */
		$menu_title = (string) apply_filters( 'accessible_to_agents_menu_title', __( 'Accessible to Agents', 'dtd-accessible-to-agents' ) );

		$this->hook = (string) add_menu_page(
			__( 'AI Insights', 'dtd-accessible-to-agents' ),
			'' !== $menu_title ? $menu_title : __( 'Accessible to Agents', 'dtd-accessible-to-agents' ),
			'manage_options',
			self::SLUG,
			array( $this, 'render_page' ),
			self::menu_icon(),
			81 // Just below Settings.
		);
		// Name the first submenu item "Insights" rather than repeating the menu name.
		add_submenu_page( self::SLUG, __( 'AI Insights', 'dtd-accessible-to-agents' ), __( 'Insights', 'dtd-accessible-to-agents' ), 'manage_options', self::SLUG, array( $this, 'render_page' ) );
	}

	/**
	 * The menu icon as a data URI. A single-colour SVG drawn with fills, so
	 * WordPress recolours it to match the admin colour scheme, like Dashicons.
	 */
	private static function menu_icon(): string {
		$svg = (string) file_get_contents( ACCESSIBLE_TO_AGENTS_DIR . 'assets/menu-icon.svg' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local file.
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Required format for menu icons.
	}

	/** The page used to live under Dashboard: send old links and bookmarks to the new place. */
	public static function redirect_old_url(): void {
		global $pagenow;
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Redirect only.
		if ( 'index.php' === $pagenow && isset( $_GET['page'] ) && self::SLUG === $_GET['page'] ) {
			wp_safe_redirect( self::url() );
			exit;
		}
	}

	public function enqueue( string $hook ): void {
		if ( $this->hook === $hook || 'index.php' === $hook ) {
			wp_enqueue_style( 'accessible-to-agents-admin', ACCESSIBLE_TO_AGENTS_URL . 'assets/admin.css', array(), ACCESSIBLE_TO_AGENTS_VERSION );
			wp_enqueue_script( 'accessible-to-agents-insights', ACCESSIBLE_TO_AGENTS_URL . 'assets/insights.js', array(), ACCESSIBLE_TO_AGENTS_VERSION, array( 'in_footer' => true ) );
		}
	}

	/** Link from the Insights settings tab to the reports. */
	public function settings_link( string $tab ): void {
		if ( 'insights' === $tab ) {
			printf( '<p><a class="button" href="%s">%s</a></p>', esc_url( self::url() ), esc_html__( 'View AI Insights', 'dtd-accessible-to-agents' ) );
		}
	}

	public function add_widget(): void {
		if ( current_user_can( 'manage_options' ) ) {
			wp_add_dashboard_widget( 'accessible_to_agents_insights', __( 'AI agents – last 7 days', 'dtd-accessible-to-agents' ), array( $this, 'render_widget' ) );
		}
	}

	/** Category labels, including the non-bot ones used in the stats table. */
	private static function category_label( string $category ): string {
		$labels = Bots::categories() + array(
			'agent'    => __( 'Other agent', 'dtd-accessible-to-agents' ),
			'referral' => __( 'Referral', 'dtd-accessible-to-agents' ),
		);
		return $labels[ $category ] ?? $category;
	}

	// ------------------------------------------------------------------
	// Widget
	// ------------------------------------------------------------------

	public function render_widget(): void {
		$compare = Stats::has_previous_period( 7 );
		$now     = Stats::summary( 7 );
		$then    = $compare ? Stats::summary( 7, true ) : null;

		echo '<div class="ata-charts">';
		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Charts escapes everything it outputs.
		echo Charts::tiles(
			array(
				array(
					'label'    => __( 'Agent requests', 'dtd-accessible-to-agents' ),
					'value'    => $now['requests'],
					'previous' => $then['requests'] ?? null,
					'trend'    => array_map( 'array_sum', Stats::requests_by_day_and_category( 7 ) ),
				),
				array(
					'label'    => __( 'Visitors from AI', 'dtd-accessible-to-agents' ),
					'value'    => $now['referrals'],
					'previous' => $then['referrals'] ?? null,
					'trend'    => Stats::referrals_by_day( 7 ),
				),
			)
		);
		echo Charts::ranked(
			__( 'Top agents', 'dtd-accessible-to-agents' ),
			self::agent_rows( Stats::top_agents( 7, 5 ) ),
			array( 'empty' => __( 'No agent visits recorded yet.', 'dtd-accessible-to-agents' ) )
		);
		// phpcs:enable
		echo '</div>';

		printf( '<p><a href="%s">%s</a></p>', esc_url( self::url( 7 ) ), esc_html__( 'View all AI Insights', 'dtd-accessible-to-agents' ) );
	}

	// ------------------------------------------------------------------
	// Full page
	// ------------------------------------------------------------------

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only range switch.
		$days = isset( $_GET['range'] ) ? absint( $_GET['range'] ) : 30;
		$days = in_array( $days, self::RANGES, true ) ? $days : 30;
		$tabs = self::tabs();
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab switch.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview';
		$tab = isset( $tabs[ $tab ] ) ? $tab : 'overview';
		?>
		<div class="wrap ata-charts">
			<h1><?php esc_html_e( 'AI Insights', 'dtd-accessible-to-agents' ); ?></h1>

			<nav class="nav-tab-wrapper">
				<?php foreach ( $tabs as $id => $item ) : ?>
					<a href="<?php echo esc_url( self::url( $days, $id ) ); ?>" class="nav-tab <?php echo $id === $tab ? 'nav-tab-active' : ''; ?>"<?php echo $id === $tab ? ' aria-current="page"' : ''; ?>>
						<?php echo esc_html( $item['label'] ); ?>
						<?php if ( ! empty( $item['offer'] ) ) : ?>
							<span class="ata-admin-badge"><?php esc_html_e( 'Add-on', 'dtd-accessible-to-agents' ); ?></span>
						<?php endif; ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php
			if ( ! empty( $tabs[ $tab ]['offer'] ) ) {
				Addons::render_offer( $tab, $days );
				echo '</div>';
				return;
			}
			?>

			<?php if ( ! Settings::enabled( 'analytics' ) ) : ?>
				<div class="notice notice-warning inline"><p>
					<?php esc_html_e( 'Agent analytics is switched off, so no new visits are being counted.', 'dtd-accessible-to-agents' ); ?>
					<a href="<?php echo esc_url( SettingsPage::url( 'insights' ) ); ?>"><?php esc_html_e( 'Change in settings', 'dtd-accessible-to-agents' ); ?></a>
				</p></div>
			<?php endif; ?>

			<?php
			$this->range_switch( $days, $tab );
			if ( 'overview' === $tab ) {
				$this->render_overview( $days );
			} else {
				call_user_func( $tabs[ $tab ]['render'], $days );
			}
			?>

			<p class="description" style="margin-top:24px">
				<?php
				printf(
					/* translators: %d: days */
					esc_html__( 'Daily totals only. No IP addresses or full user agents are stored. Data older than %d days is deleted automatically. Visits answered by a page cache, and your own visits while logged in, are not counted.', 'dtd-accessible-to-agents' ),
					(int) Settings::get( 'retention_days' )
				);
				?>
			</p>
		</div>
		<?php
	}

	/**
	 * The Overview tab: this plugin's own reports.
	 *
	 * @param int $days Days.
	 */
	private function render_overview( int $days ): void {
		$by_day    = Stats::requests_by_day_and_category( $days );
		$referrals = Stats::referrals_by_day( $days );
		$searches  = Settings::enabled( 'log_search_queries' ) ? QueryLog::top( $days ) : array();

		// phpcs:disable WordPress.Security.EscapeOutput.OutputNotEscaped -- Charts escapes its output.
		echo Charts::tiles( $this->tiles( $days, $by_day, $referrals ) );

		echo Charts::section( __( 'How agents use your site', 'dtd-accessible-to-agents' ) );
		echo Charts::panels(
			Charts::wide( $this->requests_chart( $by_day ) ),
			Charts::ranked( __( 'Top agents', 'dtd-accessible-to-agents' ), self::agent_rows( Stats::top_agents( $days ) ) ),
			Charts::ranked( __( 'Top pages', 'dtd-accessible-to-agents' ), self::page_rows( Stats::top_pages( $days ) ) ),
			$this->formats_chart( Stats::totals_by_format( $days ) ),
			$searches || Settings::enabled( 'log_search_queries' ) ? $this->searches_chart( $days, $searches ) : ''
		);

		echo Charts::section(
			__( 'Visitors sent by AI assistants', 'dtd-accessible-to-agents' ),
			__( 'People who clicked a link to your site in ChatGPT, Perplexity, Claude, Gemini, Copilot and other assistants.', 'dtd-accessible-to-agents' )
		);
		echo Charts::panels(
			Charts::over_time( __( 'Visitors from AI assistants per day', 'dtd-accessible-to-agents' ), array( array( 'label' => __( 'Visitors', 'dtd-accessible-to-agents' ), 'values' => $referrals ) ), array( 'description' => __( 'Daily visits', 'dtd-accessible-to-agents' ) ) ),
			Charts::ranked(
				__( 'Which assistants send visitors', 'dtd-accessible-to-agents' ),
				array_map( static fn( $row ) => array( 'label' => $row->agent, 'value' => (int) $row->hits ), Stats::referrals_by_source( $days ) ),
				array( 'value_label' => __( 'Visitors', 'dtd-accessible-to-agents' ) )
			)
		);
		// phpcs:enable

		/**
		 * Fires below the reports on the Overview tab. For a whole set of
		 * reports, add a tab instead (accessible_to_agents_insights_tabs).
		 *
		 * Draw them with AccessibleToAgents\Insights\Charts so they match:
		 *
		 *     echo Charts::section( 'Bookings from AI' );
		 *     echo Charts::panels( Charts::over_time( ... ), Charts::ranked( ... ) );
		 *
		 * @param int $days Days the page covers (7, 30 or 90).
		 */
		do_action( 'accessible_to_agents_insights_after', $days );
	}

	// ------------------------------------------------------------------
	// Page parts
	// ------------------------------------------------------------------

	/**
	 * "Last 7 / 30 / 90 days" buttons above everything they scope.
	 *
	 * @param int    $days Current range.
	 * @param string $tab  Current tab.
	 */
	private function range_switch( int $days, string $tab ): void {
		echo '<div class="ata-toolbar" role="group" aria-label="' . esc_attr__( 'Report period', 'dtd-accessible-to-agents' ) . '">';
		foreach ( self::RANGES as $range ) {
			printf(
				'<a class="button%s" href="%s"%s>%s</a>',
				$range === $days ? ' is-current' : '',
				esc_url( self::url( $range, $tab ) ),
				$range === $days ? ' aria-current="page"' : '',
				/* translators: %d: number of days */
				esc_html( sprintf( __( 'Last %d days', 'dtd-accessible-to-agents' ), $range ) )
			);
		}
		echo '</div>';
	}

	/**
	 * Headline numbers, each compared with the period before when there is data for it.
	 *
	 * @param int   $days      Days.
	 * @param array $by_day    Requests per day and category.
	 * @param array $referrals Referrals per day.
	 */
	private function tiles( int $days, array $by_day, array $referrals ): array {
		$compare = Stats::has_previous_period( $days );
		$now     = Stats::summary( $days );
		$then    = $compare ? Stats::summary( $days, true ) : null;

		$tiles = array(
			array(
				'label'    => __( 'Agent requests', 'dtd-accessible-to-agents' ),
				'value'    => $now['requests'],
				'previous' => $then['requests'] ?? null,
				'trend'    => array_map( 'array_sum', $by_day ),
				'help'     => __( 'Pages, Markdown, llms.txt and robots.txt fetched by AI bots and agents.', 'dtd-accessible-to-agents' ),
			),
			array(
				'label'    => __( 'Markdown served', 'dtd-accessible-to-agents' ),
				'value'    => $now['md'],
				'previous' => $then['md'] ?? null,
				'help'     => __( 'Requests answered with clean Markdown instead of a full HTML page.', 'dtd-accessible-to-agents' ),
			),
			array(
				'label'    => __( 'Different agents', 'dtd-accessible-to-agents' ),
				'value'    => $now['agents'],
				'previous' => $then['agents'] ?? null,
			),
			array(
				'label'    => __( 'Visitors from AI', 'dtd-accessible-to-agents' ),
				'value'    => $now['referrals'],
				'previous' => $then['referrals'] ?? null,
				'trend'    => $referrals,
				'help'     => __( 'People who clicked through to your site from an AI assistant.', 'dtd-accessible-to-agents' ),
			),
		);
		if ( Settings::enabled( 'log_search_queries' ) ) {
			$tiles[] = array(
				'label'    => __( 'Agent searches', 'dtd-accessible-to-agents' ),
				'value'    => QueryLog::count( $days ),
				'previous' => $compare ? QueryLog::count( $days, true ) : null,
			);
		}

		/**
		 * Filter the headline numbers at the top of the Insights page, e.g. to
		 * add an add-on's own. Each tile: label, value, and optionally display
		 * (formatted value), previous (same measure for the period before, or
		 * null), trend (one value per day) and help. See Charts::tiles().
		 *
		 * @param array $tiles Tiles.
		 * @param int   $days  Days the page covers.
		 */
		return (array) apply_filters( 'accessible_to_agents_insights_tiles', $tiles, $days );
	}

	/**
	 * Requests per day, stacked by kind of agent. Colours are fixed per kind
	 * (and stacked in an order checked for colour-blind separation).
	 *
	 * @param array $by_day [ day => [ category => n ] ].
	 */
	private function requests_chart( array $by_day ): string {
		$series = array();
		foreach ( array( 'user' => '1', 'agent' => 'other', 'search' => '2', 'training' => '3' ) as $category => $color ) {
			$series[] = array(
				'label'  => self::category_label( $category ),
				'color'  => $color,
				'values' => array_map( static fn( $day ) => $day[ $category ], $by_day ),
			);
		}
		return Charts::over_time(
			__( 'Agent requests per day', 'dtd-accessible-to-agents' ),
			$series,
			array( 'description' => __( 'By what the agent is for. Hover a day for the numbers.', 'dtd-accessible-to-agents' ) )
		);
	}

	/**
	 * How agents read the site: Markdown, HTML, or the text files.
	 *
	 * @param array $totals Totals by format.
	 */
	private function formats_chart( array $totals ): string {
		return Charts::split(
			__( 'How agents read your site', 'dtd-accessible-to-agents' ),
			array(
				array(
					'label' => __( 'Markdown', 'dtd-accessible-to-agents' ),
					'value' => $totals['md'],
					'color' => '1',
				),
				array(
					'label' => __( 'HTML pages', 'dtd-accessible-to-agents' ),
					'value' => $totals['html'],
					'color' => 'other',
				),
				array(
					'label' => __( 'llms.txt / robots.txt', 'dtd-accessible-to-agents' ),
					'value' => $totals['txt'],
					'color' => '2',
				),
			),
			array( 'description' => __( 'Markdown is smaller and cleaner for agents than full HTML pages.', 'dtd-accessible-to-agents' ) )
		);
	}

	/**
	 * Searches agents made, with those that found nothing marked.
	 *
	 * @param int   $days     Days.
	 * @param array $searches Top searches.
	 */
	private function searches_chart( int $days, array $searches ): string {
		$missing = wp_list_pluck( QueryLog::top( $days, 10, true ), 'query' );
		$rows    = array();
		foreach ( $searches as $row ) {
			$rows[] = array(
				'label' => $row->query,
				'value' => (int) $row->hits,
				/* translators: %d: number of results */
				'note'  => sprintf( _n( '%d result', '%d results', (int) $row->results, 'dtd-accessible-to-agents' ), (int) $row->results ),
			);
		}
		$chart = Charts::ranked(
			__( 'What agents search for', 'dtd-accessible-to-agents' ),
			$rows,
			array(
				'value_label' => __( 'Searches', 'dtd-accessible-to-agents' ),
				'empty'       => __( 'No searches yet.', 'dtd-accessible-to-agents' ),
			)
		);
		if ( $missing ) {
			$chart .= '<p class="ata-chart-description"><strong>' . esc_html__( 'Found nothing:', 'dtd-accessible-to-agents' ) . '</strong> '
				. esc_html( implode( ', ', $missing ) ) . '. '
				. esc_html__( 'Questions your site couldn\'t answer: ideas for new content, FAQs or key facts.', 'dtd-accessible-to-agents' ) . '</p>';
		}
		return $chart;
	}

	/**
	 * Ranked-bar rows for agents.
	 *
	 * @param array $agents Rows from Stats::top_agents().
	 */
	private static function agent_rows( array $agents ): array {
		return array_map(
			static fn( $row ) => array(
				'label' => $row->agent,
				'value' => (int) $row->hits,
				'note'  => self::category_label( $row->category ),
			),
			$agents
		);
	}

	/**
	 * Ranked-bar rows for pages, noting how many were Markdown.
	 *
	 * @param array $pages Rows from Stats::top_pages().
	 */
	private static function page_rows( array $pages ): array {
		return array_map(
			static function ( $row ) {
				$md = (int) $row->md;
				return array(
					'label' => $row->path,
					'value' => (int) $row->hits,
					'url'   => home_url( $row->path ),
					/* translators: %s: number of Markdown requests */
					'note'  => $md > 0 ? sprintf( __( '%s as Markdown', 'dtd-accessible-to-agents' ), number_format_i18n( $md ) ) : '',
				);
			},
			$pages
		);
	}
}
