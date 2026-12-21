<?php
/**
 * Small chart toolkit for the Insights page, drawn in HTML/CSS (plus a tiny
 * SVG for lines). No chart library and no build step.
 *
 * Public so add-ons can draw charts that match the core ones. Each method
 * returns escaped HTML: a <figure> with a title, the chart, and a
 * "Show as table" twin, so no value is ever only readable by hovering or by
 * colour. assets/insights.js adds the hover and keyboard tooltips.
 *
 *     echo Charts::tiles( array(
 *         array( 'label' => 'Bookings', 'value' => 42, 'previous' => 30, 'trend' => array( 3, 5, 4, 8 ) ),
 *     ) );
 *     echo Charts::panels(
 *         Charts::over_time( 'Bookings per day', array( array( 'label' => 'Bookings', 'values' => $per_day ) ) ),
 *         Charts::ranked( 'Top rooms', array( array( 'label' => 'Suite', 'value' => 12 ) ) )
 *     );
 *
 * Colours come from a validated palette (see assets/admin.css, .ata-charts).
 * Series keep their colour whatever else is shown: pass 'color' => 1..4 or
 * 'other'. Without it, series take colours 1, 2, 3... in order.
 *
 * @package AccessibleToAgents
 */

namespace AccessibleToAgents\Insights;

defined( 'ABSPATH' ) || exit;

final class Charts {

	/** Colour keys available to series: four validated hues and a neutral "other". */
	private const COLORS = array( '1', '2', '3', '4', 'other' );

	/** Plot height of time charts, in pixels. */
	private const PLOT_HEIGHT = 180;

	// ------------------------------------------------------------------
	// Layout.
	// ------------------------------------------------------------------

	/**
	 * Lay charts out in a responsive grid of white panels.
	 *
	 * @param string ...$charts Chart HTML from this class. Wrap one in wide() to span the full width.
	 */
	public static function panels( string ...$charts ): string {
		$out = '<div class="ata-panels">';
		foreach ( $charts as $chart ) {
			if ( '' === $chart ) {
				continue;
			}
			$wide = str_starts_with( $chart, '<!--wide-->' );
			$out .= '<div class="ata-panel' . ( $wide ? ' ata-panel-wide' : '' ) . '">' . $chart . '</div>';
		}
		return $out . '</div>';
	}

	/**
	 * Mark a chart to span the full width in panels().
	 *
	 * @param string $chart Chart HTML.
	 */
	public static function wide( string $chart ): string {
		return '' === $chart ? '' : '<!--wide-->' . $chart;
	}

	/**
	 * A section heading between groups of panels.
	 *
	 * @param string $title       Heading.
	 * @param string $description Optional line under it.
	 */
	public static function section( string $title, string $description = '' ): string {
		$out = '<h2 class="ata-section">' . esc_html( $title ) . '</h2>';
		if ( '' !== $description ) {
			$out .= '<p class="ata-section-description">' . esc_html( $description ) . '</p>';
		}
		return $out;
	}

	// ------------------------------------------------------------------
	// Stat tiles.
	// ------------------------------------------------------------------

	/**
	 * A row of headline numbers, each with an optional change on the previous
	 * period and a small trend line.
	 *
	 * @param array $tiles List of tiles. Each: label (string), value (number),
	 *                     display (string, optional: the value already formatted, e.g. "£1,204"),
	 *                     previous (number|null, optional: same measure, previous period),
	 *                     trend (number[], optional: one value per day),
	 *                     help (string, optional: what it counts, shown on hover).
	 */
	public static function tiles( array $tiles ): string {
		$out = '<div class="ata-tiles">';
		foreach ( $tiles as $tile ) {
			$value   = (float) ( $tile['value'] ?? 0 );
			$display = isset( $tile['display'] ) ? (string) $tile['display'] : self::compact( $value );
			$help    = (string) ( $tile['help'] ?? '' );

			$out .= '<div class="ata-tile"' . ( '' !== $help ? ' title="' . esc_attr( $help ) . '"' : '' ) . '>';
			$out .= '<div class="ata-tile-label">' . esc_html( (string) $tile['label'] ) . '</div>';
			$out .= '<div class="ata-tile-value">' . esc_html( $display ) . '</div>';
			if ( isset( $tile['previous'] ) && null !== $tile['previous'] ) {
				$out .= self::delta( $value, (float) $tile['previous'] );
			}
			if ( ! empty( $tile['trend'] ) ) {
				$out .= self::sparkline( array_values( array_map( 'floatval', $tile['trend'] ) ) );
			}
			$out .= '</div>';
		}
		return $out . '</div>';
	}

