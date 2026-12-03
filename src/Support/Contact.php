<?php

namespace MigrateX\Support;

/**
 * Where users reach the developer: the support channels shown in the sidebar and the
 * address feedback is mailed to. One place, so the screens and the handler never disagree.
 * Each can be overridden with a filter, for a fork or an agency that supports its own sites.
 */
final class Contact {

	public const EMAIL           = 'haroonjameel111@gmail.com';
	public const WHATSAPP_NUMBER = '923044088033';
	public const WHATSAPP_LABEL  = '+92 304 4088033';

	/**
	 * Who receives feedback sent from the form.
	 */
	public static function recipient(): string {
		$address = (string) apply_filters( 'migratex_feedback_recipient', self::EMAIL );

		return is_email( $address ) ? $address : self::EMAIL;
	}

	/**
	 * The channels listed in the sidebar.
	 *
	 * @return array<string,array{icon:string,label:string,detail:string,url:string,external:bool}>
	 */
	public static function channels(): array {
		$channels = array(
			'whatsapp' => array(
				'icon'     => 'whatsapp',
				'label'    => __( 'Chat on WhatsApp', 'migratex' ),
				'detail'   => self::WHATSAPP_LABEL,
				'url'      => 'https://wa.me/' . self::WHATSAPP_NUMBER,
				'external' => true,
			),
			'email'    => array(
				'icon'     => 'mail',
				'label'    => self::EMAIL,
				'detail'   => __( 'Email support', 'migratex' ),
				'url'      => 'mailto:' . self::EMAIL,
				'external' => false,
			),
		);

		return (array) apply_filters( 'migratex_contact_channels', $channels );
	}
}
