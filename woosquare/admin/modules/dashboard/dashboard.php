<?php
/**
 * Dashboard module bootstrap.
 *
 * @package Woosquare_Plus
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/class-woosquare-dashboard.php';
require_once __DIR__ . '/setup-wizard/class-woosquare-setup-wizard.php';

WooSquare_Dashboard::init();
WooSquare_Setup_Wizard::init();