	/**
	 * "▲ 12% vs previous period". More is shown as good: on this page every
	 * measure is something a site wants more of.
	 *
	 * @param float $now  This period.
	 * @param float $then Previous period.
	 */
	private static function delta( float $now, float $then ): string {
		if ( $then <= 0 ) {
			return $now > 0
				? '<div class="ata-delta ata-delta-up"><span aria-hidden="true">▲</span> ' . esc_html__( 'new this period', 'dtd-accessible-to-agents' ) . '</div>'
				: '';
		}
		$change = (int) round( ( $now - $then ) / $then * 100 );
		if ( 0 === $change ) {
			return '<div class="ata-delta">' . esc_html__( 'Same as previous period', 'dtd-accessible-to-agents' ) . '</div>';
		}
		$up = $change > 0;
		return sprintf(
			'<div class="ata-delta %1$s"><span aria-hidden="true">%2$s</span> %3$s</div>',
			$up ? 'ata-delta-up' : 'ata-delta-down',
			$up ? '▲' : '▼',
			/* translators: 1: "Up" or "Down", 2: percent change */
			esc_html( sprintf( __( '%1$s %2$d%% vs previous period', 'dtd-accessible-to-agents' ), $up ? __( 'Up', 'dtd-accessible-to-agents' ) : __( 'Down', 'dtd-accessible-to-agents' ), abs( $change ) ) )
		);
	}

	/**
	 * A tiny trend line: gray, with the latest value as a dot.
	 *
	 * @param float[] $values One per day.
	 */
	private static function sparkline( array $values ): string {
		if ( count( $values ) < 2 ) {
			return '';
		}
		$points = self::line_points( $values, max( 1, max( $values ) ) );
		$last   = end( $points );
		return '<div class="ata-sparkline" aria-hidden="true">'
			. '<svg viewBox="0 0 ' . ( count( $values ) - 1 ) . ' 100" preserveAspectRatio="none"><polyline points="' . esc_attr( self::points_attr( $points ) ) . '" /></svg>'
			. '<span class="ata-sparkline-dot" style="left:100%;bottom:' . esc_attr( (string) ( 100 - $last[1] ) ) . '%"></span>'
			. '</div>';
	}

	// ------------------------------------------------------------------
	// Charts.
	// ------------------------------------------------------------------

