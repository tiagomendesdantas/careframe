<?php
/**
 * A destination for CRM events.
 *
 * @package Careframe
 */

namespace Careframe\Crm;

defined( 'ABSPATH' ) || exit;

interface Connector {

	/**
	 * Short machine name stored with each queued delivery, for example "webhook".
	 */
	public function id(): string;

	/**
	 * Name shown to staff.
	 */
	public function label(): string;

	/**
	 * True when the owner switched this connector on and it has what it needs to send.
	 */
	public function is_enabled(): bool;

	/**
	 * Send one envelope.
	 *
	 * The error string is stored in the delivery log, so it must never quote the payload or the
	 * remote response body.
	 *
	 * @param array $envelope See docs/crm.md.
	 * @return array{ok:bool,code:int,error:string,retry:bool} Optionally 'skipped' => true when the
	 *                                                          connector had nothing to send.
	 */
	public function deliver( array $envelope ): array;
}
