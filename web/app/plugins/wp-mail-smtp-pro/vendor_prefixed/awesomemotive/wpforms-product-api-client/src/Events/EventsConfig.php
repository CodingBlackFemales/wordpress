<?php

namespace WPMailSMTP\Vendor\ProductApi\Events;

/**
 * Product API Events Config.
 *
 * @since 1.0.0
 */
class EventsConfig
{
    /**
     * Capability that allows to log client-side events.
     *
     * @since 1.0.0
     *
     * @var string
     */
    private $log_events_cap;
    /**
     * Hourly request limit for events sent from the browser, 0 to share the PHP events limit.
     *
     * @since 1.4.0
     *
     * @var int
     */
    private $client_side_events_rate_limit;
    /**
     * Create a new events config instance from an array of arguments.
     *
     * @since 1.0.0
     *
     * @param array $args Arguments.
     *
     * @return self
     */
    public static function from_array(array $args)
    {
        $config = new self();
        $config->log_events_cap = $args['log_events_cap'] ?? 'manage_options';
        $config->client_side_events_rate_limit = absint($args['client_side_events_rate_limit'] ?? 0);
        return $config;
    }
    /**
     * Get the log events capability.
     *
     * @since 1.0.0
     *
     * @return string
     */
    public function get_log_events_cap()
    {
        return $this->log_events_cap;
    }
    /**
     * Get the hourly request limit for events sent from the browser.
     *
     * @since 1.4.0
     *
     * @return int 0 when browser events share the PHP events limit.
     */
    public function get_client_side_events_rate_limit()
    {
        return $this->client_side_events_rate_limit;
    }
}
