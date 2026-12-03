<?php

namespace MigrateX\Admin;

/**
 * Every icon in the admin screens, as inline SVG. Nothing loads an icon font or an image,
 * so there is no extra request, no flash of missing glyphs, and the icons take the colour
 * of the text around them (stroke and fill use currentColor).
 *
 * The markup comes only from the table below, never from user input, so it is safe to
 * print as is.
 *
 * Outline icons follow one grid: 24 x 24, 2 px round strokes, no fill. The WhatsApp
 * mark in the sidebar is a filled glyph, as brand logos have to be.
 */
final class Icons {

	/** @var array<string,string> Inner markup of outline icons (viewBox 0 0 24 24). */
	private const OUTLINE = array(
		'upload-cloud'  => '<path d="M16 16l-4-4-4 4M12 12v9"/><path d="M20.4 18.1A5 5 0 0 0 18 9h-1.3A8 8 0 1 0 4 16.3"/>',
		'bars'          => '<path d="M3 6h18M3 12h18M3 18h18"/>',
		'chevron-down'  => '<path d="M6 9l6 6 6-6"/>',
		'chevron-right' => '<path d="M9 6l6 6-6 6"/>',
		'plus'          => '<path d="M12 5v14M5 12h14"/>',
		'plus-circle'   => '<circle cx="12" cy="12" r="10"/><path d="M12 8v8M8 12h8"/>',
		'x'             => '<path d="M18 6L6 18M6 6l12 12"/>',
		'file'          => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M9 13h6M9 17h6"/>',
		'link'          => '<path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/>',
		'server'        => '<rect x="2" y="3" width="20" height="8" rx="2"/><rect x="2" y="13" width="20" height="8" rx="2"/><path d="M6 7h.01M6 17h.01"/>',
		'cloud'         => '<path d="M18 10h-1.3A8 8 0 1 0 9 20h9a5 5 0 0 0 0-10z"/>',
		'box'           => '<path d="M21 8l-9-5-9 5v8l9 5 9-5z"/><path d="M3.3 7L12 12l8.7-5M12 22V12"/>',
		'external-link' => '<path d="M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6M15 3h6v6M10 14L21 3"/>',
		'upload'        => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M17 8l-5-5-5 5M12 3v12"/>',
		'download'      => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4M7 10l5 5 5-5M12 15V3"/>',
		'restore'       => '<path d="M3 12a9 9 0 1 0 3-6.7L3 8"/><path d="M3 3v5h5M12 7v5l3 2"/>',
		'trash'         => '<path d="M3 6h18M8 6V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2M19 6l-1 14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2L5 6M10 11v6M14 11v6"/>',
		'check-circle'  => '<path d="M22 11.1V12a10 10 0 1 1-5.9-9.1"/><path d="M22 4L12 14l-3-3"/>',
		'info'          => '<circle cx="12" cy="12" r="10"/><path d="M12 16v-4M12 8h.01"/>',
		'shield'        => '<path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/><path d="M9 12l2 2 4-4"/>',
		'hard-drive'    => '<path d="M22 12H2M5.5 5.1L2 12v6a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-6l-3.5-6.9A2 2 0 0 0 16.7 4H7.3a2 2 0 0 0-1.8 1.1z"/><path d="M6 16h.01M10 16h.01"/>',
		'mail'          => '<rect x="2" y="4" width="20" height="16" rx="2"/><path d="M22 7l-10 6L2 7"/>',
		'loader'        => '<path d="M21 12a9 9 0 1 1-6.2-8.55"/>',
		'send'          => '<path d="M22 2L11 13M22 2l-7 20-4-9-9-4z"/>',
		// Two arrows chasing each other round a circle: transfer / sync / restore. Drawn on the
		// same 24 grid as the rest, so it stays crisp at the 20 px the admin menu uses.
		'sync'          => '<path d="M21 3v6h-6"/><path d="M3 21v-6h6"/><path d="M20.5 9A9 9 0 0 0 5.6 5.6L3 8M3.5 15a9 9 0 0 0 14.9 3.4L21 16"/>',
		'check'         => '<path d="M20 6L9 17l-5-5"/>',
		'clock'         => '<circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/>',
		'layers'        => '<path d="M12 2L2 7l10 5 10-5-10-5zM2 17l10 5 10-5M2 12l10 5 10-5"/>',
		'plug'          => '<path d="M12 22v-5M9 8V2M15 8V2M18 8v5a4 4 0 0 1-4 4h-4a4 4 0 0 1-4-4V8z"/>',
		'palette'       => '<circle cx="13.5" cy="6.5" r=".5"/><circle cx="17.5" cy="10.5" r=".5"/><circle cx="8.5" cy="7.5" r=".5"/><circle cx="6.5" cy="12.5" r=".5"/><path d="M12 2C6.5 2 2 6.5 2 12s4.5 10 10 10c.9 0 1.5-.7 1.5-1.5 0-.4-.2-.8-.4-1.1-.3-.3-.4-.7-.4-1.1 0-.8.7-1.5 1.5-1.5H16c3.3 0 6-2.7 6-6 0-4.9-4.5-9-10-9z"/>',
		'image'         => '<rect x="3" y="3" width="18" height="18" rx="2"/><circle cx="8.5" cy="8.5" r="1.5"/><path d="M21 15l-5-5L5 21"/>',
		'power'         => '<path d="M18.4 6.6a9 9 0 1 1-12.8 0M12 2v10"/>',
		'alert'         => '<path d="M10.3 3.9L1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0zM12 9v4M12 17h.01"/>',
		'database'      => '<ellipse cx="12" cy="5" rx="9" ry="3"/><path d="M3 5v14c0 1.7 4 3 9 3s9-1.3 9-3V5M3 12c0 1.7 4 3 9 3s9-1.3 9-3"/>',
	);

