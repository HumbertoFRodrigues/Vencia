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

if ($versao !== '' && $versao !== trim((string) @file_get_contents($carimbo))) {
    foreach (['packages.php', 'services.php', 'config.php', 'events.php'] as $ficheiro) {
        @unlink(__DIR__.'/cache/'.$ficheiro);
    }
    foreach (glob(__DIR__.'/cache/routes-*.php') ?: [] as $ficheiro) {
        @unlink($ficheiro);
    }

    @file_put_contents($carimbo, $versao);
}
