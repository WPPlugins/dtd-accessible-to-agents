<?php
/**
 * The paid add-ons, for the Insights page.
 *
 * Each add-on adds its own Insights tab (accessible_to_agents_insights_tabs).
 * When one isn't active, its tab shows what the add-on does instead, with a
 * link to its page on the website. Nothing in this plugin is locked: these
 * pages only describe extra plugins. Sites can hide them with the
 * accessible_to_agents_addon_offers filter.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

defined( 'ABSPATH' ) || exit;

final class Addons {

	/**
	 * The add-ons, keyed by the Insights tab each one adds. Each has: tab
	 * (label), name, plugin (its main file, to spot an installed but inactive
	 * copy), url, lead, benefits ([ title, text ]), note (optional), and
	 * relevant (whether it suits this site at all).
	 *
	 * @return array<string,array>
	 */
	public static function all(): array {
		$addons = array(
			'shopping'  => array(
				'tab'      => __( 'Shopping', 'dtd-accessible-to-agents' ),
				'name'     => __( 'Accessible to Agents for WooCommerce', 'dtd-accessible-to-agents' ),
				'plugin'   => 'accessible-to-agents-woocommerce/accessible-to-agents-woocommerce.php',
				'url'      => 'https://accessibletoagents.com/woocommerce/',
				'lead'     => __( 'Help AI assistants recommend your products, and see the sales they bring.', 'dtd-accessible-to-agents' ),
				'benefits' => array(
					array( __( 'Products agents understand', 'dtd-accessible-to-agents' ), __( 'Price, sale dates, stock, options, SKU and ratings in every product\'s Markdown, so assistants quote you correctly.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Your catalogue in one read', 'dtd-accessible-to-agents' ), __( 'The shop and each category as a product list, and a Shop section in llms.txt with your currency and tax.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Shoppers sent to your checkout', 'dtd-accessible-to-agents' ), __( 'Links that fill the cart, shipping and tax estimates, and your delivery and returns policies. The shopper always pays on your site.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Google and ChatGPT product feeds', 'dtd-accessible-to-agents' ), __( 'Every product and option in Google Merchant Center and OpenAI\'s formats, kept up to date by themselves.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Shopping tools for MCP agents', 'dtd-accessible-to-agents' ), __( 'Product search, product details and categories for agents connected to your MCP server.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Revenue from AI, on this tab', 'dtd-accessible-to-agents' ), __( 'Orders and revenue from shoppers sent by AI assistants, which assistants bring sales, and which products agents read.', 'dtd-accessible-to-agents' ) ),
				),
				'relevant' => class_exists( 'WooCommerce' ),
			),
			'licensing' => array(
				'tab'      => __( 'Licensing', 'dtd-accessible-to-agents' ),
				'name'     => __( 'Accessible to Agents Licensing', 'dtd-accessible-to-agents' ),
				'plugin'   => 'accessible-to-agents-licensing/accessible-to-agents-licensing.php',
				'url'      => 'https://accessibletoagents.com/licensing/',
				'lead'     => __( 'Choose what AI may read for free, and license the rest.', 'dtd-accessible-to-agents' ),
				'benefits' => array(
					array( __( 'Protect chosen content', 'dtd-accessible-to-agents' ), __( 'By content type, category or single post. AI without a licence gets a preview and your terms instead of the full text.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Catch fake bots', 'dtd-accessible-to-agents' ), __( 'Checks requests against the addresses AI companies publish and against signed requests, and blocks bots pretending to be GPTBot or ClaudeBot.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Licence keys for direct deals', 'dtd-accessible-to-agents' ), __( 'Give each licensee a key, see what they read, and export usage as CSV for invoicing.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Sell licences', 'dtd-accessible-to-agents' ), __( 'Subscriptions and passes through Stripe on your own licensing page, or through an RSL licence server.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Terms machines can read', 'dtd-accessible-to-agents' ), __( 'Your licence terms per page in the RSL standard, alongside the site-wide policy you set here.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Who wants your content, on this tab', 'dtd-accessible-to-agents' ), __( 'Previews by bot, the protected pages AI asks for most, fake bots caught and licensed reads.', 'dtd-accessible-to-agents' ) ),
				),
				'note'     => __( 'AI companies don\'t yet pay for content by themselves. Today, licensing gives you clear terms, verified bots, protected content and a way to make direct deals.', 'dtd-accessible-to-agents' ),
				'relevant' => true,
			),
			'visibility' => array(
				'tab'      => __( 'AI Visibility', 'dtd-accessible-to-agents' ),
				'name'     => __( 'Accessible to Agents for Agencies', 'dtd-accessible-to-agents' ),
				'plugin'   => 'accessible-to-agents-agency/accessible-to-agents-agency.php',
				'url'      => 'https://accessibletoagents.com/agency/',
				'lead'     => __( 'See whether ChatGPT, Claude, Perplexity and Gemini recommend this business, and report it to clients.', 'dtd-accessible-to-agents' ),
				'benefits' => array(
					array( __( 'Weekly AI answer checks', 'dtd-accessible-to-agents' ), __( 'Your prompts put to four AI engines with web search on: does the answer mention the business, link to the site, or name competitors instead?', 'dtd-accessible-to-agents' ) ),
					array( __( 'You and your competitors', 'dtd-accessible-to-agents' ), __( 'How often each one is named, the sites AI answers cite, and the trend week by week.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Monthly client reports', 'dtd-accessible-to-agents' ), __( 'A PDF in your branding, emailed to your client, with AI visits, referrals and visibility.', 'dtd-accessible-to-agents' ) ),
					array( __( 'White label', 'dtd-accessible-to-agents' ), __( 'Your own menu name, no add-on offers, and the menu shown only to your team.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Copy settings between sites', 'dtd-accessible-to-agents' ), __( 'Export from one client site and import on the next, in wp-admin or with WP-CLI.', 'dtd-accessible-to-agents' ) ),
					array( __( 'Your own API keys, encrypted', 'dtd-accessible-to-agents' ), __( 'Checks go straight from the site to each AI company, billed to you at cost. Keys are stored encrypted.', 'dtd-accessible-to-agents' ) ),
				),
				'relevant' => true,
			),
		);

		/**
		 * The add-ons described on the Insights page when they aren't active.
		 * Return an empty array to hide every add-on tab.
		 *
		 * @param array $addons Add-ons, keyed by Insights tab.
		 */
		return (array) apply_filters( 'accessible_to_agents_addon_offers', $addons );
	}

	/**
	 * One line about this site's own traffic, to show why the add-on matters.
	 * Empty when there's nothing to say yet.
	 *
	 * @param string $tab  Add-on tab.
	 * @param int    $days Days.
	 */
	private static function site_fact( string $tab, int $days ): string {
		if ( 'shopping' === $tab ) {
			$visitors = Stats::summary( $days )['referrals'];
			return $visitors ? sprintf(
				/* translators: 1: number of visitors, 2: days */
				_n( 'In the last %2$d days, %1$s visitor came to your site from an AI assistant. The add-on shows which of them bought, and what.', 'In the last %2$d days, %1$s visitors came to your site from AI assistants. The add-on shows which of them bought, and what.', $visitors, 'dtd-accessible-to-agents' ),
				number_format_i18n( $visitors ),
				$days
			) : '';
		}
		if ( 'licensing' === $tab ) {
			$training = array_sum( array_column( Stats::requests_by_day_and_category( $days ), 'training' ) );
			return $training ? sprintf(
				/* translators: 1: number of requests, 2: days */
				_n( 'In the last %2$d days, AI training crawlers made %1$s request to your site.', 'In the last %2$d days, AI training crawlers made %1$s requests to your site.', $training, 'dtd-accessible-to-agents' ),
				number_format_i18n( $training ),
				$days
			) : '';
		}
		return '';
	}

	/**
	 * The tab for an add-on that isn't active: what it does, and where to get it.
	 *
	 * @param string $tab  Add-on tab.
	 * @param int    $days Days, for the line about this site.
	 */
	public static function render_offer( string $tab, int $days ): void {
		$addon = self::all()[ $tab ] ?? null;
		if ( ! $addon ) {
			return;
		}
		$installed = file_exists( WP_PLUGIN_DIR . '/' . $addon['plugin'] );
		$fact      = self::site_fact( $tab, $days );
		?>
		<div class="ata-admin-offer">
			<p class="ata-admin-offer-kicker"><?php esc_html_e( 'Add-on', 'dtd-accessible-to-agents' ); ?></p>
			<h2><?php echo esc_html( $addon['name'] ); ?></h2>
			<p class="ata-admin-offer-lead"><?php echo esc_html( $addon['lead'] ); ?></p>
			<?php if ( '' !== $fact ) : ?>
				<p class="ata-admin-offer-fact"><?php echo esc_html( $fact ); ?></p>
			<?php endif; ?>
			<p>
				<?php if ( $installed ) : ?>
					<a class="button button-primary button-hero" href="<?php echo esc_url( admin_url( 'plugins.php' ) ); ?>"><?php esc_html_e( 'Activate it on the Plugins screen', 'dtd-accessible-to-agents' ); ?></a>
				<?php else : ?>
					<a class="button button-primary button-hero" href="<?php echo esc_url( $addon['url'] ); ?>" target="_blank" rel="noopener">
						<?php
						/* translators: %s: add-on name */
						echo esc_html( sprintf( __( 'Get %s', 'dtd-accessible-to-agents' ), $addon['name'] ) );
						?>
						<span class="screen-reader-text"><?php esc_html_e( '(opens in a new tab)', 'dtd-accessible-to-agents' ); ?></span>
					</a>
				<?php endif; ?>
			</p>
		</div>

		<div class="ata-admin-benefits">
			<?php foreach ( $addon['benefits'] as [ $title, $text ] ) : ?>
				<div class="ata-admin-benefit">
					<h3><?php echo esc_html( $title ); ?></h3>
					<p><?php echo esc_html( $text ); ?></p>
				</div>
			<?php endforeach; ?>
		</div>

		<?php if ( ! empty( $addon['note'] ) ) : ?>
			<p class="ata-admin-muted ata-admin-offer-note"><?php echo esc_html( $addon['note'] ); ?></p>
		<?php endif; ?>
		<p class="ata-admin-muted ata-admin-offer-note"><?php esc_html_e( 'Add-ons are separate plugins that work alongside this one. Everything in Accessible to Agents stays free and works the same without them.', 'dtd-accessible-to-agents' ); ?></p>
		<?php
	}
}
