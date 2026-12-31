#!/bin/bash

# Einstellungen, Schlüssel und lokal.php. Liegt außerhalb des Codes und wird mitgesichert.
geheim=/etc/$app
paket=$install_dir/paket

# Meldungen der NAS sind klein, größere Anfragen gibt es nicht.
php_upload_max_filesize=1M

konfig() { "php$php_version" "$paket/konfig.php" "$@"; }

# Führt ein Skript der Morgenlage als App-Benutzer aus, nie als root. Ohne sudo, das würde alle Angaben protokollieren.
morgenlage() {
    local skript=$1
    shift
    runuser -u "$app" -- "php$php_version" "$install_dir/code/bin/$skript" "$@"
}

lokal_schreiben() { konfig schreiben "$domain" "$data_dir" "$app"; }

paket_einrichten() {
    mkdir -p "$paket" "$install_dir/platzhalter"
    cp "$YNH_APP_BASEDIR/conf/konfig.php" "$YNH_APP_BASEDIR/conf/github_known_hosts" "$paket/"
    cp "$YNH_APP_BASEDIR/conf/platzhalter.html" "$install_dir/platzhalter/index.html"
    ynh_config_add --template="version-holen.sh" --destination="$paket/version-holen.sh"
    [ -L "$install_dir/www" ] || ln -s platzhalter "$install_dir/www"
}

# Die Helfer von YunoHost geben Dateien gern der App. Hier darf sie den Code nur lesen.
rechte_setzen() {
    chown -R root:root "$install_dir"
    chmod -R u=rwX,go=rX "$install_dir"
    chmod 755 "$paket/version-holen.sh"
    chown -R root:root "$geheim"
    chown "root:$app" "$geheim"
    chmod 750 "$geheim"
    chmod 600 "$geheim/deploy_ed25519" "$geheim/einstellungen.json"
    lokal_schreiben
}