	/**
	 * Values per day: stacked columns for several series, or a line with a
	 * soft area for one. Hover (or focus) a day to read every series on it.
	 *
	 * @param string $title  Title.
	 * @param array  $series List of: label (string), values ([ 'Y-m-d' => number ], the same days in every series),
	 *                       color ('1'..'4' or 'other', optional).
	 * @param array  $args   Optional: description (string), format (callable: number → string, for tooltips,
	 *                       axis and table; default compact numbers), form ('columns' or 'line'; default: line for
	 *                       one series, columns for more).
	 */
	public static function over_time( string $title, array $series, array $args = array() ): string {
		$series = self::with_colors( array_values( $series ) );
		if ( ! $series || ! $series[0]['values'] ) {
			return '';
		}
		$format = $args['format'] ?? array( self::class, 'compact' );
		$days   = array_keys( $series[0]['values'] );
		$totals = array();
		foreach ( $days as $day ) {
			$totals[ $day ] = array_sum( array_map( static fn( $one ) => (float) ( $one['values'][ $day ] ?? 0 ), $series ) );
		}
		$max  = self::nice_max( max( $totals ) );
		$form = $args['form'] ?? ( 1 === count( $series ) ? 'line' : 'columns' );

		$plot  = '<div class="ata-plot" style="height:' . self::PLOT_HEIGHT . 'px">';
		$plot .= self::gridlines( $max, $format );
		if ( 'line' === $form ) {
			$plot .= self::line_layer( $series[0], $max );
		}
		$plot .= '<div class="ata-days">';
		foreach ( $days as $day ) {
			$rows = array();
			foreach ( $series as $one ) {
				$rows[] = array( $one['label'], call_user_func( $format, (float) ( $one['values'][ $day ] ?? 0 ) ), $one['color'] );
			}
			$date  = date_i18n( 'D j M', strtotime( $day ) );
			$plot .= '<div class="ata-day" tabindex="0"' . self::tip_attributes( $date, $rows ) . '>';
			if ( 'columns' === $form ) {
				$plot .= self::stack( $series, $day, $totals[ $day ], $max );
			}
			$plot .= '</div>';
		}
		$plot .= '</div></div>';
		$plot .= self::date_axis( $days );

		// Table view: one row per day, one column per series.
		$head = array_merge( array( __( 'Day', 'dtd-accessible-to-agents' ) ), wp_list_pluck( $series, 'label' ) );
		$body = array();
		foreach ( $days as $day ) {
			$row = array( date_i18n( get_option( 'date_format' ), strtotime( $day ) ) );
			foreach ( $series as $one ) {
				$row[] = call_user_func( $format, (float) ( $one['values'][ $day ] ?? 0 ) );
			}
			$body[] = $row;
		}

		return self::figure( $title, $args['description'] ?? '', self::legend( $series, 'columns' === $form ? 'rect' : 'line' ) . $plot, $head, $body );
	}

	/**
	 * Ranked horizontal bars, largest first, in one colour.
	 *
	 * @param string $title Title.
	 * @param array  $rows  List of: label (string), value (number), display (string, optional),
	 *                      note (string, optional: extra detail for the tooltip and table),
	 *                      url (string, optional: makes the label a link).
	 * @param array  $args  Optional: description (string), value_label (column heading for the table),
	 *                      empty (message when there are no rows).
	 */
	public static function ranked( string $title, array $rows, array $args = array() ): string {
		$value_label = (string) ( $args['value_label'] ?? __( 'Requests', 'dtd-accessible-to-agents' ) );
		if ( ! $rows ) {
			return self::figure( $title, $args['description'] ?? '', '<p class="ata-empty">' . esc_html( (string) ( $args['empty'] ?? __( 'No data for this period.', 'dtd-accessible-to-agents' ) ) ) . '</p>' );
		}
		usort( $rows, static fn( $a, $b ) => (float) $b['value'] <=> (float) $a['value'] );
		$max = max( 1, (float) $rows[0]['value'] );

		$chart = '<div class="ata-ranked">';
		$table = array();
		foreach ( $rows as $row ) {
			$label   = (string) $row['label'];
			$display = isset( $row['display'] ) ? (string) $row['display'] : number_format_i18n( (float) $row['value'] );
			$note    = (string) ( $row['note'] ?? '' );
			$name    = ! empty( $row['url'] ) ? '<a href="' . esc_url( $row['url'] ) . '">' . esc_html( $label ) . '</a>' : esc_html( $label );
			$tip     = array( array( $value_label, $display, '1' ) );
			if ( '' !== $note ) {
				$tip[] = array( $note, '', '' );
			}

			$chart  .= '<div class="ata-ranked-row" tabindex="0"' . self::tip_attributes( $label, $tip ) . '>';
			$chart  .= '<div class="ata-ranked-label">' . $name . '</div>';
			$chart  .= '<div class="ata-ranked-track"><span class="ata-bar ata-c-1" style="width:' . esc_attr( (string) round( (float) $row['value'] / $max * 100, 2 ) ) . '%"></span></div>';
			$chart  .= '<div class="ata-ranked-value">' . esc_html( $display ) . '</div>';
			$chart  .= '</div>';
			$table[] = array( $label . ( '' !== $note ? ' (' . $note . ')' : '' ), $display );
		}
		$chart .= '</div>';

		return self::figure( $title, $args['description'] ?? '', $chart, array( __( 'Name', 'dtd-accessible-to-agents' ), $value_label ), $table );
	}