	/** @var array<string,string> Filled brand glyphs (viewBox 0 0 24 24). */
	private const BRAND = array(
		'whatsapp' => '<path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413z"/>',
	);

	/**
	 * Markup for one icon. Decorative by default (hidden from screen readers); pass a
	 * label for an icon that carries meaning on its own.
	 *
	 * @param string $name  Key from the tables above.
	 * @param string $class Extra CSS classes.
	 * @param string $label Accessible name; empty for decorative icons.
	 */
	public static function get( string $name, string $class = '', string $label = '' ): string {
		$brand = isset( self::BRAND[ $name ] );
		$inner = $brand ? self::BRAND[ $name ] : ( self::OUTLINE[ $name ] ?? '' );
		if ( '' === $inner ) {
			return '';
		}

		$paint = $brand
			? 'fill="currentColor"'
			: 'fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"';
		$a11y  = '' === $label ? 'aria-hidden="true" focusable="false"' : 'role="img" aria-label="' . esc_attr( $label ) . '"';

		return sprintf(
			'<svg class="om-icon%s" viewBox="0 0 24 24" width="20" height="20" %s %s>%s</svg>',
			'' === $class ? '' : ' ' . esc_attr( $class ),
			$paint,
			$a11y,
			$inner
		);
	}

	/**
	 * Prints an icon. Kept separate from get() so templates read as a plain echo and the
	 * escaping decision lives in one place.
	 */
	public static function render( string $name, string $class = '', string $label = '' ): void {
		echo self::get( $name, $class, $label ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- static markup from this class; the only variables are escaped above.
	}

	/** The icon's resting colour in the admin menu: the plugin's signature emerald. */
	public const MENU_COLOR = '#10b981';

	/** Its colour on the brand-coloured active or hover background. */
	public const MENU_COLOR_ACTIVE = '#ffffff';

	/**
	 * A standalone SVG with its colour fixed, as a URL-encoded data URI for use in CSS.
	 *
	 * Deliberately not base64. WordPress repaints every base64 SVG menu icon in the admin
	 * colour scheme's grey (wp-admin/js/svg-painter.js), which is exactly what makes a plugin
	 * icon look dull. An icon supplied as plain URL-encoded text is left alone, so its colour
	 * is the one chosen here.
	 *
	 * @param string $name  Outline icon name.
	 * @param string $color Any CSS colour that is safe inside an SVG attribute.
	 * @param string $width Stroke width on the 24 grid.
	 */
	public static function dataUri( string $name, string $color, string $width = '2.2' ): string {
		if ( ! isset( self::OUTLINE[ $name ] ) || 1 !== preg_match( '/^#[0-9a-f]{3,8}$/i', $color ) ) {
			return '';
		}

		$svg = sprintf(
			'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="%s" stroke-width="%s" stroke-linecap="round" stroke-linejoin="round">%s</svg>',
			$color,
			(float) $width,
			self::OUTLINE[ $name ]
		);

		return 'data:image/svg+xml,' . rawurlencode( $svg );
	}

	/**
	 * The admin-menu icon at rest: the sync loop in emerald.
	 */
	public static function menuIcon(): string {
		return self::dataUri( 'sync', self::MENU_COLOR );
	}

	/**
	 * The same icon in white, for the active and hover states, where the menu item has a
	 * brand-coloured background and an emerald icon would disappear into it.
	 */
	public static function menuIconActive(): string {
		return self::dataUri( 'sync', self::MENU_COLOR_ACTIVE );
	}
}
