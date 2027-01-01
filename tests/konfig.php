<?php
declare(strict_types=1);

// Prüft conf/konfig.php in einem Wegwerfordner. Braucht kein YunoHost: php tests/konfig.php

$ordner = sys_get_temp_dir() . '/konfig-' . bin2hex(random_bytes(6));
mkdir($ordner, 0700);
register_shutdown_function(static function () use ($ordner): void {
    array_map(unlink(...), glob("$ordner/*") ?: []);
    rmdir($ordner);
});
$gruppe = posix_getgrgid(posix_getegid())['name'];

/** @return array{int, string} Exit-Code und Ausgabe */
$konfig = static function (array $argumente, array $umgebung = [], string $eingabe = '') use ($ordner): array {
    $prozess = proc_open([PHP_BINARY, dirname(__DIR__) . '/conf/konfig.php', ...$argumente],
        [['pipe', 'r'], ['pipe', 'w'], ['redirect', 1]], $rohre, null, ['MORGENLAGE_GEHEIM' => $ordner] + $umgebung + getenv());
    fwrite($rohre[0], $eingabe);
    fclose($rohre[0]);
    $ausgabe = (string) stream_get_contents($rohre[1]);
    return [proc_close($prozess), $ausgabe];
};
$fehler = 0;
$gleich = static function (string $name, mixed $soll, mixed $ist) use (&$fehler): void {
    $gut = $soll === $ist;
    $fehler += $gut ? 0 : 1;
    echo $gut ? "ok      $name\n" : "FEHLER  $name: erwartet " . var_export($soll, true) . ', bekommen ' . var_export($ist, true) . "\n";
};
$enthaelt = static fn(string $name, string $teil, string $text) => $gleich($name, true, str_contains($text, $teil) ?: $text);
$lokal = static function () use ($konfig, $ordner, $gruppe, $gleich): array {
    $gleich('lokal.php wird geschrieben', [0, ''], $konfig(['schreiben', 'morgenlage.example.com', '/daten', $gruppe]));
    return require "$ordner/lokal.php";
};

$konfig(['erstwerte', 'morgenlage.example.com']);
$werte = $lokal();
$gleich('Adresse und Datenbank', ['https://morgenlage.example.com/', '/daten/morgenlage.sqlite'], [$werte['adresse'], $werte['datenbank']]);
$gleich('Absender kommt aus der übergeordneten Domain', 'Morgenlage <morgenlage@example.com>', $werte['newsletter_absender']);
$gleich('Zufälliger Anmeldeschlüssel für NAS', 48, strlen($werte['zugang']['nas']['schluessel']));
$gleich('Ohne Änderung keine Schalter', false, isset($werte['simulieren']) || isset($werte['abgeschaltet']));
$konfig(['erstwerte', 'anders.example.org']);
$gleich('Erstwerte überschreiben nichts', $werte['zugang'], $lokal()['zugang']);
$gleich('Nur root liest die Ablage', '0600', substr(sprintf('%o', fileperms("$ordner/einstellungen.json")), -4));
$gleich('Die App liest lokal.php', '0640', substr(sprintf('%o', fileperms("$ordner/lokal.php")), -4));

$schluessel = 'ab+cd{ef}/&%="\'$x\\y';
$gleich('Schlüssel mit Sonderzeichen', [0, ''], $konfig(['setzen', 'docbee_token'], ['docbee_token' => $schluessel]));
$gleich('Er kommt unverändert an', $schluessel, $lokal()['zugang']['docbee']['token']);
$ausgabe = $konfig(['anzeigen', 'docbee_token'])[1];
$gleich('Er wird nie angezeigt', false, str_contains($ausgabe, 'ab+cd'));
$enthaelt('Nur dass er da ist', 'Gespeichert.', $ausgabe);
foreach (['', 'None'] as $leer) {
    $konfig(['setzen', 'docbee_token'], ['docbee_token' => $leer]);
    $gleich("Leer („{$leer}“) lässt den Schlüssel stehen", $schluessel, $lokal()['zugang']['docbee']['token']);
}

