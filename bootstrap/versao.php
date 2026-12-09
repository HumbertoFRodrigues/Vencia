<?php

/*
 * After an update is extracted over the app (hosting without a terminal),
 * Laravel's cached package and service lists still describe the previous
 * vendor/. The VERSAO file shipped in each update ZIP tells one release from
 * the next: when it changes, those caches are dropped and Laravel rebuilds
 * them on this same request. Without a VERSAO file (local development) this
 * does nothing.
 */

$versao = trim((string) @file_get_contents(dirname(__DIR__).'/VERSAO'));
$carimbo = __DIR__.'/cache/.versao';

// The stamp is written first: if it cannot be (folder not writable), nothing is deleted, so a
// server can never end up dropping and rebuilding these caches on every single request.
if ($versao !== '' && $versao !== trim((string) @file_get_contents($carimbo)) && @file_put_contents($carimbo, $versao, LOCK_EX) !== false) {
    foreach (['packages.php', 'services.php', 'config.php', 'events.php'] as $ficheiro) {
        @unlink(__DIR__.'/cache/'.$ficheiro);
    }
    foreach (glob(__DIR__.'/cache/routes-*.php') ?: [] as $ficheiro) {
        @unlink($ficheiro);
    }
}
