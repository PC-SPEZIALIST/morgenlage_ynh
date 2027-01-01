<?php
declare(strict_types=1);

// Verwaltet die Einstellungen aus der YunoHost-Oberfläche und schreibt daraus lokal.php. Läuft nur als root.
//   anzeigen FELD   YAML für das Eingabefeld. Gespeicherte Schlüssel gehen nie zurück an den Browser.
//   pruefen FELD    gibt einen Fehlertext aus, wenn der Wert in der Umgebungsvariable FELD nicht passt
//   setzen FELD     übernimmt den Wert aus der Umgebungsvariable FELD
//   erstwerte DOMAIN, entfernen DIENST, nas-schluessel, schreiben DOMAIN DATENVERZEICHNIS GRUPPE
//   text ART        macht aus stdin ein YAML-Feld: liste, feld, auswahl oder eine Hinweisfarbe

$ordner = getenv('MORGENLAGE_GEHEIM') ?: '/etc/morgenlage';

// Feld => [Ziel in lokal.php, Art, Vorgabe]. „geheim“ wird nie wieder angezeigt.
const FELDER = [
    'docbee_url' => ['zugang.docbee.url', 'server', ''],
    'docbee_token' => ['zugang.docbee.token', 'geheim', ''],
    'placetel_token' => ['zugang.placetel.token', 'geheim', ''],
    'nospamproxy_url' => ['zugang.nospamproxy.url', 'server', ''],
    'nospamproxy_token' => ['zugang.nospamproxy.token', 'geheim', ''],
    'exchange_tenant' => ['zugang.exchange.tenant', 'kennung', ''],
    'exchange_client_id' => ['zugang.exchange.client_id', 'kennung', ''],
    'exchange_client_secret' => ['zugang.exchange.client_secret', 'geheim', ''],
    'nsight_url' => ['zugang.nsight.url', 'server', 'https://wwwgermany1.systemmonitor.eu.com'],
    'nsight_token' => ['zugang.nsight.token', 'geheim', ''],
    'updown_token' => ['zugang.updown.token', 'geheim', ''],
    'kuma_url' => ['zugang.kuma.url', 'url', ''],
    'kuma_token' => ['zugang.kuma.token', 'geheim', ''],
    'umami_link' => ['zugang.umami.link', 'freigabe', ''],
    'timetac_account' => ['zugang.timetac.account', 'kennung', ''],
    'timetac_client_id' => ['zugang.timetac.client_id', 'kennung', ''],
    'timetac_client_secret' => ['zugang.timetac.client_secret', 'geheim', ''],
    'smtp2go_token' => ['zugang.smtp2go.token', 'geheim', ''],
    'nas_schluessel' => ['zugang.nas.schluessel', 'geheim', ''],
    'newsletter_absender' => ['newsletter_absender', 'absender', ''],
    'newsletter_domains' => ['newsletter_domains', 'domains', ''],
    'eigene_domains' => ['eigene_domains', 'domains', ''],
    'cvss_ab' => ['cvss_ab', 'cvss', ''],
    'umami_url' => ['umami.url', 'url', ''],
    'umami_website' => ['umami.website', 'kennung', ''],
    'teamlage_beispiel' => ['simulieren', 'schalter', '1'],
    'hannover_de' => ['abgeschaltet', 'schalter', '0'],
];

