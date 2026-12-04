<?php
/**
 * Contract for a Nodebook module.
 *
 * A module is an optional part of Nodebook that only loads when someone switches it on
 * under Nodebook → Modules. Modules can come from Nodebook itself or from an add-on
 * (an add-on). Extend Nodebook_Module_Base rather than implementing this
 * directly: it gives you no-op defaults and helpers for tables and options.
 *
 * @package Nodebook
 */

defined( 'ABSPATH' ) || exit;

interface Nodebook_Module {

	/**
	 * Runs on every request while the module is switched on. Add your hooks here.
	 * Keep it cheap: check is_admin() or the request type before loading anything heavy.
	 */
	public function boot();

	/**
	 * Creates or upgrades the module's tables and options. Runs when the module is switched on
	 * and whenever its version changes. Must be safe to run more than once.
	 */
	public function install();

	/**
	 * Runs when the module is switched off (or Nodebook is deactivated). Clear scheduled
	 * tasks here. Keep the data: switching the module back on should bring everything back.
	 */
	public function deactivate();

	/**
	 * Removes everything the module stored: tables, options, scheduled tasks. Runs only when
	 * someone chooses "Delete its data" for a switched-off module.
	 */
	public function uninstall();
}
