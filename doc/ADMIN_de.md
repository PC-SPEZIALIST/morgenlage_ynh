Alles Alltägliche steht in den Einstellungen der App: Version, Datenquellen, Zugangsdaten, Newsletter und NAS.

### Meldungen lesen

- Klappt ein Knopf nicht, zeigt YunoHost ein Fenster „interner Fehler“. Der eigentliche Grund steht darin ganz unten im gelben Feld. Die Verweise auf das Forum von YunoHost helfen dabei nicht.
- Erfolgsmeldungen stehen unten unter „Verlauf“.
- Bleibt die Seite nach dem Neuladen leer, die App unter „Applikationen“ neu öffnen. Das ist ein Fehler in YunoHost 13.

### Wie Updates laufen

- **Morgenlage:** Der Server holt stündlich die neueste fertige Version (Tag wie `v1.2.3` auf `main`). Er prüft sie erst neben der laufenden. Schlägt etwas fehl, bleibt der alte Stand, der Grund steht unter Übersicht und einmal in einer E-Mail an root.
- **Dieses Paket:** nur bei Bedarf und per Befehl, weil es nicht im Katalog von YunoHost steht:

  ```bash
  yunohost app upgrade __APP__ -u https://github.com/PC-SPEZIALIST/morgenlage_ynh
  ```

### Wo was liegt

- Code: `__INSTALL_DIR__/code`, gehört root. Die Webanwendung kann ihn nicht ändern.
- Einstellungen und Schlüssel: `/etc/__APP__`. `lokal.php` wird erzeugt, Änderungen dort gehen verloren.
- Datenbank: `__DATA_DIR__/morgenlage.sqlite`

Die Sicherung von YunoHost enthält alles davon, also **auch alle Zugangsdaten und den Deploy Key im Klartext**. Archive entsprechend schützen.

### Zurück auf eine ältere Version

In `/etc/cron.d/__APP__` die Zeile mit `version-holen.sh` auskommentieren, dann:

```bash
git -C __INSTALL_DIR__/code checkout --detach v0.1.0
```

Besser ist eine neue Version ohne den Fehler.

### Beim Entfernen

Den Deploy Key auch in GitHub löschen. Zugangsdaten und Einstellungen werden immer gelöscht. Die Datenbank bleibt liegen, außer beim Entfernen wird das Löschen der Daten mit ausgewählt. Bei einer Neuinstallation wird sie weiterverwendet.