	/**
	 * One whole split into parts, as a tall segmented bar with its legend.
	 * Use for 2 to 6 parts read at a glance (e.g. Markdown vs HTML).
	 *
	 * @param string $title Title.
	 * @param array  $parts List of: label (string), value (number), color ('1'..'4' or 'other', optional).
	 * @param array  $args  Optional: description (string), format (callable: number → string).
	 */
	public static function split( string $title, array $parts, array $args = array() ): string {
		$parts  = self::with_colors( array_values( $parts ) );
		$total  = array_sum( array_map( static fn( $part ) => (float) $part['value'], $parts ) );
		$format = $args['format'] ?? 'number_format_i18n';
		if ( $total <= 0 ) {
			return self::figure( $title, $args['description'] ?? '', '<p class="ata-empty">' . esc_html__( 'No data for this period.', 'dtd-accessible-to-agents' ) . '</p>' );
		}

		$bar   = '<div class="ata-split">';
		$table = array();
		foreach ( $parts as $part ) {
			$value = (float) $part['value'];
			$share = (int) round( $value / $total * 100 );
			$shown = call_user_func( $format, $value );
			$table[] = array( $part['label'], $shown, $share . '%' );
			if ( $value <= 0 ) {
				continue; // A part at zero draws nothing.
			}
			// The share is printed inside the block only when there is room for it.
			$text = $share >= 12 ? '<span class="ata-split-text">' . esc_html( $share . '%' ) . '</span>' : '';
			$bar .= '<span class="ata-split-part ata-c-' . esc_attr( $part['color'] ) . '" style="flex-grow:' . esc_attr( (string) $value ) . '" tabindex="0"'
				. self::tip_attributes( $part['label'], array( array( $part['label'], $shown . ' (' . $share . '%)', $part['color'] ) ) ) . '>' . $text . '</span>';
		}
		$bar .= '</div>';

		return self::figure(
			$title,
			$args['description'] ?? '',
			$bar . self::legend( $parts, 'rect', true ),
			array( __( 'Part', 'dtd-accessible-to-agents' ), __( 'Count', 'dtd-accessible-to-agents' ), __( 'Share', 'dtd-accessible-to-agents' ) ),
			$table
		);
	}

	// ------------------------------------------------------------------
	// Number formatting.
	// ------------------------------------------------------------------

	/**
	 * Compact numbers: 1,284 · 12.9K · 4.2M. Whole numbers below 10,000 stay in full.
	 *
	 * @param float $number Number.
	 */
	public static function compact( float $number ): string {
		$abs = abs( $number );
		if ( $abs >= 1000000 ) {
			return number_format_i18n( $number / 1000000, $abs >= 10000000 ? 0 : 1 ) . 'M';
		}
		if ( $abs >= 10000 ) {
			return number_format_i18n( $number / 1000, $abs >= 100000 ? 0 : 1 ) . 'K';
		}
		return number_format_i18n( $number, floor( $number ) === $number ? 0 : 1 );
	}

	/** A percentage with no decimals: "73%". */
	public static function percent( float $share ): string {
		return number_format_i18n( $share ) . '%';
	}

	// ------------------------------------------------------------------
	// Building blocks.
	// ------------------------------------------------------------------

