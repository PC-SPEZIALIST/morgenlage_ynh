#!/bin/sh
# Holt die neueste fertige Version der Morgenlage: den höchsten Tag wie v1.2.3, der auf main liegt.
# Läuft stündlich per Cron als root und über „Jetzt aktualisieren“ in den Einstellungen der App.
#   --still   für Cron: schweigt, solange der Code noch nie geholt wurde, und prüft eine abgelehnte Version nicht erneut
# Als root läuft hier nur Git. Code aus dem Repo führt immer der App-Benutzer aus.
set -eu
umask 022
PATH=$PATH:/usr/sbin:/sbin
export LC_ALL=C.UTF-8

basis=${MORGENLAGE_BASIS:-__INSTALL_DIR__}
geheim=${MORGENLAGE_GEHEIM:-/etc/__APP__}
quelle=${MORGENLAGE_QUELLE:-__REPO_URL__}
benutzer=${MORGENLAGE_BENUTZER:-__APP__}
php=${MORGENLAGE_PHP:-php__PHP_VERSION__}

case "$*" in
    '') still='' ;;
    --still) still=1 ;;
    *) echo "Aufruf: $0 [--still]" >&2; exit 2 ;;
esac
fehler() { echo "Morgenlage: $*" >&2; exit 1; }
als_app() { if [ "$(id -u)" = 0 ]; then runuser -u "$benutzer" -- "$@"; else "$@"; fi; }

# -o: Hintergrundprozesse von Git dürfen die Sperre nicht erben, sonst fällt der nächste Lauf still aus.
if [ -z "${MORGENLAGE_GESPERRT:-}" ]; then
    export MORGENLAGE_GESPERRT=1
    if [ -n "$still" ]; then exec flock -o -n -E 0 "$basis/.sperre" "$0" "$@"; fi
    exec flock -o -w 60 "$basis/.sperre" "$0" "$@"
fi

# Nur der eigene Schlüssel und nur der fest hinterlegte Server von GitHub.
export GIT_SSH_COMMAND="ssh -F /dev/null -i '$geheim/deploy_ed25519' -o IdentitiesOnly=yes -o BatchMode=yes -o ConnectTimeout=20 -o StrictHostKeyChecking=yes -o UserKnownHostsFile='$basis/paket/github_known_hosts' -o GlobalKnownHostsFile=/dev/null"
export GIT_TERMINAL_PROMPT=0

probe=$(mktemp -d)
trap 'rm -rf "$probe" "$basis/code.neu"' EXIT
chmod 755 "$probe"

code=$basis/code erster=''
if [ -d "$code" ]; then
    timeout 300 git -C "$code" fetch --quiet --tags "$quelle" +refs/heads/main:refs/remotes/origin/main 2> "$probe/ausgabe" \
        || { tail -n 5 "$probe/ausgabe" >&2; fehler "Abruf von GitHub fehlgeschlagen."; }
    alt=$(git -C "$code" rev-parse HEAD)
else
    erster=1 alt='' code=$basis/code.neu
    rm -rf "$code"
    if ! timeout 300 git clone --quiet --no-checkout "$quelle" "$code" 2> "$probe/ausgabe"; then
        [ -z "$still" ] || exit 0
        tail -n 5 "$probe/ausgabe" >&2
        fehler "GitHub gibt den Code nicht heraus. Ist der Deploy Key eingetragen?"
    fi
fi

version=$(git -C "$code" tag --list 'v*' --merged origin/main --sort=-version:refname | grep -Ex 'v[0-9]+\.[0-9]+\.[0-9]+' | head -n 1)
[ -n "$version" ] || fehler "Auf main gibt es noch keine Version."
neu=$(git -C "$code" rev-parse "$version^{commit}")
if [ "$neu" = "$alt" ]; then
    # Die abgelehnte Version kann inzwischen zurückgezogen sein.
    rm -f "$basis/abgelehnt"
    [ -n "$still" ] || echo "Morgenlage: $version ist aktuell."
    exit 0
fi

# Datei „abgelehnt“: erste Zeile Commit, danach der Grund für die Anzeige in den Einstellungen.
if [ -n "$still" ] && [ "$(head -n 1 "$basis/abgelehnt" 2>/dev/null)" = "$neu" ]; then exit 0; fi
ablehnen() {
    if [ -n "$erster" ]; then laeuft="Die Morgenlage läuft noch nicht."; else laeuft="Es läuft weiter: $(git -C "$code" describe --tags --always "$alt")."; fi
    printf '%s\n%s\n' "$neu" "$version abgelehnt, $1. $laeuft" > "$basis/abgelehnt"
    tail -n 20 "$probe/ausgabe" >&2
    fehler "$version abgelehnt, $1. $laeuft"
}

[ -n "$erster" ] || [ -z "$(git -C "$code" status --porcelain --untracked-files=no)" ] \
    || fehler "In $code wurden Dateien von Hand geändert, $version wird nicht eingespielt."

# Erst neben dem laufenden Stand prüfen, mit dem PHP dieses Servers.
git -C "$code" archive --output="$probe/version.tar" "$neu"
mkdir "$probe/code"
tar -xf "$probe/version.tar" -C "$probe/code"
als_app "$php" "$probe/code/tests/run.php" > "$probe/ausgabe" 2>&1 || ablehnen "die Tests schlagen fehl"

git -C "$code" checkout --quiet --detach "$neu"
ln -sfn "$geheim/lokal.php" "$code/config/lokal.php"
if ! als_app "$php" "$code/bin/aktualisieren.php" --status > "$probe/ausgabe" 2>&1; then
    [ -n "$erster" ] || git -C "$code" checkout --quiet --detach "$alt"
    ablehnen "sie startet mit den Einstellungen dieses Servers nicht"
fi
[ -z "$erster" ] || mv "$code" "$basis/code"
# Ab jetzt zeigt der Webserver die Morgenlage statt der Hinweisseite.
ln -sfn code/public "$basis/www.neu"
mv -T "$basis/www.neu" "$basis/www"
rm -f "$basis/abgelehnt"
echo "Morgenlage: $version ist eingespielt."
