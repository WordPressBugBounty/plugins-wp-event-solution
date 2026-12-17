<?php

namespace Eventin\SiteTemplates;

defined( 'ABSPATH' ) || exit;

use Eventin\Abstracts\Provider;

/**
 * Site Templates: demo site import through the bundled Theme Manager SDK.
 *
 * @package Eventin\SiteTemplates
 */
class SiteTemplatesProvider extends Provider {
    /**
     * Holds classes that should be instantiated
     *
     * @var array
     */
    protected $services = [
        SiteTemplates::class,
    ];
}