	/**
	 * A chart's frame: title, description, the chart, and the table view.
	 *
	 * @param string     $title       Title.
	 * @param string     $description Line under the title.
	 * @param string     $chart       Chart HTML (already escaped).
	 * @param string[]   $head        Table headings (none: no table view).
	 * @param string[][] $rows        Table rows, plain text.
	 */
	private static function figure( string $title, string $description, string $chart, array $head = array(), array $rows = array() ): string {
		$out = '<figure class="ata-chart"><figcaption><span class="ata-chart-title">' . esc_html( $title ) . '</span>';
		if ( '' !== $description ) {
			$out .= '<span class="ata-chart-description">' . esc_html( $description ) . '</span>';
		}
		$out .= '</figcaption>' . $chart;
		if ( $head && $rows ) {
			$out .= '<details class="ata-table-view"><summary>' . esc_html__( 'Show as table', 'dtd-accessible-to-agents' ) . '</summary><table class="widefat striped"><thead><tr>';
			foreach ( $head as $cell ) {
				$out .= '<th scope="col">' . esc_html( $cell ) . '</th>';
			}
			$out .= '</tr></thead><tbody>';
			foreach ( $rows as $row ) {
				$out .= '<tr>';
				foreach ( $row as $cell ) {
					$out .= '<td>' . esc_html( (string) $cell ) . '</td>';
				}
				$out .= '</tr>';
			}
			$out .= '</tbody></table></details>';
		}
		return $out . '</figure>';
	}

	/**
	 * Data attributes read by assets/insights.js to build a tooltip, plus an
	 * accessible name for keyboard and screen-reader users.
	 *
	 * @param string $title Tooltip heading (e.g. the day).
	 * @param array  $rows  List of [ label, value, colour key ].
	 */
	private static function tip_attributes( string $title, array $rows ): string {
		$spoken = $title . ': ' . implode( ', ', array_map( static fn( $row ) => trim( $row[0] . ' ' . $row[1] ), $rows ) );
		return ' data-tip-title="' . esc_attr( $title ) . '" data-tip-rows="' . esc_attr( (string) wp_json_encode( $rows ) ) . '" aria-label="' . esc_attr( $spoken ) . '"';
	}

	/**
	 * Legend: a swatch (or line key) and name per series. Always shown for two
	 * or more series; a single series is named by the chart title.
	 *
	 * @param array  $series Series with label and color.
	 * @param string $key    "rect" for bars, "line" for lines.
	 * @param bool   $always Show even for one series (segmented bars).
	 */
	private static function legend( array $series, string $key, bool $always = false ): string {
		if ( count( $series ) < 2 && ! $always ) {
			return '';
		}
		$out = '<ul class="ata-legend">';
		foreach ( $series as $one ) {
			$out .= '<li><span class="ata-key ata-key-' . esc_attr( $key ) . ' ata-c-' . esc_attr( $one['color'] ) . '" aria-hidden="true"></span>' . esc_html( $one['label'] ) . '</li>';
		}
		return $out . '</ul>';
	}

	/**
	 * Hairline gridlines with clean values: 0, half and the top.
	 *
	 * @param float    $max    Top of the scale.
	 * @param callable $format Number formatter.
	 */
	private static function gridlines( float $max, callable $format ): string {
		$out = '<div class="ata-grid" aria-hidden="true">';
		foreach ( array( 0, 0.5, 1 ) as $step ) {
			$out .= '<div class="ata-gridline' . ( 0 === $step ? ' ata-baseline' : '' ) . '" style="bottom:' . ( $step * 100 ) . '%"><span>' . esc_html( call_user_func( $format, $max * $step ) ) . '</span></div>';
		}
		return $out . '</div>';
	}

	/**
	 * One day's stacked column: one segment per series with a value, first series at the baseline.
	 *
	 * @param array  $series Series.
	 * @param string $day    Day.
	 * @param float  $total  Sum of the day.
	 * @param float  $max    Top of the scale.
	 */
	private static function stack( array $series, string $day, float $total, float $max ): string {
		if ( $total <= 0 ) {
			return '';
		}
		$out = '<div class="ata-stack" style="height:' . esc_attr( (string) round( $total / $max * 100, 2 ) ) . '%">';
		foreach ( $series as $one ) {
			$value = (float) ( $one['values'][ $day ] ?? 0 );
			if ( $value > 0 ) {
				$out .= '<span class="ata-c-' . esc_attr( $one['color'] ) . '" style="flex-grow:' . esc_attr( (string) $value ) . '"></span>';
			}
		}
		return $out . '</div>';
	}

