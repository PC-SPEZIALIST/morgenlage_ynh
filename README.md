# Morgenlage für YunoHost

Installiert die Morgenlage, das interne Morgen-Dashboard von PC-SPEZIALIST Hannover, als App auf einem YunoHost-Server.

**Dieses Repo enthält nur die Installation.** Der Code der Morgenlage liegt in einem privaten Repo. Der Server holt ihn mit einem eigenen Deploy Key, ohne Zugriff darauf ist die App nicht nutzbar.

## Installieren

Nötig sind YunoHost ab 12.1.17 (geprüft mit 12.1.45 und 13.0.10), eine eigene Subdomain mit gültigem Zertifikat und Verwaltungsrechte im Repo der Morgenlage. Vorher eine Sicherung des Servers anlegen.

1. In der YunoHost-Verwaltung unter **Applikationen, Installieren** ganz unten **Benutzerdefinierte Applikation installieren** wählen und diese Adresse eintragen:

   ```text
   https://github.com/PC-SPEZIALIST/morgenlage_ynh
   ```

2. Domain und Mitarbeitergruppe wählen. Die Seiten enthalten Kundendaten.
3. Den angezeigten Deploy Key in GitHub im Repo der Morgenlage unter **Settings, Deploy keys, Add deploy key** eintragen. „Allow write access“ bleibt aus.
4. In den Einstellungen der App unter **Übersicht** auf **Jetzt aktualisieren** klicken.
5. Unter **Zugangsdaten** die Schlüssel der Dienste eintragen.

## Betrieb

- **Morgenlage:** aktualisiert sich stündlich selbst. Eine neue Version läuft erst, wenn ihre Tests auf dem Server bestehen, sonst bleibt die alte.
- **Dieses Paket:** per Befehl, weil es nicht im Katalog von YunoHost steht:

  ```bash
  yunohost app upgrade morgenlage -u https://github.com/PC-SPEZIALIST/morgenlage_ynh
  ```

- **Sicherung:** Die Sicherung von YunoHost enthält auch alle Zugangsdaten und den Deploy Key im Klartext.

Alles Weitere steht nach der Installation in der App unter „Dokumentation für Administratoren“, hier als [doc/ADMIN_de.md](doc/ADMIN_de.md).

## Entwickeln

```bash
tests/version-holen.sh
php tests/konfig.php
```

Beide Tests brauchen weder YunoHost noch Zugriff auf den Code der Morgenlage. Keine Schlüssel, Kundendaten oder Teile der Morgenlage in dieses Repo aufnehmen, es ist öffentlich.

## Lizenz

Es ist noch keine Lizenz festgelegt. Bis dahin sind alle Rechte vorbehalten.
