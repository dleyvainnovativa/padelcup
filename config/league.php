<?php

return [
    /*
    |--------------------------------------------------------------------------
    | League subdomain
    |--------------------------------------------------------------------------
    | The host the public team-league pages are served on, e.g. "liga.voleo.mx".
    | Leave empty to disable the subdomain route group (useful in local dev or
    | until the subdomain is pointed at this app in the hosting panel).
    |
    | For auth/session to work across the subdomain, set SESSION_DOMAIN to the
    | parent domain (e.g. ".voleo.mx") so the session cookie is shared.
    */
    'domain' => env('LEAGUE_DOMAIN', ''),
];