	/**
	 * A 2px line with a soft area under it, drawn in an SVG stretched to the
	 * plot (the stroke keeps its width), and a dot on the latest value.
	 *
	 * @param array $series One series.
	 * @param float $max    Top of the scale.
	 */
	private static function line_layer( array $series, float $max ): string {
		$values = array_values( array_map( 'floatval', $series['values'] ) );
		$points = self::line_points( $values, $max );
		$width  = max( 1, count( $values ) - 1 );
		$area   = '0,100 ' . self::points_attr( $points ) . ' ' . $width . ',100';
		$last   = end( $points );

		// Columns are centred in each day's slot, so the line runs from the first slot's middle to the last's.
		$inset = 50 / count( $values );
		return '<div class="ata-line ata-c-' . esc_attr( $series['color'] ) . '" style="left:' . $inset . '%;right:' . $inset . '%" aria-hidden="true">'
			. '<svg viewBox="0 0 ' . $width . ' 100" preserveAspectRatio="none"><polygon class="ata-area" points="' . esc_attr( $area ) . '" /><polyline points="' . esc_attr( self::points_attr( $points ) ) . '" /></svg>'
			. '<span class="ata-line-dot" style="left:100%;bottom:' . esc_attr( (string) ( 100 - $last[1] ) ) . '%"></span>'
			. '</div>';
	}

	/**
	 * First, middle and last day under a time chart.
	 *
	 * @param string[] $days Days.
	 */
	private static function date_axis( array $days ): string {
		$picks = array_unique( array( 0, (int) floor( ( count( $days ) - 1 ) / 2 ), count( $days ) - 1 ) );
		$out   = '<div class="ata-xaxis" aria-hidden="true">';
		foreach ( $picks as $index ) {
			$out .= '<span>' . esc_html( date_i18n( 'j M', strtotime( $days[ $index ] ) ) ) . '</span>';
		}
		return $out . '</div>';
	}

	/**
	 * [x, y] points for an SVG with viewBox "0 0 (n-1) 100": y is 0 at the top.
	 *
	 * @param float[] $values Values.
	 * @param float   $max    Top of the scale.
	 * @return array<int,array{0:int,1:float}>
	 */
	private static function line_points( array $values, float $max ): array {
		$points = array();
		foreach ( $values as $x => $value ) {
			$points[] = array( $x, round( 100 - ( $value / max( 1e-9, $max ) * 100 ), 2 ) );
		}
		return $points;
	}

	/** "0,100 1,80 2,75" for an SVG points attribute. */
	private static function points_attr( array $points ): string {
		return implode( ' ', array_map( static fn( $point ) => $point[0] . ',' . $point[1], $points ) );
	}

	/**
	 * A clean top for the scale just above $value: 1, 2, 2.5 or 5 times a power of ten.
	 *
	 * @param float $value Largest value.
	 */
	public static function nice_max( float $value ): float {
		if ( $value <= 2 ) {
			return 2; // At least 0 / 1 / 2, so the middle gridline is a whole number.
		}
		$power = 10 ** floor( log10( $value ) );
		foreach ( array( 1, 2, 2.5, 5, 10 ) as $step ) {
			if ( $value <= $step * $power ) {
				return $step * $power;
			}
		}
		return 10 * $power;
	}

	/**
	 * Give each series a colour: its own, or the next unused one in order.
	 *
	 * @param array $series Series.
	 */
	private static function with_colors( array $series ): array {
		$used = array_filter( array_map( static fn( $one ) => isset( $one['color'] ) ? (string) $one['color'] : null, $series ) );
		$free = array_values( array_diff( array( '1', '2', '3', '4' ), $used ) );
		foreach ( $series as $index => $one ) {
			$color = isset( $one['color'] ) ? (string) $one['color'] : ( array_shift( $free ) ?? 'other' );

			$series[ $index ]['color']  = in_array( $color, self::COLORS, true ) ? $color : 'other';
			$series[ $index ]['label']  = (string) ( $one['label'] ?? '' );
			$series[ $index ]['values'] = (array) ( $one['values'] ?? array() );
		}
		return $series;
	}
}
