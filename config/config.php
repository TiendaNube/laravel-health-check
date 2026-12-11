<?php

return array(

    /*
     * HTTP routes (GET {prefix} and GET {prefix}/{check}).
     *
     * They are OFF by default: the index lists the names of your database
     * connections, disks and internal services, and every request to a check
     * hits the real backend. If you turn them on, put them behind your own
     * authentication or network restriction through 'middleware'.
     */
    'routes' => array(
        'enabled' => env('HEALTH_CHECK_ROUTES_ENABLED', false),
        'prefix' => 'monitor/health',
        // e.g. ['auth.basic', 'throttle:60,1'] or your own IP allow-list middleware
        'middleware' => array('throttle:60,1'),
    ),

    /*
     * Seconds a check result is reused by the HTTP routes, so that the request
     * rate does not translate one to one into backend work. 0 disables reuse.
     */
    'cache_ttl' => 30,

    /*
     * Lease, in seconds, of the lock that stops concurrent callers from running
     * the same check at once. Keep it above the slowest check; checks with
     * their own time bound (webservice) get a longer lease automatically.
     */
    'lock_seconds' => 60,

    'checks' => array(
        // true will test default db, connection name(s) will test that conn
        'database' => true,
        // enter the key names of any of your configured filesystems
        'filesystem' => array('cdn'),
        'framework' => true,
        // Outbound HTTP check. Requires guzzlehttp/guzzle ^7.
        // 'webservice' => [
        //     'my-api' => [
        //         'url' => 'https://api.example.com/status',
        //         'connect_timeout' => 2,   // seconds
        //         'timeout' => 5,           // seconds, whole request
        //         'max_bytes' => 1048576,   // response bytes read at most
        //         'allow_redirects' => false,
        //         'check' => function ($response) {
        //             return $response->getStatusCode() === 200;
        //         },
        //     ],
        // ],
        // Sends a real email, at most once every 'interval' seconds; other
        // calls reuse the last result. Needs a shared cache store.
        // 'mail' => [
        //     'default' => [
        //         'email' => 'healthcheck@example.com',
        //         'method' => 'send',  // 'send' or 'queue'
        //         'interval' => 3600,
        //     ],
        // ],
    ),
);