foreach ([
    ['docbee_url', 'https://firma.docbee.com/', true], ['docbee_url', 'http://firma.docbee.com', false], ['docbee_url', 'https://firma.docbee.com/api', false],
    ['kuma_url', 'https://status.example.com/kuma', true], ['docbee_token', 'mit leer', false], ['docbee_token', "a\nb", false], ['docbee_token', 'schlüssel', false],
    ['exchange_tenant', "x'); phpinfo();//", false], ['newsletter_absender', 'Morgenlage <a@example.com>', true], ['newsletter_absender', "a@example.com\nBcc: b@example.com", false],
    ['newsletter_absender', 'kaputt', false], ['newsletter_domains', 'Example.com; @example.org', true], ['newsletter_domains', 'example', false],
    ['cvss_ab', '7,5', true], ['cvss_ab', '11', false], ['cvss_ab', '', true],
    ['umami_url', 'https://umami.example.com', true], ['umami_url', 'http://umami.example.com', false], ['umami_website', '<script>', false],
    ['umami_link', 'https://umami.example.com/share/AbC_1-2', true], ['umami_link', 'https://example.com/stat/share/AbC/overview', true], ['umami_link', 'https://umami.example.com/websites/1', false], ['umami_link', 'http://umami.example.com/share/AbC', false],
    ['umami_link', 'https://umami.example.com/share/AbC, https://umami.example.com/share/DeF', true], ['umami_link', 'https://umami.example.com/share/AbC, falsch', false],
] as [$feld, $wert, $gueltig]) {
    $text = $konfig(['pruefen', $feld], [$feld => $wert])[1];
    $gleich("$feld " . json_encode($wert, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . ($gueltig ? ' passt' : ' passt nicht'), $gueltig, $text === '');
}
$gleich('Ungültiges wird auch ohne Prüfung nicht gespeichert', 1, $konfig(['setzen', 'docbee_url'], ['docbee_url' => 'http://x'])[0]);

foreach (['newsletter_domains' => 'Example.com; @example.org, example.com', 'cvss_ab' => '7,5', 'hannover_de' => 'True', 'teamlage_beispiel' => '0'] as $feld => $wert) {
    $konfig(['setzen', $feld], [$feld => $wert]);
}
$werte = $lokal();
$gleich('Domains als Liste', ['example.com', 'example.org'], $werte['newsletter_domains']);
$gleich('CVSS mit Komma', 7.5, $werte['cvss_ab']);
$gleich('Umgelegte Schalter leeren die Listen', [[], []], [$werte['simulieren'], $werte['abgeschaltet']]);

$konfig(['setzen', 'umami_url'], ['umami_url' => 'https://umami.example.com']);
$konfig(['setzen', 'umami_website'], ['umami_website' => 'af84-1d35']);
$gleich('Umami', ['url' => 'https://umami.example.com', 'website' => 'af84-1d35'], $lokal()['umami'] ?? null);
$konfig(['setzen', 'umami_url'], ['umami_url' => '']);
$konfig(['setzen', 'umami_website'], ['umami_website' => '']);
$gleich('Leere Felder schalten Umami ab', false, isset($lokal()['umami']));
$konfig(['setzen', 'umami_link'], ['umami_link' => 'https://umami.example.com/share/AbC']);
$gleich('Freigabelink', 'https://umami.example.com/share/AbC', $lokal()['zugang']['umami']['link'] ?? null);
$konfig(['setzen', 'umami_link'], ['umami_link' => "https://u.example/share/AbC;https://u.example/share/abc https://u.example/share/AbC,"]);
$gleich('Mehrere Freigabelinks, doppelte nur einmal', 'https://u.example/share/AbC, https://u.example/share/abc', $lokal()['zugang']['umami']['link']);
$konfig(['entfernen', 'umami']);
$gleich('Freigabelink entfernt', false, isset($lokal()['zugang']['umami']));

$gleich('Zugang entfernen', 0, $konfig(['entfernen', 'docbee'])[0]);
$gleich('Er ist weg, der Rest bleibt', ['nas', 'nsight'], array_values(array_intersect(['docbee', 'nas', 'nsight'], array_keys($lokal()['zugang']))));
$gleich('NAS-Schlüssel lässt sich so nicht entfernen', 1, $konfig(['entfernen', 'nas'])[0]);
$konfig(['nas-schluessel']);
$gleich('Neuer NAS-Schlüssel', false, $lokal()['zugang']['nas'] === $werte['zugang']['nas']);

$ausgabe = $konfig(['text', 'liste'], [], "NAS <img src=x onerror=alert(1)> `x` &amp;\n")[1];
$gleich('Gerätenamen ohne HTML und Markdown', 'ask: "```\\nNAS img src=x onerror=alert(1) x amp;\\n```"' . "\n", $ausgabe);
$enthaelt('Leere Auswahl', 'keins', $konfig(['text', 'auswahl'])[1]);
$gleich('Unbekannter Aufruf', 1, $konfig(['quatsch'])[0]);

echo $fehler === 0 ? "\nAlles in Ordnung.\n" : "\n$fehler Fehler.\n";
exit($fehler === 0 ? 0 : 1);
