<?php

use League\Container\Container;

return function (Container $container) {
    $container->addShared('settings', [
        // Renderer settings
        'renderer' => [
            'template_path' => __DIR__ . '/../templates/',
        ],

        // Redis settings
        'redis' => [
            'host' => 'localhost',
            'port' => 6379,
        ],

        // Monolog settings
        'logger' => [
            'name' => 'cloud',
            'path' => (isset($_ENV['docker']) || (defined('DEV_SERVER') && DEV_SERVER)) ?
                'php://stderr' : __DIR__ . '/../logs/app.log',
            'level' => \Monolog\Logger::DEBUG,
        ],

        // Dropbox settings
        'dropbox' => [
          'provider' => 'dropbox',
          'client_id' => '6cbetq3f5lfi8nd',
          'client_secret' => getenv('DROPBOX_SECRET'),
        ],

        // Box settings
        'box' => [
          'provider' => 'box',
          'client_id' => 'ep9cz17to1wakzqbq2a5jn5u01b0omxw',
          'client_secret' => getenv('BOX_SECRET'),
        ],

        // Google Drive settings
        'gdrive' => [
          'provider' => 'gdrive',
          'client_id' => '201747806507-m6mclc7ijtp0v1fbj2qqehrdoh3uhofp.apps.googleusercontent.com',
          'client_secret' => getenv('GOOGLE_DRIVE_SECRET'),
        ],

        // Onedrive settings
        'onedrive' => [
          'provider' => 'onedrive',
          'client_id' => '12c88b6d-3037-4c0c-9076-cc4205cfb1d0',
          'client_secret' => getenv('ONEDRIVE_SECRET'),
        ],
    ]);
};

// vim: expandtab tabstop=4 shiftwidth=4 softtabstop=4
