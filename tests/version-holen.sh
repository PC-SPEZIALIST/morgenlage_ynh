#!/bin/sh
# Prüft conf/version-holen.sh gegen ein nachgebautes Repo der Morgenlage. Braucht weder YunoHost noch Zugang zum Code.
set -eu
quelle=$(cd "$(dirname "$0")/.." && pwd)/conf/version-holen.sh
t=$(mktemp -d)
trap 'rm -rf "$t"' EXIT
export GIT_CONFIG_GLOBAL=/dev/null GIT_AUTHOR_NAME=t GIT_AUTHOR_EMAIL=t@t GIT_COMMITTER_NAME=t GIT_COMMITTER_EMAIL=t@t
export MORGENLAGE_BASIS="$t/server" MORGENLAGE_GEHEIM="$t/geheim" MORGENLAGE_QUELLE="$t/quelle" MORGENLAGE_PHP=php
MORGENLAGE_BENUTZER=$(id -un)
export MORGENLAGE_BENUTZER
mkdir -p "$t/server/paket" "$t/server/platzhalter" "$t/geheim"
chmod 755 "$t"
ln -s platzhalter "$t/server/www"
echo '<?php return [];' > "$t/geheim/lokal.php"
skript=$t/server/paket/version-holen.sh
cp "$quelle" "$skript"
chmod +x "$skript"

ok() { echo "ok      $1"; }
schlecht() { echo "FEHLER  $1"; exit 1; }
pruefe() { # Name, erwarteter Code, erwartete Version ('' heißt: kein Code), Text in der Ausgabe ('' heißt: still)
    name=$1 code=$2 stand=$3 text=$4; shift 4
    set +e; aus=$("$skript" "$@" 2>&1); ist=$?; set -e
    if [ -d "$t/server/code" ]; then da=$(git -C "$t/server/code" describe --tags --always) www=code/public; else da='' www=platzhalter; fi
    [ "$ist" = "$code" ] && [ "$da" = "$stand" ] || schlecht "$name: Code $ist, Stand $da, Ausgabe: $aus"
    if [ -n "$text" ]; then echo "$aus" | grep -qF "$text" || schlecht "$name: Ausgabe: $aus"; else [ -z "$aus" ] || schlecht "$name: nicht still: $aus"; fi
    [ "$(readlink "$t/server/www")" = "$www" ] || schlecht "$name: www zeigt auf $(readlink "$t/server/www")"
    [ ! -e "$t/server/code.neu" ] || schlecht "$name: code.neu liegt noch da"
    ok "$name"
}
abgelehnt() { grep -qF "$1" "$t/server/abgelehnt" && ok "Grund steht in der Übersicht" || schlecht "Grund fehlt in der Übersicht"; }
stand() { # Tag, Code der Tests, Code des Starts
    printf '<?php echo "Testausgabe\\n"; exit(%s);' "$2" > tests/run.php; printf '<?php exit(%s); // %s' "$3" "$1" > bin/aktualisieren.php
    git add -A; git commit -qm "$1"; [ "$1" = ohne ] || git tag -a "$1" -m "$1"
}

pruefe "Kein Zugang: verständliche Meldung" 1 '' "Ist der Deploy Key eingetragen?"
pruefe "Kein Zugang: Cron schweigt" 0 '' '' --still

git init -q -b main "$t/quelle"
cd "$t/quelle"
mkdir bin tests public config
echo '<?php' > public/index.php; echo '<?php return [];' > config/config.php; echo /config/lokal.php > .gitignore
stand ohne 0 0
pruefe "Ohne Version passiert nichts" 1 '' "noch keine Version"
stand v0.8.0 1 0
pruefe "Erste Version mit roten Tests: Hinweisseite bleibt" 1 '' "Die Morgenlage läuft noch nicht."
abgelehnt "v0.8.0 abgelehnt"
stand v0.8.1 0 1
pruefe "Erste Version startet nicht: Hinweisseite bleibt" 1 '' "startet mit den Einstellungen dieses Servers nicht"
stand v0.9.0 0 0
pruefe "Erste Version" 0 v0.9.0 "v0.9.0 ist eingespielt"
[ ! -e "$t/server/abgelehnt" ] && [ "$(readlink "$t/server/code/config/lokal.php")" = "$t/geheim/lokal.php" ] && ok "Einstellungen sind verbunden" || schlecht "Einstellungen fehlen"
pruefe "Nichts Neues" 0 v0.9.0 "v0.9.0 ist aktuell"
pruefe "Nichts Neues: Cron schweigt" 0 v0.9.0 '' --still

stand v0.10.0 0 0
flock "$t/server/.sperre" sleep 2 & sleep 0.3
pruefe "Läuft schon ein Update, macht Cron nichts" 0 v0.9.0 '' --still
wait
stand ohne 1 1
pruefe "0.10 ist neuer als 0.9, main ohne Tag zählt nicht" 0 v0.10.0 "v0.10.0 ist eingespielt" --still
git tag v1.0.0-beta
git checkout -q -b nebenan; stand v9.0.0 0 0; git checkout -q main
pruefe "Vorabversionen und Tags neben main zählen nicht" 0 v0.10.0 '' --still

stand v0.11.0 1 0
pruefe "Rote Tests: alter Stand bleibt" 1 v0.10.0 "Tests schlagen fehl" --still
abgelehnt "Es läuft weiter: v0.10.0."
pruefe "Abgelehnte Version meldet sich per Cron nur einmal" 0 v0.10.0 '' --still
pruefe "Von Hand wird sie wieder geprüft" 1 v0.10.0 "Testausgabe"
stand v0.12.0 0 1
pruefe "Startet nicht: zurück auf den alten Stand" 1 v0.10.0 "Es läuft weiter: v0.10.0"
stand v0.13.0 0 0
echo "x" >> "$t/server/code/tests/run.php"
pruefe "Von Hand geänderte Dateien werden nicht überschrieben" 1 v0.10.0 "von Hand geändert"
git -C "$t/server/code" checkout -q -- .
pruefe "Nächste gute Version" 0 v0.13.0 "v0.13.0 ist eingespielt"
[ ! -e "$t/server/abgelehnt" ] && ok "Alte Ablehnung ist weg" || schlecht "Alte Ablehnung steht noch da"
mv "$t/quelle" "$t/weg"
pruefe "GitHub nicht erreichbar" 1 v0.13.0 "Abruf von GitHub fehlgeschlagen" --still
pruefe "Unbekannte Option" 2 v0.13.0 "Aufruf:" --alles
