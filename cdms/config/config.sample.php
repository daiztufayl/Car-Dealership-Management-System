<?php
// Example only. setup.sh writes the real file to /etc/cdms/config.php
// (outside the web root, owner root, readable by the web server group only).
return [
    'db' => [
        'host'  => '127.0.0.1',
        'name'  => 'car_dealership_db',
        'ca'    => '/etc/mysql/cdms-tls/ca.pem',
        'accounts' => [            // one MySQL account per application role
            'auth'          => ['cdms_auth',  'CHANGE_ME'],
            'Sales Staff'   => ['cdms_sales', 'CHANGE_ME'],
            'Administrator' => ['cdms_admin', 'CHANGE_ME'],
        ],
    ],
    'data_key'  => 'BASE64_32_BYTES',  // AES-256-GCM key for customer data
    'index_key' => 'BASE64_32_BYTES',  // HMAC key for exact-match search
];
