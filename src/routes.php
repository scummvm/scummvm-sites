<?php

// This whole app is used by ScummVM starting with version 2.1.0

return function (\Slim\App $app) {
    // This route is used for ScummVM between 2.5.0 and 2.9.1 included.
    // Before and afterwards, ScummVM points directly to the proper provider except when the platform
    // is not able to browse the net, in this case the user can end up here.
    $app->get('/', 'controller:index');
    // This route is used for ScummVM up to 2.7.0 for token request and as a return URI from providers for all versions
    $app->get('/{cloud}', 'controller:token')->setName('redirect_uri');
    // This route is used for ScummVM 2.7.1 and onwards to request a token
    $app->get('/{cloud}/271', 'controller:token271');
    // This route is used for ScummVM up to 2.7.0 to get the returned access token
    $app->get('/{cloud}/token/{shortcode}', 'controller:shortCode');
    // This route is used to refresh the access tokens
    $app->get('/{cloud}/refresh', 'controller:refresh');
};

// vim: expandtab tabstop=4 shiftwidth=4 softtabstop=4