$fehler = static function (string $text): never {
    fwrite(STDERR, "$text\n");
    exit(1);
};
$yaml = static fn(array $felder): string => implode("\n", array_map(
    static fn(string $name, mixed $wert): string => "$name: " . json_encode($wert, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    array_keys($felder), $felder)) . "\n";
// Erst daneben schreiben, dann umbenennen: Die App sieht nie eine halbe Datei.
$speichern = static function (string $datei, string $inhalt, int $rechte, ?string $gruppe = null) use ($fehler): void {
    $neu = "$datei.neu";
    @unlink($neu);
    $alt = umask(0077);
    $ok = file_put_contents($neu, $inhalt) === strlen($inhalt);
    umask($alt);
    $ok && ($gruppe === null || chgrp($neu, $gruppe)) && chmod($neu, $rechte) && rename($neu, $datei) || $fehler("$datei lässt sich nicht schreiben.");
};

$ablage = "$ordner/einstellungen.json";
$werte = is_file($ablage) ? json_decode((string) file_get_contents($ablage), true, 4, JSON_THROW_ON_ERROR) : [];
$merken = static function (array $werte) use ($speichern, $ablage): void {
    ksort($werte);
    $speichern($ablage, json_encode($werte, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n", 0600);
};
$liste = static fn(string $wert): array => array_values(array_unique(array_filter(array_map(
    static fn(string $d): string => mb_strtolower(ltrim(trim($d), '@')), preg_split('/[\s,;]+/', $wert) ?: []), static fn(string $d): bool => $d !== '')));
$bereinigt = static function (string $feld, string $wert) use ($liste): string {
    $wert = trim($wert);
    // YunoHost übergibt leere Felder je nach Weg als leeren Text oder als „None“.
    if ($wert === 'None') {
        return '';
    }
    return match (FELDER[$feld][1]) {
        'server' => rtrim($wert, '/'),
        'domains' => implode(', ', $liste($wert)),
        // Anders als bei Domains zählt hier die Groß- und Kleinschreibung.
        'freigabe' => implode(', ', array_unique(preg_split('/[\s,;]+/', $wert, -1, PREG_SPLIT_NO_EMPTY))),
        'schalter' => in_array(strtolower($wert), ['1', 'true', 'yes', 'on'], true) ? '1' : '0',
        'cvss' => str_replace(',', '.', $wert),
        default => $wert,
    };
};
$mangel = static function (string $feld, string $wert) use ($liste): ?string {
    if ($wert === '') {
        return null;
    }
    $domain = '/^(?=.{4,253}$)([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/D';
    return match (FELDER[$feld][1]) {
        'server' => preg_match('#^https://[a-z0-9.-]+(:\d{1,5})?$#Di', $wert) ? null : 'Nur die Adresse des Servers mit https, ohne Pfad. Beispiel: https://firma.docbee.com',
        'url' => preg_match('#^https://[a-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._~/-]*)?$#Di', $wert) ? null : 'Die Adresse muss mit https beginnen.',
        'freigabe' => array_filter(explode(', ', $wert), static fn(string $l): bool => !preg_match('#^https://[a-z0-9.-]+(:\d{1,5})?(/[A-Za-z0-9._~-]+)*/share/[A-Za-z0-9_-]+(/[A-Za-z0-9._~/-]*)?$#Di', $l)) === [] ? null : 'Nur Freigabelinks aus Umami, mit Komma getrennt. Beispiel: https://umami.example.com/share/AbC123',
        'geheim' => preg_match('/^[\x21-\x7e]+$/D', $wert) ? null : 'Der Schlüssel enthält Leerzeichen, Umlaute oder Zeilenumbrüche. Bitte neu kopieren.',
        'kennung' => preg_match('/^[A-Za-z0-9._-]+$/D', $wert) ? null : 'Erlaubt sind Buchstaben, Ziffern, Punkt, Unterstrich und Bindestrich.',
        'absender' => preg_match('/^(?:[^<>@\r\n]{1,80} <([^<>@\s]+@[^<>@\s]+)>|([^<>@\s]+@[^<>@\s]+))$/Du', $wert, $m)
            && filter_var($m[2] ?? $m[1], FILTER_VALIDATE_EMAIL) ? null : 'Beispiel: Morgenlage <morgenlage@example.com>',
        'domains' => array_filter($liste($wert), static fn(string $d): bool => !preg_match($domain, $d)) === [] ? null : 'Nur Domains, mit Komma getrennt. Beispiel: example.com, example.org',
        'cvss' => is_numeric($wert) && $wert >= 0 && $wert <= 10 ? null : 'Eine Zahl von 0 bis 10.',
        default => null,
    };
};

$befehl = $argv[1] ?? '';
$feld = $argv[2] ?? '';
if (in_array($befehl, ['anzeigen', 'pruefen', 'setzen'], true)) {
    isset(FELDER[$feld]) || $fehler("Unbekanntes Feld: $feld");
    [, $art, $vorgabe] = FELDER[$feld];
    if ($befehl === 'anzeigen') {
        echo $art === 'geheim'
            ? $yaml(['value' => '', 'help' => ($werte[$feld] ?? '') === '' ? 'Noch nicht eingetragen.' : 'Gespeichert. Leer lassen, um den Schlüssel zu behalten.'])
            : $yaml(['value' => $art === 'schalter' ? ($werte[$feld] ?? $vorgabe) === '1' : $werte[$feld] ?? $vorgabe]);
        exit(0);
    }
    $wert = $bereinigt($feld, (string) getenv($feld));
    $text = $mangel($feld, $wert);
    if ($befehl === 'pruefen') {
        echo $text ?? '';
        exit(0);
    }
    $text === null || $fehler("$feld: $text");
    if ($art === 'geheim' && $wert === '') {
        exit(0);
    }
    $merken([$feld => $wert] + $werte);
    exit(0);
}
if ($befehl === 'entfernen') {
    $weg = array_filter(array_keys(FELDER), static fn(string $f): bool => str_starts_with(FELDER[$f][0], "zugang.$feld.") && $feld !== 'nas');
    $weg !== [] || $fehler("Unbekannter Dienst: $feld");
    $merken(array_diff_key($werte, array_flip($weg)));
    exit(0);
}
if ($befehl === 'erstwerte') {
    // Vorhandenes bleibt. Aus morgenlage.example.com wird der Absender morgenlage@example.com.
    $eltern = substr((string) strstr($feld, '.'), 1);
    $merken($werte + [
        'nas_schluessel' => bin2hex(random_bytes(24)),
        'newsletter_absender' => 'Morgenlage <morgenlage@' . (str_contains($eltern, '.') ? $eltern : $feld) . '>',
    ]);
    exit(0);
}
if ($befehl === 'nas-schluessel') {
    $merken(['nas_schluessel' => bin2hex(random_bytes(24))] + $werte);
    exit(0);
}
if ($befehl === 'text') {
    $text = rtrim(mb_scrub((string) stream_get_contents(STDIN), 'UTF-8'));
    // Gerätenamen schickt das NAS. In der Oberfläche darf daraus weder HTML noch Markdown werden.
    $sicher = (string) preg_replace(['/[<>&`]/', '/[^\P{C}\n]/u'], '', $text);
    echo match ($feld) {
        'liste' => $yaml(['ask' => "```\n" . ($sicher === '' ? 'Nichts vorhanden.' : $sicher) . "\n```"]),
        'feld' => $yaml(['value' => $text]),
        'auswahl' => $yaml(['value' => '', 'choices' => $sicher === '' ? ['keins'] : explode("\n", $sicher)]),
        'success', 'info', 'warning', 'danger' => $yaml(['ask' => $sicher, 'style' => $feld]),
        default => $fehler("Unbekannte Art: $feld"),
    };
    exit(0);
}
if ($befehl === 'schreiben' && count($argv) === 5) {
    [, , $domain, $daten, $gruppe] = $argv;
    $lokal = ['adresse' => "https://$domain/", 'datenbank' => "$daten/morgenlage.sqlite"];
    foreach (FELDER as $name => [$ziel, $art, $vorgabe]) {
        $wert = $werte[$name] ?? $vorgabe;
        if ($art === 'schalter') {
            // Aus einem Schalter wird die passende Liste. Ohne Änderung gilt die Vorgabe der Morgenlage.
            if ($wert !== $vorgabe) {
                $lokal[$ziel] = [];
            }
            continue;
        }
        if ($wert === '') {
            continue;
        }
        $wert = match ($art) {
            'domains' => $liste($wert),
            'cvss' => (float) $wert,
            default => $wert,
        };
        $ort = &$lokal;
        foreach (explode('.', $ziel) as $teil) {
            $ort = &$ort[$teil];
        }
        $ort = $wert;
        unset($ort);
    }
    ksort($lokal);
    $speichern("$ordner/lokal.php", "<?php\n// Geschrieben von der YunoHost-App. Änderungen hier gehen verloren, bitte in der YunoHost-Verwaltung eintragen.\nreturn " . var_export($lokal, true) . ";\n", 0640, $gruppe);
    exit(0);
}
$fehler('Unbekannter Aufruf.');
